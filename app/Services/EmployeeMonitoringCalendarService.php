<?php

namespace App\Services;

use App\Models\FormApproval;
use App\Models\FormSubmission;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class EmployeeMonitoringCalendarService
{
    public const CATEGORY_CUTI = 'cuti';
    public const CATEGORY_PERDIN = 'perdin';
    public const CATEGORY_IZIN = 'izin';
    public const CATEGORY_LAINNYA = 'lainnya';

    /**
     * Resolve category metadata from form code.
     *
     * @return array{key: string, label: string}
     */
    public function resolveCategory(string $formCode): array
    {
        $code = strtoupper(trim($formCode));

        return match ($code) {
            'FPC' => ['key' => self::CATEGORY_CUTI, 'label' => 'Cuti'],
            'FBPD', 'FSPPD' => ['key' => self::CATEGORY_PERDIN, 'label' => 'Perjalanan Dinas'],
            'FPI', 'FIMP' => ['key' => self::CATEGORY_IZIN, 'label' => 'Izin'],
            default => ['key' => self::CATEGORY_LAINNYA, 'label' => 'Lainnya'],
        };
    }

    /**
     * Build monthly calendar data and summary counts for Admin monitoring.
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     weeks: array<int, array<int, array<string, mixed>>>,
     *     events_by_date: array<string, array<int, array<string, mixed>>>,
     *     summary: array<string, int>,
     *     month_start: string,
     *     month_end: string
     * }
     */
    public function getMonthlyCalendarData(int $year, int $month, array $filters = []): array
    {
        $firstOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');
        $monthStartIso = $firstOfMonth->format('Y-m-d');
        $monthEndIso = $firstOfMonth->copy()->endOfMonth()->format('Y-m-d');

        $query = FormSubmission::with([
            'formType',
            'values.field',
            'user.division',
            'user.department',
            'user.position',
            'representedEmployee.division',
            'representedEmployee.department',
            'representedEmployee.position',
            'approvals.user',
        ])->where('status', '!=', FormSubmission::STATUS_DRAFT);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('submitter_name', 'like', "%{$search}%")
                    ->orWhere('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        if (!empty($filters['division_id'])) {
            $divId = (int) $filters['division_id'];
            $query->where(function ($q) use ($divId): void {
                $q->where('submitter_division_id', $divId)
                    ->orWhereHas('user', fn ($u) => $u->where('division_id', $divId));
            });
        }

        if (!empty($filters['department_id'])) {
            $deptId = (int) $filters['department_id'];
            $query->where(function ($q) use ($deptId): void {
                $q->where('submitter_department_id', $deptId)
                    ->orWhereHas('user', fn ($u) => $u->where('department_id', $deptId));
            });
        }

        $statusFilter = trim((string) ($filters['status'] ?? ''));
        if ($statusFilter === 'waiting') {
            $query->whereIn('status', [
                FormSubmission::STATUS_SUBMITTED,
                FormSubmission::STATUS_WAITING_APPROVAL,
                FormSubmission::STATUS_IN_REVIEW,
            ]);
        } elseif ($statusFilter === 'approved') {
            $query->whereIn('status', [
                FormSubmission::STATUS_APPROVED,
                FormSubmission::STATUS_COMPLETED,
            ]);
        } elseif ($statusFilter === 'rejected') {
            $query->where('status', FormSubmission::STATUS_REJECTED);
        } elseif ($statusFilter === 'void') {
            $query->where('status', FormSubmission::STATUS_VOID);
        }

        $categoryFilter = trim((string) ($filters['category'] ?? ''));
        if ($categoryFilter !== '') {
            $query->whereHas('formType', function ($ft) use ($categoryFilter): void {
                match ($categoryFilter) {
                    self::CATEGORY_CUTI => $ft->where('code', 'FPC'),
                    self::CATEGORY_PERDIN => $ft->whereIn('code', ['FBPD', 'FSPPD']),
                    self::CATEGORY_IZIN => $ft->whereIn('code', ['FPI', 'FIMP']),
                    self::CATEGORY_LAINNYA => $ft->whereNotIn('code', ['FPC', 'FBPD', 'FSPPD', 'FPI', 'FIMP']),
                    default => $ft,
                };
            });
        }

        /** @var Collection<int, FormSubmission> $submissions */
        $submissions = $query->orderBy('id')->get();

        $eventsByDate = [];
        $summary = [
            'total_submissions' => 0,
            'cuti' => 0,
            'perdin' => 0,
            'izin' => 0,
            'lainnya' => 0,
            'waiting' => 0,
            'approved' => 0,
            'inactive' => 0,
        ];

        $seenSubmissionIds = [];

        foreach ($submissions as $submission) {
            if (isset($seenSubmissionIds[$submission->id])) {
                continue;
            }

            $range = $submission->getExecutionDateRangeIso();
            if ($range === null) {
                continue;
            }

            if (
                preg_match('/^\d{4}-\d{2}-\d{2}$/', $range['start']) !== 1
                || preg_match('/^\d{4}-\d{2}-\d{2}$/', $range['end']) !== 1
            ) {
                continue;
            }

            if ($range['end'] < $monthStartIso || $range['start'] > $monthEndIso) {
                continue;
            }

            try {
                $loopStart = max($range['start'], $monthStartIso);
                $loopEnd = min($range['end'], $monthEndIso);

                $cursor = Carbon::createFromFormat('Y-m-d', $loopStart, 'Asia/Jakarta');
                $endCursor = Carbon::createFromFormat('Y-m-d', $loopEnd, 'Asia/Jakarta');
                if (!$cursor || !$endCursor) {
                    continue;
                }

                $event = $this->formatSubmissionEvent($submission, $range);
            } catch (\Throwable) {
                continue;
            }

            $seenSubmissionIds[$submission->id] = true;

            $summary['total_submissions']++;
            $summary[$event['category_key']]++;
            if ($event['is_inactive_history']) {
                $summary['inactive']++;
            } elseif ($event['status_group'] === 'approved') {
                $summary['approved']++;
            } else {
                $summary['waiting']++;
            }

            while ($cursor->lte($endCursor)) {
                $dateKey = $cursor->format('Y-m-d');
                $eventsByDate[$dateKey][] = $event;
                $cursor->addDay();
            }
        }

        // Build Monday-to-Sunday weeks grid for the month
        $gridStart = $firstOfMonth->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $firstOfMonth->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $todayIso = now('Asia/Jakarta')->format('Y-m-d');

        $weeks = [];
        $currentWeek = [];
        $dayCursor = $gridStart->copy();

        while ($dayCursor->lte($gridEnd)) {
            $iso = $dayCursor->format('Y-m-d');
            $currentWeek[] = [
                'date_iso' => $iso,
                'day_number' => (int) $dayCursor->format('j'),
                'date_display' => $dayCursor->format('d/m/Y'),
                'in_month' => (int) $dayCursor->format('n') === $month,
                'is_today' => $iso === $todayIso,
                'is_weekend' => $dayCursor->isWeekend(),
                'events' => $eventsByDate[$iso] ?? [],
            ];

            if (count($currentWeek) === 7) {
                $weeks[] = $currentWeek;
                $currentWeek = [];
            }

            $dayCursor->addDay();
        }

        return [
            'weeks' => $weeks,
            'events_by_date' => $eventsByDate,
            'summary' => $summary,
            'month_start' => $monthStartIso,
            'month_end' => $monthEndIso,
        ];
    }

    /**
     * Build a structured, non-duplicated event payload for calendar & detail modal.
     *
     * @param array{start: string, end: string} $range
     * @return array<string, mixed>
     */
    protected function formatSubmissionEvent(FormSubmission $submission, array $range): array
    {
        $formCode = strtoupper((string) ($submission->formType?->code ?? ''));
        $cat = $this->resolveCategory($formCode);

        $empUser = $submission->representedEmployee ?? $submission->user;
        $employeeName = $submission->submitter_name ?: ($empUser?->name ?? '-');
        $employeeNip = $submission->submitter_employee_id ?: ($empUser?->employee_id ?? '-');
        $divisionName = $submission->submitter_division_name ?: ($empUser?->division?->name ?? '-');
        $departmentName = $submission->submitter_department_name ?: ($empUser?->department?->name ?? '-');
        $positionName = $submission->submitter_position_name ?: ($empUser?->position?->name ?? '-');

        $statusGroup = match ($submission->status) {
            FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED => 'approved',
            FormSubmission::STATUS_REJECTED => 'rejected',
            FormSubmission::STATUS_VOID => 'void',
            default => 'waiting',
        };

        $statusLabel = match ($statusGroup) {
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'void' => 'Dibatalkan',
            default => 'Menunggu Approval',
        };

        $isInactive = in_array($statusGroup, ['rejected', 'void'], true);

        $valuesByName = $submission->values->keyBy('field_name');
        $valOf = static function (string $key) use ($valuesByName): string {
            $raw = trim((string) ($valuesByName->get($key)?->value ?? ''));
            if ($raw === '') {
                return '';
            }
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? implode(', ', array_filter($decoded, 'is_scalar')) : $raw;
        };

        $reason = '';
        foreach (['alasan_cuti', 'alasan_izin', 'uraian_tugas', 'alasan_perjalanan', 'maksud_tujuan', 'keperluan', 'alasan', 'keterangan', 'alasan_resign'] as $rk) {
            $candidate = $valOf($rk);
            if ($candidate !== '') {
                $reason = $candidate;
                break;
            }
        }
        if ($reason === '') {
            $reason = (string) ($submission->title ?? '-');
        }

        $extraInfo = [];
        $dest = $valOf('tempat_tujuan') ?: $valOf('tujuan_kota');
        if ($dest !== '') {
            $extraInfo[] = ['label' => 'Tujuan', 'value' => $dest];
        }
        $days = $valOf('jumlah_hari');
        if ($days !== '') {
            $extraInfo[] = ['label' => 'Durasi', 'value' => "{$days} Hari"];
        }
        $jamMulai = $valOf('jam_mulai');
        $jamSelesai = $valOf('jam_selesai');
        if ($jamMulai !== '' || $jamSelesai !== '') {
            $extraInfo[] = ['label' => 'Waktu', 'value' => trim("{$jamMulai} - {$jamSelesai} WIB", ' -')];
        }

        $startDisplay = Carbon::createFromFormat('Y-m-d', $range['start'])->format('d/m/Y');
        $endDisplay = Carbon::createFromFormat('Y-m-d', $range['end'])->format('d/m/Y');

        $approvals = $submission->approvals
            ->sortBy('step_order')
            ->values()
            ->map(static fn (FormApproval $appr): array => [
                'step_order' => $appr->step_order,
                'step_name' => $appr->step_name,
                'verifier_name' => $appr->verifier_name ?: ($appr->user?->name ?? '-'),
                'status' => $appr->status,
                'decided_at' => $appr->decided_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') . ($appr->decided_at ? ' WIB' : ''),
            ])
            ->all();

        return [
            'id' => $submission->id,
            'document_number' => $submission->document_number ?: ('DRAFT-' . $submission->id),
            'title' => $submission->title,
            'show_url' => route('submissions.show', $submission->id),
            'employee_name' => $employeeName,
            'employee_nip' => $employeeNip,
            'division_name' => $divisionName,
            'department_name' => $departmentName,
            'position_name' => $positionName,
            'form_name' => $submission->formType?->name ?? '-',
            'form_code' => $formCode,
            'category_key' => $cat['key'],
            'category_label' => $cat['label'],
            'start_date_iso' => $range['start'],
            'end_date_iso' => $range['end'],
            'start_date_display' => $startDisplay,
            'end_date_display' => $endDisplay,
            'date_range_display' => $startDisplay === $endDisplay ? $startDisplay : "{$startDisplay} s/d {$endDisplay}",
            'reason' => $reason,
            'status' => $submission->status,
            'status_group' => $statusGroup,
            'status_label' => $statusLabel,
            'is_inactive_history' => $isInactive,
            'extra_info' => $extraInfo,
            'approvals' => $approvals,
        ];
    }
}
