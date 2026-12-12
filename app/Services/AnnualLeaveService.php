<?php

namespace App\Services;

use App\Models\LeaveAdjustmentHistory;
use App\Models\User;
use App\Models\UserAnnualLeave;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AnnualLeaveService
{
    public function __construct(
        protected WorkCalendarService $calendarService
    ) {}
    /**
     * Get paginated employees leave data for a given year.
     *
     * @param int $year
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getEmployeeLeaveData(int $year, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = User::query()
            ->where('is_active', true)
            ->with([
                'division',
                'department',
                'position',
                'annualLeaves' => function ($q) use ($year) {
                    $q->where('year', $year);
                },
            ]);

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['division_id'])) {
            $query->where('division_id', (int) $filters['division_id']);
        }

        if (!empty($filters['department_id'])) {
            $query->where('department_id', (int) $filters['department_id']);
        }

        $paginator = $query->orderBy('name', 'asc')->paginate($perPage)->withQueryString();

        // Attach computed leave attributes to each user
        $paginator->getCollection()->transform(function (User $user) use ($year) {
            $breakdown = $user->getAnnualLeaveBreakdown($year);
            $user->annual_breakdown = $breakdown;
            $user->annual_quota = $breakdown['quota'];
            $user->annual_used = $breakdown['used'];
            $user->annual_remaining = $breakdown['remaining'];
            return $user;
        });

        return $paginator;
    }

    /**
     * Get quick statistics for annual leave in a specific year.
     *
     * @param int $year
     * @return array<string, int>
     */
    public function getQuickStats(int $year): array
    {
        $activeUsers = User::query()
            ->where('is_active', true)
            ->with([
                'annualLeaves' => function ($q) use ($year) {
                    $q->where('year', $year);
                },
            ])
            ->get();

        $totalEmployees = $activeUsers->count();
        $totalQuota = 0;
        $totalUsed = 0;

        foreach ($activeUsers as $user) {
            $totalQuota += $user->getAnnualLeaveQuota($year);
            $totalUsed += $user->getUsedAnnualLeaveDays($year);
        }

        return [
            'total_employees' => $totalEmployees,
            'total_quota' => $totalQuota,
            'total_used' => $totalUsed,
            'total_remaining' => $totalQuota - $totalUsed,
        ];
    }

    /**
     * Apply global adjustment to all active employees.
     *
     * @param int $year
     * @param string $actionType ('add'|'deduct'|'set')
     * @param int $days
     * @param string $reason
     * @param User $adminUser
     * @param bool $allowNegative
     * @return array{success: bool, message: string, count?: int, offending_users?: array<int, string>}
     */
    public function adjustGlobal(
        int $year,
        string $actionType,
        int $days,
        string $reason,
        User $adminUser,
        bool $allowNegative = false
    ): array {
        $activeUsers = User::query()
            ->where('is_active', true)
            ->with([
                'annualLeaves' => function ($q) use ($year) {
                    $q->where('year', $year);
                },
            ])
            ->get();

        return $this->processLeaveAdjustment(
            $activeUsers,
            $year,
            $actionType,
            $days,
            $reason,
            $adminUser,
            LeaveAdjustmentHistory::SCOPE_GLOBAL,
            $allowNegative
        );
    }

    /**
     * Apply adjustment to selected employees.
     *
     * @param array<int> $userIds
     * @param int $year
     * @param string $actionType ('add'|'deduct'|'set')
     * @param int $days
     * @param string $reason
     * @param User $adminUser
     * @param bool $allowNegative
     * @return array{success: bool, message: string, count?: int, offending_users?: array<int, string>}
     */
    public function adjustSelected(
        array $userIds,
        int $year,
        string $actionType,
        int $days,
        string $reason,
        User $adminUser,
        bool $allowNegative = false
    ): array {
        if (empty($userIds)) {
            return [
                'success' => false,
                'message' => 'Tidak ada pegawai yang dipilih.',
            ];
        }

        $users = User::query()
            ->where('is_active', true)
            ->whereIn('id', $userIds)
            ->with([
                'annualLeaves' => function ($q) use ($year) {
                    $q->where('year', $year);
                },
            ])
            ->get();

        if ($users->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Pegawai yang dipilih tidak aktif atau tidak ditemukan.',
            ];
        }

        return $this->processLeaveAdjustment(
            $users,
            $year,
            $actionType,
            $days,
            $reason,
            $adminUser,
            LeaveAdjustmentHistory::SCOPE_INDIVIDUAL,
            $allowNegative
        );
    }

    /**
     * Apply mass holiday deduction (e.g. Idulfitri / Cuti Bersama Perusahaan).
     *
     * @param int $year
     * @param string $holidayName
     * @param int $days
     * @param string $targetScope ('all'|'division'|'selected')
     * @param int|null $divisionId
     * @param array<int> $selectedUserIds
     * @param User $adminUser
     * @param bool $deductQuota
     * @param bool $allowNegative
     * @param string|null $additionalNotes
     * @return array{success: bool, message: string, count?: int, offending_users?: array<int, string>}
     */
    public function applyMassHoliday(
        int $year,
        string $holidayName,
        int $days,
        string $targetScope,
        ?int $divisionId,
        array $selectedUserIds,
        User $adminUser,
        bool $deductQuota = true,
        bool $allowNegative = false,
        ?string $additionalNotes = null
    ): array {
        $query = User::query()->where('is_active', true);

        if ($targetScope === 'division') {
            if (!$divisionId) {
                return [
                    'success' => false,
                    'message' => 'Silakan pilih divisi tujuan.',
                ];
            }
            $query->where('division_id', $divisionId);
        } elseif ($targetScope === 'selected') {
            if (empty($selectedUserIds)) {
                return [
                    'success' => false,
                    'message' => 'Silakan pilih pegawai yang akan dikenakan kebijakan libur.',
                ];
            }
            $query->whereIn('id', $selectedUserIds);
        }

        $users = $query->with([
            'annualLeaves' => function ($q) use ($year) {
                $q->where('year', $year);
            },
        ])->get();

        if ($users->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Tidak ada pegawai yang memenuhi kriteria target.',
            ];
        }

        $fullReason = trim("Libur Perusahaan: {$holidayName}" . ($additionalNotes ? " ({$additionalNotes})" : ''));

        if (!$deductQuota) {
            // Flexible policy: Holiday recorded without deducting annual leave quota
            DB::transaction(function () use ($users, $year, $adminUser, $targetScope, $fullReason, $holidayName, $days) {
                foreach ($users as $user) {
                    $currentQuota = $user->getAnnualLeaveQuota($year);
                    $currentBalance = $user->getRemainingAnnualLeaveDays($year);

                    LeaveAdjustmentHistory::create([
                        'user_id' => $user->id,
                        'adjusted_by' => $adminUser->id,
                        'year' => $year,
                        'action_type' => LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY,
                        'scope' => $targetScope,
                        'days' => 0,
                        'balance_before' => $currentBalance,
                        'balance_after' => $currentBalance,
                        'quota_before' => $currentQuota,
                        'quota_after' => $currentQuota,
                        'reason' => "{$fullReason} (Tidak memotong kuota cuti tahunan, durasi libur {$days} hari)",
                    ]);
                }
            });

            return [
                'success' => true,
                'message' => "Kebijakan libur '{$holidayName}' ({$days} hari) berhasil dicatat untuk {$users->count()} pegawai tanpa memotong jatah cuti tahunan.",
                'count' => $users->count(),
            ];
        }

        return $this->processLeaveAdjustment(
            $users,
            $year,
            LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY,
            $days,
            $fullReason,
            $adminUser,
            $targetScope,
            $allowNegative
        );
    }

    /**
     * Get paginated adjustment history records.
     *
     * @param array<string, mixed> $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getHistories(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = LeaveAdjustmentHistory::query()
            ->with(['user.division', 'user.department', 'adjustedBy'])
            ->latest('id');

        if (!empty($filters['year'])) {
            $query->where('year', (int) $filters['year']);
        }

        if (!empty($filters['action_type'])) {
            $query->where('action_type', $filters['action_type']);
        }

        if (!empty($filters['user_id'])) {
            $query->where('user_id', (int) $filters['user_id']);
        }

        if (!empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('employee_id', 'like', "%{$search}%");
                    })
                    ->orWhereHas('adjustedBy', function (Builder $aq) use ($search) {
                        $aq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Common processor for adjustments across a collection of users.
     *
     * @param Collection<int, User> $users
     * @param int $year
     * @param string $actionType
     * @param int $days
     * @param string $reason
     * @param User $adminUser
     * @param string $scope
     * @param bool $allowNegative
     * @return array{success: bool, message: string, count?: int, offending_users?: array<int, string>}
     */
    protected function processLeaveAdjustment(
        Collection $users,
        int $year,
        string $actionType,
        int $days,
        string $reason,
        User $adminUser,
        string $scope,
        bool $allowNegative = false
    ): array {
        if ($days < 0) {
            return [
                'success' => false,
                'message' => 'Jumlah hari penyesuaian tidak boleh bernilai negatif.',
            ];
        }

        // Validate negative balance rule if deduction and negative not allowed
        $isDeduction = in_array($actionType, [
            LeaveAdjustmentHistory::ACTION_DEDUCT,
            LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY,
        ], true);

        if (!$allowNegative && ($isDeduction || $actionType === LeaveAdjustmentHistory::ACTION_SET)) {
            $offendingUsers = [];

            foreach ($users as $user) {
                $currentBalance = $user->getRemainingAnnualLeaveDays($year);
                $currentQuota = $user->getAnnualLeaveQuota($year);

                $projectedBalance = match ($actionType) {
                    LeaveAdjustmentHistory::ACTION_DEDUCT, LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY => $currentBalance - $days,
                    LeaveAdjustmentHistory::ACTION_SET => $days - $user->getUsedAnnualLeaveDays($year),
                    default => $currentBalance,
                };

                if ($projectedBalance < 0) {
                    $offendingUsers[] = "{$user->name} (Sisa saat ini: {$currentBalance} hari, akan menjadi {$projectedBalance} hari)";
                }
            }

            if (!empty($offendingUsers)) {
                $previewList = array_slice($offendingUsers, 0, 5);
                $remainingCount = count($offendingUsers) - count($previewList);
                $listText = implode(', ', $previewList) . ($remainingCount > 0 ? " dan {$remainingCount} lainnya" : '');

                return [
                    'success' => false,
                    'message' => "Pengurangan dibatalkan karena akan menyebabkan saldo cuti pegawai menjadi negatif: {$listText}. Aktifkan 'Izinkan Saldo Cuti Negatif' jika kebijakan khusus ini disetujui.",
                    'offending_users' => $offendingUsers,
                ];
            }
        }

        DB::transaction(function () use ($users, $year, $actionType, $days, $reason, $adminUser, $scope) {
            $defaultQuota = $this->calendarService->getDefaultQuota($year);
            $policyQuota = $this->calendarService->getPolicyQuota($year);

            foreach ($users as $user) {
                $currentQuota = $user->getAnnualLeaveQuota($year);
                $currentBalance = $user->getRemainingAnnualLeaveDays($year);
                $usedDays = $user->getUsedAnnualLeaveDays($year);

                $leaveRecord = UserAnnualLeave::firstOrNew([
                    'user_id' => $user->id,
                    'year' => $year,
                ]);

                if (!$leaveRecord->exists) {
                    $leaveRecord->base_quota = $defaultQuota;
                    $leaveRecord->adjustment_days = 0;
                    $leaveRecord->quota = $policyQuota;
                }

                $newQuota = match ($actionType) {
                    LeaveAdjustmentHistory::ACTION_ADD => $currentQuota + $days,
                    LeaveAdjustmentHistory::ACTION_DEDUCT, LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY => $currentQuota - $days,
                    LeaveAdjustmentHistory::ACTION_SET => $days,
                    LeaveAdjustmentHistory::ACTION_RESET => $policyQuota,
                    default => throw new InvalidArgumentException("Tipe aksi '{$actionType}' tidak valid."),
                };

                $leaveRecord->base_quota = $defaultQuota;
                $leaveRecord->quota = $newQuota;
                $leaveRecord->adjustment_days = $newQuota - $policyQuota;
                $leaveRecord->notes = $reason;
                $leaveRecord->save();

                $newBalance = $newQuota - $usedDays;

                LeaveAdjustmentHistory::create([
                    'user_id' => $user->id,
                    'adjusted_by' => $adminUser->id,
                    'year' => $year,
                    'action_type' => $actionType,
                    'scope' => $scope,
                    'days' => $days,
                    'balance_before' => $currentBalance,
                    'balance_after' => $newBalance,
                    'quota_before' => $currentQuota,
                    'quota_after' => $newQuota,
                    'reason' => $reason,
                ]);
            }
        });

        $actionWord = match ($actionType) {
            LeaveAdjustmentHistory::ACTION_ADD => 'penambahan',
            LeaveAdjustmentHistory::ACTION_DEDUCT => 'pengurangan',
            LeaveAdjustmentHistory::ACTION_SET => 'penetapan',
            LeaveAdjustmentHistory::ACTION_MASS_HOLIDAY => 'pengurangan massal libur',
            default => 'penyesuaian',
        };

        return [
            'success' => true,
            'message' => "Berhasil melakukan {$actionWord} cuti tahunan untuk {$users->count()} pegawai.",
            'count' => $users->count(),
        ];
    }
}
