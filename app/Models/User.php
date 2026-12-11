<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles;

    protected $fillable = [
        'name',
        'employee_id',
        'username',
        'email',
        'password',
        'division_id',
        'department_id',
        'position_id',
        'approver_level2_id',
        'skip_level2_approval',
        'approver_level3_id',
        'skip_level3_approval',
        'phone',
        'signature_path',
        'is_active',
        'has_hc_access',
        'has_policy_access',
    ];

    protected $hidden = [
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'has_hc_access' => 'boolean',
            'has_policy_access' => 'boolean',
            'skip_level2_approval' => 'boolean',
            'skip_level3_approval' => 'boolean',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function approverLevel2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_level2_id');
    }

    public function approverLevel3(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_level3_id');
    }

    public function subordinatesLevel2(): HasMany
    {
        return $this->hasMany(User::class, 'approver_level2_id');
    }

    public function subordinatesLevel3(): HasMany
    {
        return $this->hasMany(User::class, 'approver_level3_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(OrganizationalAssignment::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class, 'user_id');
    }

    public function approvalsAssigned(): HasMany
    {
        return $this->hasMany(FormApproval::class, 'user_id');
    }

    public function sliNotifications(): HasMany
    {
        return $this->hasMany(SliNotification::class, 'user_id');
    }

    public function getNipAttribute(): ?string
    {
        return $this->employee_id;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Administrator');
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('Super Administrator') || $this->hasRole('Administrator');
    }

    public function isVerifier(): bool
    {
        return $this->hasRole('Verifier') || $this->isGeneralManager() || $this->isHumanCapitalManager() || $this->isAdmin();
    }

    public function isGeneralManager(): bool
    {
        return $this->position && str_contains(strtolower($this->position->name), 'general manager');
    }

    public function isHumanCapitalManager(): bool
    {
        return $this->position && str_contains(strtolower($this->position->name), 'human capital manager');
    }

    /**
     * Memeriksa apakah user adalah anggota Dewan Direksi / BOD.
     */
    public function isBod(): bool
    {
        $posName = strtolower((string) ($this->position?->name ?? ''));
        $divName = strtolower((string) ($this->division?->name ?? ''));

        return str_contains($posName, 'direktur')
            || str_contains($posName, 'komisaris')
            || str_contains($divName, 'direksi')
            || $this->hasRole('BOD')
            || in_array($this->username, ['antonidavid', 'lieyin', 'wiwienindarto'], true);
    }

    /**
     * Memeriksa apakah user adalah staf atau pimpinan Human Capital / HR.
     */
    public function isHr(): bool
    {
        $posName = strtolower((string) ($this->position?->name ?? ''));
        $deptName = strtolower((string) ($this->department?->name ?? ''));
        $divName = strtolower((string) ($this->division?->name ?? ''));

        return str_contains($posName, 'human capital')
            || str_contains($posName, 'hr ')
            || str_contains($posName, 'hrd')
            || str_ends_with($posName, 'hr')
            || str_contains($deptName, 'human capital')
            || str_contains($divName, 'human capital')
            || $this->hasRole(['HR', 'Human Capital', 'HRD']);
    }

    /**
     * Hak akses pengelolaan kebijakan & jatah cuti tahunan pegawai (Admin IT atau pengguna yang dicentang Akses Manajemen Kebijakan).
     */
    public function canManageAnnualLeave(): bool
    {
        return $this->isAdmin()
            || (bool) $this->has_policy_access
            || $this->can('annual_leaves.manage');
    }

    /**
     * Memeriksa apakah user adalah Rani (Human Capital Staff).
     */
    public function isRani(): bool
    {
        return str_contains(strtolower($this->username), 'rani')
            || str_contains(strtolower($this->name), 'rani');
    }

    /**
     * Memeriksa apakah user berwenang mengakses menu Pengecekan Dokumen HC (diatur lewat centangan Akses HC di Master Pegawai).
     */
    public function canAccessHcDocumentConfirmation(): bool
    {
        return (bool) $this->has_hc_access;
    }

    public function hcConfirmationsSent(): HasMany
    {
        return $this->hasMany(HcDocumentConfirmation::class, 'user_id');
    }

    public function hcConfirmationsReceived(): HasMany
    {
        return $this->hasMany(HcDocumentConfirmation::class, 'recipient_id');
    }

    public function annualLeaves(): HasMany
    {
        return $this->hasMany(UserAnnualLeave::class);
    }

    public function leaveAdjustmentHistories(): HasMany
    {
        return $this->hasMany(LeaveAdjustmentHistory::class);
    }

    /**
     * Jatah cuti tahunan pegawai: default 12 hari per tahun kalender (dapat disesuaikan oleh Admin/BOD/HR)
     */
    public function getAnnualLeaveQuota(int $year): int
    {
        $record = $this->relationLoaded('annualLeaves')
            ? $this->annualLeaves->firstWhere('year', $year)
            : UserAnnualLeave::where('user_id', $this->id)->where('year', $year)->first();

        return $record ? (int) $record->quota : 12;
    }

    /**
     * Menghitung total hari cuti tahunan yang telah digunakan/diajukan pada tahun kalender tertentu.
     */
    public function getUsedAnnualLeaveDays(int $year, ?int $excludeSubmissionId = null): int
    {
        $query = FormSubmission::where('user_id', $this->id)
            ->whereHas('formType', function ($q) {
                $q->where('code', 'FPC');
            })
            ->whereIn('status', [
                FormSubmission::STATUS_WAITING_APPROVAL,
                FormSubmission::STATUS_IN_REVIEW,
                FormSubmission::STATUS_APPROVED,
                FormSubmission::STATUS_COMPLETED,
            ])
            ->where(function ($q) use ($year) {
                $q->whereYear('submitted_at', $year)
                  ->orWhereHas('values', function ($vq) use ($year) {
                      $vq->where('field_name', 'tanggal_mulai')
                         ->where(function ($dq) use ($year): void {
                             $dq->where('value', 'like', "{$year}-%")
                                ->orWhere('value', 'like', "%/{$year}");
                         });
                  });
            });

        if ($excludeSubmissionId) {
            $query->where('id', '!=', $excludeSubmissionId);
        }

        $submissions = $query->with('values')->get();
        $totalDays = 0;

        foreach ($submissions as $sub) {
            $jenisCuti = $sub->getValue('jenis_cuti');
            // Hanya cuti tahunan yang memotong kuota cuti tahunan (default 12 hari)
            if (!$jenisCuti || strtolower((string)$jenisCuti) === 'tahunan') {
                $days = (int)($sub->getValue('jumlah_hari') ?? 0);
                $totalDays += $days;
            }
        }

        return $totalDays;
    }

    /**
     * Menghitung sisa kuota cuti tahunan pada tahun berjalan.
     */
    public function getRemainingAnnualLeaveDays(int $year, ?int $excludeSubmissionId = null): int
    {
        $quota = $this->getAnnualLeaveQuota($year);
        $used = $this->getUsedAnnualLeaveDays($year, $excludeSubmissionId);

        return $quota - $used;
    }
}
