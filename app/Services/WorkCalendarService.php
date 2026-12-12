<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkCalendarDate;
use App\Models\WorkCalendarHistory;
use App\Models\WorkCalendarMonth;
use App\Models\WorkCalendarYear;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WorkCalendarService
{
    public const DEFAULT_ANNUAL_QUOTA = 12;

    /**
     * Indonesian month names indexed 1..12.
     *
     * @return array<int, string>
     */
    public static function getMonthNames(): array
    {
        return [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];
    }

    /**
     * Ensure year settings and all 12 monthly activation records exist dynamically.
     * On initial implementation, only December 2026 starts active.
     */
    public function ensureYearInitialized(int $year): WorkCalendarYear
    {
        $yearConfig = WorkCalendarYear::firstOrCreate(
            ['year' => $year],
            ['default_quota' => self::DEFAULT_ANNUAL_QUOTA]
        );

        $existingMonths = WorkCalendarMonth::where('year', $year)
            ->pluck('month')
            ->all();

        if (count($existingMonths) < 12) {
            $now = now();
            $toInsert = [];
            for ($m = 1; $m <= 12; $m++) {
                if (!in_array($m, $existingMonths, true)) {
                    $isInitialDec2026 = ($year === 2026 && $m === 12);
                    $toInsert[] = [
                        'year' => $year,
                        'month' => $m,
                        'is_active' => $isInitialDec2026,
                        'activated_at' => $isInitialDec2026 ? $now : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (!empty($toInsert)) {
                WorkCalendarMonth::insertOrIgnore($toInsert);
            }
        }

        return $yearConfig;
    }

    /**
     * Check whether the work calendar tables exist (safe during early migrations).
     */
    protected function tablesReady(): bool
    {
        return Schema::hasTable('work_calendar_years')
            && Schema::hasTable('work_calendar_months')
            && Schema::hasTable('work_calendar_dates');
    }

    /**
     * Get the configured default annual leave quota for a given year (default 12).
     */
    public function getDefaultQuota(int $year): int
    {
        if (!$this->tablesReady()) {
            return self::DEFAULT_ANNUAL_QUOTA;
        }

        $yearConfig = $this->ensureYearInitialized($year);

        return (int) $yearConfig->default_quota;
    }

    /**
     * Get map of [month (1..12) => bool is_active] for a given year.
     *
     * @return array<int, bool>
     */
    public function getActiveMonthsMap(int $year): array
    {
        if (!$this->tablesReady()) {
            $map = [];
            for ($m = 1; $m <= 12; $m++) {
                $map[$m] = ($year === 2026 && $m === 12);
            }

            return $map;
        }

        $this->ensureYearInitialized($year);

        $rows = WorkCalendarMonth::where('year', $year)
            ->orderBy('month')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->month] = (bool) $row->is_active;
        }

        return $map;
    }

    /**
     * Count collective joint leave days that deduct annual leave quota in active months.
     */
    public function getJointLeaveDeductCount(int $year): int
    {
        if (!$this->tablesReady()) {
            return 0;
        }

        $activeMonths = $this->getActiveMonthsMap($year);
        $activeMonthNumbers = array_keys(array_filter($activeMonths));

        if (empty($activeMonthNumbers)) {
            return 0;
        }

        return WorkCalendarDate::where('year', $year)
            ->whereIn('month', $activeMonthNumbers)
            ->where('category', WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT)
            ->count();
    }

    /**
     * Get base annual leave quota after collective company joint-leave deductions.
     */
    public function getPolicyQuota(int $year): int
    {
        return $this->getDefaultQuota($year) - $this->getJointLeaveDeductCount($year);
    }

    /**
     * Build full year policy summary metrics.
     *
     * @return array<string, mixed>
     */
    public function getYearSummary(int $year): array
    {
        $yearConfig = $this->ensureYearInitialized($year);
        $activeMonthsMap = $this->getActiveMonthsMap($year);
        $activeMonthNumbers = array_keys(array_filter($activeMonthsMap));

        $allDates = WorkCalendarDate::where('year', $year)->get();

        $jointLeaveDeduct = 0;
        $jointLeaveNoDeduct = 0;
        $companyHolidays = 0;
        $specialWorkdays = 0;
        $inactiveConfiguredCount = 0;

        foreach ($allDates as $d) {
            $isActive = $activeMonthsMap[(int) $d->month] ?? false;
            if (!$isActive) {
                $inactiveConfiguredCount++;
                continue;
            }

            match ($d->category) {
                WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT => $jointLeaveDeduct++,
                WorkCalendarDate::CATEGORY_JOINT_LEAVE_NO_DEDUCT => $jointLeaveNoDeduct++,
                WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY => $companyHolidays++,
                WorkCalendarDate::CATEGORY_NORMAL_WORKDAY => $specialWorkdays++,
                default => null,
            };
        }

        $defaultQuota = (int) $yearConfig->default_quota;
        $policyRemainingQuota = $defaultQuota - $jointLeaveDeduct;

        return [
            'year' => $year,
            'default_quota' => $defaultQuota,
            'joint_leave_deduct_days' => $jointLeaveDeduct,
            'joint_leave_no_deduct_days' => $jointLeaveNoDeduct,
            'company_holiday_days' => $companyHolidays,
            'special_workday_days' => $specialWorkdays,
            'policy_remaining_quota' => $policyRemainingQuota,
            'active_months_count' => count($activeMonthNumbers),
            'active_month_numbers' => $activeMonthNumbers,
            'inactive_configured_dates_count' => $inactiveConfiguredCount,
            'notes' => $yearConfig->notes,
        ];
    }

    /**
     * Build complete 12-month calendar overview, configured dates list, and history for a year.
     *
     * @return array<string, mixed>
     */
    public function getYearOverview(int $year): array
    {
        $yearConfig = $this->ensureYearInitialized($year);
        $monthRecords = WorkCalendarMonth::where('year', $year)
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $dateRecords = WorkCalendarDate::where('year', $year)
            ->orderBy('calendar_date')
            ->get();

        $datesByYmd = [];
        foreach ($dateRecords as $rec) {
            $datesByYmd[$rec->calendar_date->format('Y-m-d')] = $rec;
        }

        $monthNames = self::getMonthNames();
        $months = [];
        $clientDates = [];

        for ($m = 1; $m <= 12; $m++) {
            $monthRec = $monthRecords->get($m);
            $isActive = $monthRec ? (bool) $monthRec->is_active : false;

            $firstDay = Carbon::create($year, $m, 1)->startOfDay();
            $daysInMonth = $firstDay->daysInMonth;
            $leadingBlanks = $firstDay->dayOfWeek; // 0 (Sunday) .. 6 (Saturday)

            $days = [];
            for ($dayNum = 1; $dayNum <= $daysInMonth; $dayNum++) {
                $cursor = Carbon::create($year, $m, $dayNum)->startOfDay();
                $ymd = $cursor->format('Y-m-d');
                $isWeekend = $cursor->isWeekend();
                /** @var ?WorkCalendarDate $override */
                $override = $datesByYmd[$ymd] ?? null;

                if ($override) {
                    $effectiveCategory = $override->category;
                } elseif ($isWeekend) {
                    $effectiveCategory = 'weekend';
                } else {
                    $effectiveCategory = WorkCalendarDate::CATEGORY_NORMAL_WORKDAY;
                }

                $isSpecialWorkday = $override !== null
                    && $override->category === WorkCalendarDate::CATEGORY_NORMAL_WORKDAY
                    && $isWeekend;

                $dayPayload = [
                    'date' => $ymd,
                    'dmy' => $cursor->format('d/m/Y'),
                    'day' => $dayNum,
                    'day_of_week' => $cursor->dayOfWeek,
                    'is_weekend' => $isWeekend,
                    'is_month_active' => $isActive,
                    'has_override' => $override !== null,
                    'category' => $effectiveCategory,
                    'override_category' => $override?->category,
                    'is_special_workday' => $isSpecialWorkday,
                    'title' => $override?->title,
                    'notes' => $override?->notes,
                ];

                $days[] = $dayPayload;
                $clientDates[$ymd] = $dayPayload;
            }

            $months[] = [
                'month' => $m,
                'name' => $monthNames[$m],
                'is_active' => $isActive,
                'activated_at' => $monthRec?->activated_at,
                'leading_blanks' => $leadingBlanks,
                'days_in_month' => $daysInMonth,
                'days' => $days,
            ];
        }

        $histories = WorkCalendarHistory::with('changedBy')
            ->where('year', $year)
            ->latest('id')
            ->take(50)
            ->get();

        return [
            'year' => $year,
            'year_config' => $yearConfig,
            'summary' => $this->getYearSummary($year),
            'months' => $months,
            'configured_dates' => $dateRecords,
            'client_dates' => $clientDates,
            'histories' => $histories,
        ];
    }

    /**
     * Build compact year payload used by the FPC submission form JS for live date-range calculation.
     *
     * @return array<string, mixed>
     */
    public function getClientCalculationPayload(int $year): array
    {
        $activeMonths = $this->getActiveMonthsMap($year);
        $overrides = [];

        $records = WorkCalendarDate::where('year', $year)->get();
        foreach ($records as $rec) {
            $overrides[$rec->calendar_date->format('Y-m-d')] = [
                'category' => $rec->category,
                'title' => $rec->title,
            ];
        }

        return [
            'year' => $year,
            'active_months' => $activeMonths,
            'overrides' => $overrides,
        ];
    }

    /**
     * Calculate counted annual leave days across a date range according to active work calendar rules.
     *
     * @return array<string, mixed>
     */
    public function calculateLeaveDays(string|Carbon $startInput, string|Carbon $endInput): array
    {
        $start = $startInput instanceof Carbon
            ? $startInput->copy()->startOfDay()
            : Carbon::parse((string) $startInput)->startOfDay();
        $end = $endInput instanceof Carbon
            ? $endInput->copy()->startOfDay()
            : Carbon::parse((string) $endInput)->startOfDay();

        if ($end->lt($start)) {
            return [
                'total_calendar_days' => 0,
                'counted_days' => 0,
                'excluded_days' => 0,
                'excluded_weekend_days' => 0,
                'excluded_company_holiday_days' => 0,
                'excluded_joint_leave_no_deduct_days' => 0,
                'excluded_joint_leave_deduct_days' => 0,
                'inactive_month_days' => 0,
                'has_active_months' => false,
                'has_inactive_months' => false,
                'excluded_details' => [],
            ];
        }

        $years = range((int) $start->year, (int) $end->year);
        $activeMonthsByYear = [];
        foreach ($years as $y) {
            $activeMonthsByYear[$y] = $this->getActiveMonthsMap($y);
        }

        $overridesByYmd = [];
        if ($this->tablesReady()) {
            $records = WorkCalendarDate::whereDate('calendar_date', '>=', $start->format('Y-m-d'))
                ->whereDate('calendar_date', '<=', $end->format('Y-m-d'))
                ->get();

            foreach ($records as $rec) {
                $overridesByYmd[$rec->calendar_date->format('Y-m-d')] = $rec;
            }
        }

        $totalCalendarDays = 0;
        $countedDays = 0;
        $excludedDays = 0;
        $excludedWeekend = 0;
        $excludedCompanyHoliday = 0;
        $excludedJointNoDeduct = 0;
        $excludedJointDeduct = 0;
        $inactiveMonthDays = 0;
        $hasActiveMonths = false;
        $hasInactiveMonths = false;
        $excludedDetails = [];

        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $totalCalendarDays++;
            $y = (int) $cursor->year;
            $m = (int) $cursor->month;
            $ymd = $cursor->format('Y-m-d');
            $isMonthActive = $activeMonthsByYear[$y][$m] ?? false;

            if (!$isMonthActive) {
                // Inactive month does not use work calendar rules; count calendar day directly
                $hasInactiveMonths = true;
                $inactiveMonthDays++;
                $countedDays++;
                $cursor->addDay();
                continue;
            }

            $hasActiveMonths = true;
            /** @var ?WorkCalendarDate $override */
            $override = $overridesByYmd[$ymd] ?? null;

            if ($override !== null) {
                if ($override->category === WorkCalendarDate::CATEGORY_NORMAL_WORKDAY) {
                    $countedDays++;
                } elseif ($override->category === WorkCalendarDate::CATEGORY_COMPANY_HOLIDAY) {
                    $excludedDays++;
                    $excludedCompanyHoliday++;
                    $excludedDetails[] = [
                        'date' => $cursor->format('d/m/Y'),
                        'reason' => $override->title ?: 'Hari Libur Perusahaan',
                    ];
                } elseif ($override->category === WorkCalendarDate::CATEGORY_JOINT_LEAVE_NO_DEDUCT) {
                    $excludedDays++;
                    $excludedJointNoDeduct++;
                    $excludedDetails[] = [
                        'date' => $cursor->format('d/m/Y'),
                        'reason' => $override->title ?: 'Cuti Bersama (Tidak Memotong Cuti)',
                    ];
                } elseif ($override->category === WorkCalendarDate::CATEGORY_JOINT_LEAVE_DEDUCT) {
                    // Already deducted collectively from 12-day policy quota; avoid double deduction
                    $excludedDays++;
                    $excludedJointDeduct++;
                    $excludedDetails[] = [
                        'date' => $cursor->format('d/m/Y'),
                        'reason' => ($override->title ?: 'Cuti Bersama') . ' (Sudah Terpotong Kolektif)',
                    ];
                } else {
                    $countedDays++;
                }
            } elseif ($cursor->isWeekend()) {
                $excludedDays++;
                $excludedWeekend++;
                $excludedDetails[] = [
                    'date' => $cursor->format('d/m/Y'),
                    'reason' => $cursor->dayOfWeek === Carbon::SATURDAY ? 'Sabtu' : 'Minggu',
                ];
            } else {
                $countedDays++;
            }

            $cursor->addDay();
        }

        return [
            'total_calendar_days' => $totalCalendarDays,
            'counted_days' => $countedDays,
            'excluded_days' => $excludedDays,
            'excluded_weekend_days' => $excludedWeekend,
            'excluded_company_holiday_days' => $excludedCompanyHoliday,
            'excluded_joint_leave_no_deduct_days' => $excludedJointNoDeduct,
            'excluded_joint_leave_deduct_days' => $excludedJointDeduct,
            'inactive_month_days' => $inactiveMonthDays,
            'has_active_months' => $hasActiveMonths,
            'has_inactive_months' => $hasInactiveMonths,
            'excluded_details' => $excludedDetails,
        ];
    }

    /**
     * Update default annual leave quota for a specific year and log history.
     */
    public function updateDefaultQuota(int $year, int $defaultQuota, User $admin, ?string $notes = null): WorkCalendarYear
    {
        return DB::transaction(function () use ($year, $defaultQuota, $admin, $notes): WorkCalendarYear {
            $yearConfig = $this->ensureYearInitialized($year);
            $prevQuota = (int) $yearConfig->default_quota;

            $yearConfig->update([
                'default_quota' => $defaultQuota,
                'notes' => $notes ?? $yearConfig->notes,
                'updated_by' => $admin->id,
            ]);

            $desc = "Default jatah cuti tahunan tahun {$year} diubah dari {$prevQuota} hari menjadi {$defaultQuota} hari."
                . ($notes ? " Catatan: {$notes}" : '');

            WorkCalendarHistory::create([
                'year' => $year,
                'action_type' => WorkCalendarHistory::ACTION_QUOTA_UPDATED,
                'previous_title' => "{$prevQuota} hari",
                'new_title' => "{$defaultQuota} hari",
                'description' => $desc,
                'changed_by' => $admin->id,
            ]);

            AuditLog::log(
                action: 'UPDATE_WORK_CALENDAR_QUOTA',
                notes: $desc,
                auditable: $yearConfig
            );

            return $yearConfig;
        });
    }

    /**
     * Activate or deactivate a specific month in a year and log history.
     */
    public function setMonthActive(int $year, int $month, bool $isActive, User $admin): WorkCalendarMonth
    {
        return DB::transaction(function () use ($year, $month, $isActive, $admin): WorkCalendarMonth {
            $this->ensureYearInitialized($year);

            $monthRecord = WorkCalendarMonth::where('year', $year)
                ->where('month', $month)
                ->lockForUpdate()
                ->firstOrFail();

            $monthName = self::getMonthNames()[$month] ?? (string) $month;
            $monthRecord->update([
                'is_active' => $isActive,
                'activated_at' => $isActive ? ($monthRecord->activated_at ?? now()) : null,
                'updated_by' => $admin->id,
            ]);

            $actionLabel = $isActive ? 'diaktifkan' : 'dinonaktifkan';
            $desc = "Bulan {$monthName} {$year} {$actionLabel} oleh {$admin->name}.";

            WorkCalendarHistory::create([
                'year' => $year,
                'month' => $month,
                'action_type' => $isActive
                    ? WorkCalendarHistory::ACTION_MONTH_ACTIVATED
                    : WorkCalendarHistory::ACTION_MONTH_DEACTIVATED,
                'new_title' => "{$monthName} {$year}",
                'description' => $desc,
                'changed_by' => $admin->id,
            ]);

            AuditLog::log(
                action: $isActive ? 'ACTIVATE_CALENDAR_MONTH' : 'DEACTIVATE_CALENDAR_MONTH',
                notes: $desc,
                auditable: $monthRecord
            );

            return $monthRecord;
        });
    }

    /**
     * Save category configuration for one or multiple dates and log history.
     *
     * @param array<int, string> $dates
     * @return array{count: int, years: array<int, int>}
     */
    public function saveDateCategories(
        array $dates,
        string $category,
        ?string $title,
        ?string $notes,
        User $admin
    ): array {
        $normalizedDates = $this->normalizeDateList($dates);
        if (empty($normalizedDates)) {
            return ['count' => 0, 'years' => []];
        }

        return DB::transaction(function () use ($normalizedDates, $category, $title, $notes, $admin): array {
            $yearsTouched = [];
            $isBulk = count($normalizedDates) > 1;
            $cleanTitle = $title !== null && trim($title) !== '' ? trim($title) : null;
            $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

            foreach ($normalizedDates as $ymd) {
                $carbon = Carbon::parse($ymd);
                $y = (int) $carbon->year;
                $m = (int) $carbon->month;
                $yearsTouched[$y] = $y;

                $this->ensureYearInitialized($y);

                $existing = WorkCalendarDate::whereDate('calendar_date', $ymd)->lockForUpdate()->first();
                $prevCat = $existing?->category;
                $prevTitle = $existing?->title;

                if ($existing) {
                    $existing->update([
                        'category' => $category,
                        'title' => $cleanTitle,
                        'notes' => $cleanNotes,
                        'updated_by' => $admin->id,
                    ]);
                    $record = $existing;
                } else {
                    $record = WorkCalendarDate::create([
                        'year' => $y,
                        'month' => $m,
                        'calendar_date' => $ymd,
                        'category' => $category,
                        'title' => $cleanTitle,
                        'notes' => $cleanNotes,
                        'created_by' => $admin->id,
                        'updated_by' => $admin->id,
                    ]);
                }

                if (!$isBulk) {
                    $catLabel = WorkCalendarDate::getCategoryLabelFor($category);
                    $dmy = $carbon->format('d/m/Y');
                    $desc = $existing
                        ? "Mengubah tanggal {$dmy} menjadi '{$catLabel}'" . ($cleanTitle ? " ({$cleanTitle})" : '')
                        : "Menetapkan tanggal {$dmy} sebagai '{$catLabel}'" . ($cleanTitle ? " ({$cleanTitle})" : '');

                    WorkCalendarHistory::create([
                        'year' => $y,
                        'month' => $m,
                        'target_date' => $ymd,
                        'affected_dates' => [$ymd],
                        'action_type' => $existing
                            ? WorkCalendarHistory::ACTION_DATE_UPDATED
                            : WorkCalendarHistory::ACTION_DATE_SET,
                        'previous_category' => $prevCat,
                        'new_category' => $category,
                        'previous_title' => $prevTitle,
                        'new_title' => $cleanTitle,
                        'description' => $desc,
                        'changed_by' => $admin->id,
                    ]);

                    AuditLog::log(
                        action: 'SAVE_WORK_CALENDAR_DATE',
                        notes: $desc,
                        auditable: $record
                    );
                }
            }

            if ($isBulk) {
                $catLabel = WorkCalendarDate::getCategoryLabelFor($category);
                $byYear = [];
                foreach ($normalizedDates as $ymd) {
                    $y = (int) substr($ymd, 0, 4);
                    $byYear[$y][] = $ymd;
                }

                foreach ($byYear as $y => $yearDates) {
                    $formattedList = array_map(
                        static fn (string $d): string => Carbon::parse($d)->format('d/m/Y'),
                        $yearDates
                    );
                    $desc = 'Menetapkan ' . count($yearDates) . " tanggal (" . implode(', ', $formattedList) . ") sebagai '{$catLabel}'"
                        . ($cleanTitle ? " ({$cleanTitle})" : '') . '.';

                    WorkCalendarHistory::create([
                        'year' => $y,
                        'affected_dates' => $yearDates,
                        'action_type' => WorkCalendarHistory::ACTION_BULK_DATES_SET,
                        'new_category' => $category,
                        'new_title' => $cleanTitle,
                        'description' => $desc,
                        'changed_by' => $admin->id,
                    ]);

                    AuditLog::log(
                        action: 'BULK_SAVE_WORK_CALENDAR_DATES',
                        notes: $desc
                    );
                }
            }

            return [
                'count' => count($normalizedDates),
                'years' => array_values($yearsTouched),
            ];
        });
    }

    /**
     * Delete custom date configurations so they revert to calendar default (normal weekday / weekend).
     *
     * @param array<int, string> $dates
     */
    public function deleteDateCategories(array $dates, User $admin): int
    {
        $normalizedDates = $this->normalizeDateList($dates);
        if (empty($normalizedDates)) {
            return 0;
        }

        return DB::transaction(function () use ($normalizedDates, $admin): int {
            $records = WorkCalendarDate::where(function ($query) use ($normalizedDates): void {
                foreach ($normalizedDates as $ymd) {
                    $query->orWhereDate('calendar_date', $ymd);
                }
            })
                ->orderBy('calendar_date')
                ->get();

            if ($records->isEmpty()) {
                return 0;
            }

            $deletedCount = $records->count();
            $isBulk = $deletedCount > 1;

            if (!$isBulk) {
                $rec = $records->first();
                $dmy = $rec->calendar_date->format('d/m/Y');
                $prevLabel = $rec->getCategoryLabel();
                $desc = "Menghapus pengaturan tanggal {$dmy} (sebelumnya: {$prevLabel}" . ($rec->title ? " - {$rec->title}" : '') . ').';

                WorkCalendarHistory::create([
                    'year' => $rec->year,
                    'month' => $rec->month,
                    'target_date' => $rec->calendar_date->format('Y-m-d'),
                    'affected_dates' => [$rec->calendar_date->format('Y-m-d')],
                    'action_type' => WorkCalendarHistory::ACTION_DATE_DELETED,
                    'previous_category' => $rec->category,
                    'previous_title' => $rec->title,
                    'description' => $desc,
                    'changed_by' => $admin->id,
                ]);

                AuditLog::log(
                    action: 'DELETE_WORK_CALENDAR_DATE',
                    notes: $desc,
                    auditable: $rec
                );

                $rec->delete();
            } else {
                $byYear = $records->groupBy('year');
                foreach ($byYear as $y => $yearRecords) {
                    $ymdList = $yearRecords->map(fn (WorkCalendarDate $r): string => $r->calendar_date->format('Y-m-d'))->values()->all();
                    $dmyList = $yearRecords->map(fn (WorkCalendarDate $r): string => $r->calendar_date->format('d/m/Y'))->values()->all();
                    $desc = 'Menghapus pengaturan ' . count($ymdList) . ' tanggal (' . implode(', ', $dmyList) . ') dan mengembalikan ke default kalender.';

                    WorkCalendarHistory::create([
                        'year' => (int) $y,
                        'affected_dates' => $ymdList,
                        'action_type' => WorkCalendarHistory::ACTION_BULK_DATES_DELETED,
                        'description' => $desc,
                        'changed_by' => $admin->id,
                    ]);

                    AuditLog::log(
                        action: 'BULK_DELETE_WORK_CALENDAR_DATES',
                        notes: $desc
                    );
                }

                WorkCalendarDate::whereIn('id', $records->pluck('id')->all())->delete();
            }

            return $deletedCount;
        });
    }

    /**
     * Normalize and deduplicate a list of date strings to canonical Y-m-d format.
     *
     * @param array<int, mixed> $dates
     * @return array<int, string>
     */
    protected function normalizeDateList(array $dates): array
    {
        $result = [];
        foreach ($dates as $raw) {
            if (!is_scalar($raw)) {
                continue;
            }
            $str = trim((string) $raw);
            if ($str === '') {
                continue;
            }
            try {
                $ymd = Carbon::parse($str)->format('Y-m-d');
                $result[$ymd] = $ymd;
            } catch (\Throwable $e) {
                continue;
            }
        }

        ksort($result);

        return array_values($result);
    }
}
