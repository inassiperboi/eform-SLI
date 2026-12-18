<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FormSubmission extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_WAITING_APPROVAL = 'waiting_approval';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_VOID = 'void';

    protected $fillable = [
        'form_type_id',
        'form_version',
        'document_number',
        'title',
        'status',
        'user_id',
        'created_by_user_id',
        'represented_employee_id',
        'delegation_id',
        'updated_by_user_id',
        'submitted_by',
        'submitted_at',
        'completed_at',
        'voided_by',
        'voided_at',
        'void_reason',
        'current_step_order',
        'total_steps',
        'approved_steps_count',
        'submitter_name',
        'submitter_employee_id',
        'submitter_division_name',
        'submitter_division_id',
        'submitter_department_name',
        'submitter_department_id',
        'submitter_position_name',
        'submitter_position_id',
        'submitter_email',
    ];

    protected function casts(): array
    {
        return [
            'form_version' => 'integer',
            'user_id' => 'integer',
            'created_by_user_id' => 'integer',
            'represented_employee_id' => 'integer',
            'delegation_id' => 'integer',
            'updated_by_user_id' => 'integer',
            'current_step_order' => 'integer',
            'total_steps' => 'integer',
            'approved_steps_count' => 'integer',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function formType(): BelongsTo
    {
        return $this->belongsTo(FormType::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function representedEmployee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'represented_employee_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(FormDelegation::class, 'delegation_id');
    }

    public function submitterUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function values(): HasMany
    {
        return $this->hasMany(FormSubmissionValue::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(FormAttachment::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(FormApproval::class)->orderBy('step_order');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ApprovalHistory::class)->orderBy('id');
    }

    public function currentApproval(): HasOne
    {
        return $this->hasOne(FormApproval::class)
            ->where('step_order', $this->current_step_order)
            ->whereIn('status', ['pending', 'in_review']);
    }

    public function hcConfirmation(): HasOne
    {
        return $this->hasOne(HcDocumentConfirmation::class, 'form_submission_id');
    }

    /**
     * Deletion Rule:
     * - For BA Penyimpangan (FBAP):
     *   * User must hold `has_document_delete_access` (or Super Admin).
     *   * Completed documents cannot be deleted.
     *   * Stage 0 (0 approvals): Pembuat/Membuat (with delete permission) may delete.
     *   * Stage 1 (initial/manager approved, awaiting Mengetahui): Mengetahui (with delete permission) may delete.
     *   * Stage 2 (Mengetahui approved / at Menyetujui BOD stage): Menyetujui (with delete permission) may delete.
     * - For other standard forms:
     *   * Count of actual approvals == 0: Submitter (or Super Admin) can delete.
     *   * Count of actual approvals >= 1: STRICTLY locked from deletion!
     */
    public function canBeDeletedBy(User $user): bool
    {
        $isFbap = strtoupper((string) ($this->formType?->code ?? '')) === 'FBAP';

        if ($isFbap) {
            if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_VOID, self::STATUS_REJECTED], true)) {
                return false;
            }

            if (!$user->canDeleteRestrictedDocuments()) {
                return false;
            }

            $approvals = $this->relationLoaded('approvals')
                ? $this->approvals->sortBy('step_order')->values()
                : $this->approvals()->orderBy('step_order')->get();

            $isMenyetujuiStep = static function (FormApproval $appr): bool {
                $text = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position . ' ' . $appr->verifier_division));

                return str_contains($text, 'menyetujui')
                    || str_contains($text, 'bod')
                    || str_contains($text, 'direktur')
                    || str_contains($text, 'komisaris')
                    || str_contains($text, 'direksi')
                    || str_contains($text, 'final approval')
                    || str_contains($text, 'human capital')
                    || str_contains($text, 'hr manager');
            };

            $menyetujuiSteps = $approvals->filter($isMenyetujuiStep)->values();
            $preMenyetujuiSteps = $approvals->reject($isMenyetujuiStep)->values();

            $mengetahuiSteps = $preMenyetujuiSteps->filter(function (FormApproval $appr): bool {
                $text = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position));

                return str_contains($text, 'mengetahui') || str_contains($text, 'general manager');
            })->values();

            if ($mengetahuiSteps->isEmpty() && $preMenyetujuiSteps->count() > 1) {
                $mengetahuiSteps = $preMenyetujuiSteps->slice(1)->values();
            }

            $membuatSteps = $preMenyetujuiSteps->reject(
                fn (FormApproval $a): bool => $mengetahuiSteps->contains('id', $a->id)
            )->values();

            $anyApproved = $approvals->where('status', FormApproval::STATUS_APPROVED)->isNotEmpty()
                || (int) $this->approved_steps_count >= 1;
            $mengetahuiApproved = $mengetahuiSteps->where('status', FormApproval::STATUS_APPROVED)->isNotEmpty();
            $menyetujuiInReviewOrApproved = $menyetujuiSteps->whereIn('status', [
                FormApproval::STATUS_IN_REVIEW,
                FormApproval::STATUS_APPROVED,
            ])->isNotEmpty();

            if (!$anyApproved) {
                if ($user->isSuperAdmin() || $user->isAdmin()) {
                    return true;
                }

                return (int) $user->id === (int) $this->user_id
                    || ($this->created_by_user_id !== null && (int) $user->id === (int) $this->created_by_user_id);
            }

            if ($mengetahuiApproved || $menyetujuiInReviewOrApproved || $mengetahuiSteps->isEmpty()) {
                if ($user->isSuperAdmin()) {
                    return true;
                }

                return $menyetujuiSteps->contains(fn (FormApproval $a): bool => (int) $a->user_id === (int) $user->id);
            }

            // Stage 1: Manager/initial membuat stage approved (or bypassed), awaiting Mengetahui
            if ($user->isSuperAdmin()) {
                return true;
            }

            return $mengetahuiSteps->contains(fn (FormApproval $a): bool => (int) $a->user_id === (int) $user->id)
                || ($membuatSteps->isEmpty() && $menyetujuiSteps->contains(fn (FormApproval $a): bool => (int) $a->user_id === (int) $user->id));
        }

        // If 1 or more verifiers have approved, deletion is strictly forbidden forever
        if ($this->approved_steps_count >= 1) {
            return false;
        }

        // Only owner, delegated creator, or super admin can delete when approved_steps_count == 0
        if (
            $user->id === $this->user_id
            || ($this->created_by_user_id !== null && $user->id === $this->created_by_user_id)
            || $user->hasRole('Super Administrator')
        ) {
            return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_SUBMITTED, self::STATUS_WAITING_APPROVAL]);
        }

        return false;
    }

    public function isAtHrStage(): bool
    {
        if (!in_array($this->status, [self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW, self::STATUS_SUBMITTED], true)) {
            return false;
        }

        $current = $this->relationLoaded('approvals')
            ? $this->approvals->firstWhere('step_order', $this->current_step_order)
            : $this->approvals()->with('user')->where('step_order', $this->current_step_order)->first();

        if (!$current || $current->status === FormApproval::STATUS_APPROVED) {
            return false;
        }

        $stepText = strtolower((string) ($current->step_name . ' ' . $current->verifier_position));

        return str_contains($stepText, 'hr')
            || str_contains($stepText, 'human capital')
            || str_contains($stepText, 'hcm')
            || str_contains($stepText, 'hc manager')
            || ($current->user?->isHr() ?? false);
    }

    public function hasOtherApproverApproval(): bool
    {
        $ownerIds = array_values(array_unique(array_filter([
            $this->user_id !== null ? (int) $this->user_id : null,
            $this->created_by_user_id !== null ? (int) $this->created_by_user_id : null,
        ])));

        if ($this->relationLoaded('approvals')) {
            return $this->approvals->contains(function (FormApproval $approval) use ($ownerIds): bool {
                return $approval->status === FormApproval::STATUS_APPROVED
                    && !in_array((int) $approval->user_id, $ownerIds, true);
            });
        }

        $query = $this->approvals()->where('status', FormApproval::STATUS_APPROVED);
        if (!empty($ownerIds)) {
            $query->whereNotIn('user_id', $ownerIds);
        }

        return $query->exists();
    }

    public function canBeEditedByOwnerBeforeApproval(User $user): bool
    {
        $isOwnerOrCreator = (int) $this->user_id === (int) $user->id
            || ($this->created_by_user_id !== null && (int) $this->created_by_user_id === (int) $user->id);

        if (!$isOwnerOrCreator) {
            return false;
        }

        if ($this->status === self::STATUS_DRAFT) {
            return true;
        }

        if (in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW], true)) {
            return !$this->hasOtherApproverApproval();
        }

        return false;
    }

    public function canBeEditedByHrAtHrStage(User $user): bool
    {
        return $user->isHr() && $this->isAtHrStage();
    }

    public function canBeEditedBy(User $user): bool
    {
        if ($this->canBeEditedByOwnerBeforeApproval($user)) {
            return true;
        }

        return $this->canBeEditedByHrAtHrStage($user);
    }

    public function canBeVoidedBy(User $user): bool
    {
        if (in_array($this->status, [self::STATUS_DRAFT, self::STATUS_VOID, self::STATUS_REJECTED], true)) {
            return false;
        }

        if ($user->hasRole('Super Administrator') || $user->can('documents.void')) {
            return true;
        }

        if (in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW], true)) {
            return $user->id === $this->user_id
                || ($this->created_by_user_id !== null && $user->id === $this->created_by_user_id)
                || $user->isHr();
        }

        return false;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isInReview(): bool
    {
        return $this->status === self::STATUS_IN_REVIEW;
    }

    public function isWaitingApproval(): bool
    {
        return in_array($this->status, [self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW]);
    }

    public function isFullyApproved(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_COMPLETED]);
    }

    /**
     * Determine whether a submission can be confirmed/sent to Human Capital (HC).
     * FBAP (Berita Acara Penyimpangan) and FPRD (Form Pengajuan dan Realisasi Dana) never use Send-to-HC,
     * and incomplete/void/rejected documents cannot be sent.
     */
    public function canSendToHc(): bool
    {
        $this->loadMissing('formType');
        if (in_array(strtoupper((string) ($this->formType?->code ?? '')), ['FBAP', 'FPRD'], true)) {
            return false;
        }

        return $this->isFullyApproved();
    }

    public function canDownloadPdf(?User $user = null): bool
    {
        if ($this->isFullyApproved()) {
            return true;
        }

        if (strtoupper((string) ($this->formType?->code ?? '')) === 'FBAP') {
            return true;
        }

        if ($user !== null && $user->isHr()) {
            return $this->hasApprovedByHr($user);
        }

        return false;
    }

    /**
     * Check whether HR (either the acting HR user or an HR approver) has approved a step on this submission.
     */
    public function hasApprovedByHr(?User $user = null): bool
    {
        $approvals = $this->relationLoaded('approvals')
            ? $this->approvals
            : $this->approvals()->with('user')->get();

        return $approvals->contains(function (FormApproval $approval) use ($user): bool {
            if ($approval->status !== FormApproval::STATUS_APPROVED) {
                return false;
            }

            if ($user !== null && (int) $approval->user_id === (int) $user->id) {
                return true;
            }

            $posLower = strtolower((string) ($approval->verifier_position ?? ''));
            $divLower = strtolower((string) ($approval->verifier_division ?? ''));

            return str_contains($posLower, 'hr')
                || str_contains($posLower, 'human capital')
                || str_contains($divLower, 'human capital')
                || ($approval->user?->isHr() ?? false);
        });
    }

    public function getValue(string $fieldName, mixed $default = null): mixed
    {
        $val = $this->values->firstWhere('field_name', $fieldName);
        if (!$val) {
            return $default;
        }
        
        $decoded = json_decode($val->value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $val->value;
    }

    /**
     * Normalize a date string from dd/mm/yyyy, d / m / Y, d-m-Y, or Y-m-d into canonical Y-m-d format.
     */
    public static function normalizeDateIso(?string $value): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $trimmed, $m) === 1) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }

            return null;
        }

        if (preg_match('/^(\d{1,2})\s*\/\s*(\d{1,2})\s*\/\s*(\d{4})$/', $trimmed, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }

            return null;
        }

        if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $trimmed, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }

            return null;
        }

        return null;
    }

    /**
     * Format a stored or submitted date value into dd/mm/yyyy display format.
     */
    public static function formatDateDisplay(?string $value, string $fallback = '-'): string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return $fallback;
        }

        $iso = self::normalizeDateIso($trimmed);
        if ($iso === null) {
            return $trimmed;
        }

        [$year, $month, $day] = explode('-', $iso);

        return "{$day}/{$month}/{$year}";
    }

    /**
     * Format an associative date range array into dd/mm/yyyy s/d dd/mm/yyyy.
     *
     * @param  array{start?: mixed, end?: mixed}|null  $range
     */
    public static function formatDateRangeDisplay(?array $range, string $fallback = '-'): string
    {
        if ($range === null) {
            return $fallback;
        }

        $startRaw = isset($range['start']) && is_scalar($range['start']) ? (string) $range['start'] : '';
        $endRaw = isset($range['end']) && is_scalar($range['end']) ? (string) $range['end'] : '';

        $start = self::formatDateDisplay($startRaw, '');
        $end = self::formatDateDisplay($endRaw, '');

        if ($start === '' && $end === '') {
            return $fallback;
        }

        if ($start !== '' && $end !== '') {
            return "{$start} s/d {$end}";
        }

        return $start !== '' ? $start : $end;
    }

    /**
     * Determine whether a field definition or field key represents a date value.
     */
    public static function isDateFieldOrName(?FormField $fieldDef, string $fieldName): bool
    {
        if ($fieldDef !== null && $fieldDef->type === 'date') {
            return true;
        }

        return preg_match('/(^tanggal$|tanggal_|_tanggal|^tgl_|_tgl$)/i', $fieldName) === 1;
    }

    /**
     * Normalize any 24-hour or AM/PM time string into strict 24-hour HH:mm format.
     */
    public static function normalizeTime24h(?string $value): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\s*[:.]\s*(\d{2})(?::\d{2})?\s*(AM|PM)?$/i', $trimmed, $m) === 1) {
            $hour = (int) $m[1];
            $minute = (int) $m[2];
            $ampm = isset($m[3]) ? strtoupper($m[3]) : '';

            if ($ampm !== '') {
                if ($hour < 1 || $hour > 12 || $minute < 0 || $minute > 59) {
                    return null;
                }
                if ($ampm === 'PM' && $hour < 12) {
                    $hour += 12;
                } elseif ($ampm === 'AM' && $hour === 12) {
                    $hour = 0;
                }
            }

            if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
                return null;
            }

            return sprintf('%02d:%02d', $hour, $minute);
        }

        return null;
    }

    /**
     * Determine whether a field definition or field name represents a time input.
     */
    public static function isTimeFieldOrName(?FormField $fieldDef, string $fieldName): bool
    {
        if ($fieldDef !== null && $fieldDef->type === 'time') {
            return true;
        }

        return preg_match('/^(jam|waktu)(_|$)/i', $fieldName) === 1;
    }

    /**
     * Parse numeric or Indonesian/standard currency strings into float.
     */
    public static function parseNumericValue(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (!is_scalar($value)) {
            return 0.0;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return 0.0;
        }

        if (is_numeric($str)) {
            return (float) $str;
        }

        $clean = preg_replace('/[^\d,.\-]/', '', $str) ?? '';
        if ($clean === '' || $clean === '-') {
            return 0.0;
        }

        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $normalized = str_replace('.', '', $clean);
            $normalized = str_replace(',', '.', $normalized);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        if (str_contains($clean, ',')) {
            $normalized = str_replace(',', '.', $clean);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $clean) === 1) {
            $normalized = str_replace('.', '', $clean);

            return is_numeric($normalized) ? (float) $normalized : 0.0;
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    /**
     * Sum nominal currency values from either repeatable rows or a legacy scalar amount.
     */
    public static function sumRepeaterNominal(mixed $rawValue): float
    {
        if (is_array($rawValue)) {
            $sum = 0.0;
            foreach ($rawValue as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $candidate = $row['nominal'] ?? $row['biaya'] ?? $row['subtotal'] ?? 0;
                $sum += self::parseNumericValue($candidate);
            }

            return $sum;
        }

        return self::parseNumericValue($rawValue);
    }

    /**
     * Format currency amounts in Indonesian Rupiah dot-thousands and comma-decimals (Rp X.XXX.XXX,00).
     */
    public static function formatCurrencyDisplay(mixed $value, int $decimals = 2): string
    {
        $numeric = self::parseNumericValue($value);

        return 'Rp ' . number_format($numeric, $decimals, ',', '.');
    }

    /**
     * Convert numeric amounts to Indonesian spelled-out Rupiah words (Terbilang).
     */
    public static function terbilang(mixed $value): string
    {
        $numeric = round(self::parseNumericValue($value), 2);
        if (abs($numeric) < 0.005) {
            return 'Nol Rupiah';
        }

        $isNegative = $numeric < 0;
        $absValue = abs($numeric);
        $formatted = number_format($absValue, 2, '.', '');
        [$intPartStr, $decPartStr] = explode('.', $formatted);
        $intPart = (int) $intPartStr;

        $words = $intPart === 0 ? 'Nol' : self::terbilangInteger($intPart);
        $words = preg_replace('/\s+/', ' ', trim($words)) ?? trim($words);

        if ((int) $decPartStr > 0) {
            $digitWords = [
                '0' => 'Nol',
                '1' => 'Satu',
                '2' => 'Dua',
                '3' => 'Tiga',
                '4' => 'Empat',
                '5' => 'Lima',
                '6' => 'Enam',
                '7' => 'Tujuh',
                '8' => 'Delapan',
                '9' => 'Sembilan',
            ];
            $decWords = [];
            foreach (str_split($decPartStr) as $ch) {
                if (isset($digitWords[$ch])) {
                    $decWords[] = $digitWords[$ch];
                }
            }
            if (!empty($decWords)) {
                $words .= ' Koma ' . implode(' ', $decWords);
            }
        }

        return ($isNegative ? 'Minus ' : '') . $words . ' Rupiah';
    }

    /**
     * Recursive Indonesian number-to-words helper for non-negative integers.
     */
    protected static function terbilangInteger(int $number): string
    {
        $units = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        if ($number < 12) {
            return $units[$number];
        }
        if ($number < 20) {
            return self::terbilangInteger($number - 10) . ' Belas';
        }
        if ($number < 100) {
            $tens = self::terbilangInteger(intdiv($number, 10)) . ' Puluh';
            $rem = $number % 10;

            return $rem > 0 ? $tens . ' ' . self::terbilangInteger($rem) : $tens;
        }
        if ($number < 200) {
            $rem = $number - 100;

            return $rem > 0 ? 'Seratus ' . self::terbilangInteger($rem) : 'Seratus';
        }
        if ($number < 1000) {
            $hundreds = self::terbilangInteger(intdiv($number, 100)) . ' Ratus';
            $rem = $number % 100;

            return $rem > 0 ? $hundreds . ' ' . self::terbilangInteger($rem) : $hundreds;
        }
        if ($number < 2000) {
            $rem = $number - 1000;

            return $rem > 0 ? 'Seribu ' . self::terbilangInteger($rem) : 'Seribu';
        }
        if ($number < 1000000) {
            $thousands = self::terbilangInteger(intdiv($number, 1000)) . ' Ribu';
            $rem = $number % 1000;

            return $rem > 0 ? $thousands . ' ' . self::terbilangInteger($rem) : $thousands;
        }
        if ($number < 1000000000) {
            $millions = self::terbilangInteger(intdiv($number, 1000000)) . ' Juta';
            $rem = $number % 1000000;

            return $rem > 0 ? $millions . ' ' . self::terbilangInteger($rem) : $millions;
        }
        if ($number < 1000000000000) {
            $billions = self::terbilangInteger(intdiv($number, 1000000000)) . ' Miliar';
            $rem = $number % 1000000000;

            return $rem > 0 ? $billions . ' ' . self::terbilangInteger($rem) : $billions;
        }

        $trillions = self::terbilangInteger(intdiv($number, 1000000000000)) . ' Triliun';
        $rem = $number % 1000000000000;

        return $rem > 0 ? $trillions . ' ' . self::terbilangInteger($rem) : $trillions;
    }

    /**
     * Extract the requested date or date range from form values (e.g. leave period, business travel dates).
     *
     * @return array{label: string, date: string, note: ?string}
     */
    public function getRequestedDateMeta(): array
    {
        $values = $this->relationLoaded('values')
            ? $this->values
            : $this->values()->get();

        $valMap = [];
        foreach ($values as $v) {
            $valMap[$v->field_name] = $v->value;
        }

        $getScalar = static function (string $key) use ($valMap): string {
            return isset($valMap[$key]) && is_scalar($valMap[$key])
                ? trim((string) $valMap[$key])
                : '';
        };

        $formatPair = static function (string $startRaw, string $endRaw): string {
            $start = self::formatDateDisplay($startRaw, '');
            $end = self::formatDateDisplay($endRaw, '');

            if ($start !== '' && $end !== '') {
                return $start === $end ? $start : "{$start} s/d {$end}";
            }

            return $start !== '' ? $start : $end;
        };

        $formCode = strtoupper((string) ($this->formType?->code ?? ''));

        // 1. Leave / Training start-end range
        $tglMulai = $getScalar('tanggal_mulai');
        $tglSelesai = $getScalar('tanggal_selesai');
        if ($tglMulai !== '' || $tglSelesai !== '') {
            $days = (int) $getScalar('jumlah_hari');
            $note = match (true) {
                $formCode === 'FPC' && $days > 0 => "{$days} Hari",
                $formCode === 'FPI' && $days > 0 => "{$days} Hari (Potong Gaji)",
                default => null,
            };
            $label = match ($formCode) {
                'FPC' => 'Periode Cuti',
                'FPI' => 'Periode Izin',
                'FPP' => 'Jadwal Pelatihan',
                default => 'Periode',
            };

            return [
                'label' => $label,
                'date' => $formatPair($tglMulai, $tglSelesai),
                'note' => $note,
            ];
        }

        // 2. Business Travel / SPPD start-end range
        $tglBerangkat = $getScalar('tanggal_berangkat');
        $tglKembali = $getScalar('tanggal_kembali');
        if ($tglBerangkat !== '' || $tglKembali !== '') {
            return [
                'label' => 'Tanggal Dinas',
                'date' => $formatPair($tglBerangkat, $tglKembali),
                'note' => null,
            ];
        }

        // 3. Explicit single-date fields by form type
        $jamMulai = self::normalizeTime24h($getScalar('jam_mulai'));
        $jamSelesai = self::normalizeTime24h($getScalar('jam_selesai'));
        $timeNote = ($jamMulai && $jamSelesai) ? "{$jamMulai} - {$jamSelesai} WIB" : null;

        if ($getScalar('tanggal_izin') !== '') {
            return [
                'label' => 'Tanggal Izin',
                'date' => self::formatDateDisplay($getScalar('tanggal_izin')),
                'note' => $timeNote,
            ];
        }

        if ($getScalar('tanggal_lembur') !== '') {
            return [
                'label' => 'Tanggal Lembur',
                'date' => self::formatDateDisplay($getScalar('tanggal_lembur')),
                'note' => $timeNote,
            ];
        }

        if ($getScalar('tanggal_dibutuhkan') !== '') {
            return [
                'label' => 'Tgl Dibutuhkan',
                'date' => self::formatDateDisplay($getScalar('tanggal_dibutuhkan')),
                'note' => null,
            ];
        }

        if ($getScalar('tanggal_efektif_resign') !== '') {
            return [
                'label' => 'Efektif Resign',
                'date' => self::formatDateDisplay($getScalar('tanggal_efektif_resign')),
                'note' => null,
            ];
        }

        if ($getScalar('tanggal_berita_acara') !== '') {
            return [
                'label' => 'Tgl Berita Acara',
                'date' => self::formatDateDisplay($getScalar('tanggal_berita_acara')),
                'note' => null,
            ];
        }

        $tglPengajuan = $getScalar('pengajuan_tanggal');
        $tglRealisasi = $getScalar('realisasi_tanggal');
        if ($tglPengajuan !== '' || $tglRealisasi !== '') {
            return [
                'label' => 'Tanggal Dana',
                'date' => $formatPair($tglPengajuan, $tglRealisasi),
                'note' => null,
            ];
        }

        // 4. Generic fallback for custom form fields with date_range or date values
        foreach ($values as $v) {
            $raw = trim((string) $v->value);
            if ($raw === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && (isset($decoded['start']) || isset($decoded['end']))) {
                $rangeText = self::formatDateRangeDisplay($decoded, '');
                if ($rangeText !== '') {
                    return [
                        'label' => $v->field_label ?: 'Tanggal Permintaan',
                        'date' => $rangeText,
                        'note' => null,
                    ];
                }
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 || self::isDateFieldOrName(null, (string) $v->field_name)) {
                $fmt = self::formatDateDisplay($raw, '');
                if ($fmt !== '') {
                    return [
                        'label' => $v->field_label ?: 'Tanggal Permintaan',
                        'date' => $fmt,
                        'note' => null,
                    ];
                }
            }
        }

        // 5. Fallback to submission timestamp
        return [
            'label' => 'Tgl Pengajuan',
            'date' => $this->submitted_at
                ? $this->submitted_at->timezone('Asia/Jakarta')->format('d/m/Y')
                : ($this->created_at ? $this->created_at->timezone('Asia/Jakarta')->format('d/m/Y') : '-'),
            'note' => null,
        ];
    }

    /**
     * Format requested date summary as a single plain string.
     */
    public function getRequestedDateSummary(): string
    {
        $meta = $this->getRequestedDateMeta();

        return $meta['date'];
    }

    /**
     * Resolve the actual execution/activity date range (YYYY-MM-DD) from form fields.
     * Never falls back to created_at or submitted_at.
     *
     * @return array{start: string, end: string}|null
     */
    public function getExecutionDateRangeIso(): ?array
    {
        $values = $this->relationLoaded('values')
            ? $this->values
            : $this->values()->with('field')->get();

        $byName = $values->keyBy('field_name');

        $getIso = static function (string $key) use ($byName): ?string {
            $item = $byName->get($key);
            if (!$item) {
                return null;
            }
            $raw = trim((string) $item->value);
            if ($raw === '') {
                return null;
            }

            return self::normalizeDateIso($raw);
        };

        $buildRange = static function (?string $start, ?string $end): ?array {
            if ($start === null && $end === null) {
                return null;
            }
            $s = $start ?? $end;
            $e = $end ?? $start;
            if ($e < $s) {
                $e = $s;
            }

            return ['start' => $s, 'end' => $e];
        };

        // 1. Start/end date pairs (Cuti, Izin, Pelatihan, Perjalanan Dinas / SPPD)
        if (($range = $buildRange($getIso('tanggal_mulai'), $getIso('tanggal_selesai'))) !== null) {
            return $range;
        }
        if (($range = $buildRange($getIso('tanggal_berangkat'), $getIso('tanggal_kembali'))) !== null) {
            return $range;
        }

        // 2. Known single execution date fields
        foreach ([
            'tanggal_izin',
            'tanggal_lembur',
            'tanggal_efektif_resign',
            'tanggal_dibutuhkan',
            'tanggal_berita_acara',
        ] as $singleKey) {
            $iso = $getIso($singleKey);
            if ($iso !== null) {
                return ['start' => $iso, 'end' => $iso];
            }
        }

        if (($range = $buildRange($getIso('pengajuan_tanggal'), $getIso('realisasi_tanggal'))) !== null) {
            return $range;
        }

        // 3. Generic fallback for any date_range or date field in the form (excluding timestamps)
        foreach ($values as $v) {
            $raw = trim((string) $v->value);
            if ($raw === '') {
                continue;
            }
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && (isset($decoded['start']) || isset($decoded['end']))) {
                $s = isset($decoded['start']) ? self::normalizeDateIso((string) $decoded['start']) : null;
                $e = isset($decoded['end']) ? self::normalizeDateIso((string) $decoded['end']) : null;
                if (($range = $buildRange($s, $e)) !== null) {
                    return $range;
                }
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 || self::isDateFieldOrName($v->field, (string) $v->field_name)) {
                $iso = self::normalizeDateIso($raw);
                if ($iso !== null) {
                    return ['start' => $iso, 'end' => $iso];
                }
            }
        }

        return null;
    }

    /**
     * Determine whether the user (HR / Admin) may fill or edit FPRD bank transfer details before completion.
     */
    public function canEditFprdBankDetails(User $user): bool
    {
        if (strtoupper((string) ($this->formType?->code ?? '')) !== 'FPRD') {
            return false;
        }

        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_REJECTED, self::STATUS_VOID], true)) {
            return false;
        }

        return $user->isHr() || $user->isHumanCapitalManager() || $user->isAdmin();
    }

    /**
     * Determine whether the user (HR only) may fill or edit FPRD Realisasi details before completion.
     */
    public function canEditFprdRealisasiDetails(User $user): bool
    {
        if (strtoupper((string) ($this->formType?->code ?? '')) !== 'FPRD') {
            return false;
        }

        if (in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_REJECTED, self::STATUS_VOID], true)) {
            return false;
        }

        return $user->isHr();
    }

    /**
     * Determine whether this FPRD is currently at the post-Finance HR Realisasi entry stage.
     */
    public function isFprdAwaitingHrRealisasi(): bool
    {
        if (strtoupper((string) ($this->formType?->code ?? '')) !== 'FPRD') {
            return false;
        }

        if (!in_array($this->status, [self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW], true)) {
            return false;
        }

        $current = $this->approvals()
            ->where('step_order', $this->current_step_order)
            ->first();

        return $current !== null
            && str_contains(strtolower((string) $current->step_name), 'pengisian realisasi');
    }

    /**
     * Determine whether HR is allowed to edit FBPD form data & cost breakdowns at the HR review stage.
     */
    public function canEditFbpdByHr(User $user): bool
    {
        if (strtoupper((string) ($this->formType?->code ?? '')) !== 'FBPD') {
            return false;
        }

        if (!in_array($this->status, [self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW], true)) {
            return false;
        }

        if (!$user->isHr()) {
            return false;
        }

        $current = $this->relationLoaded('approvals')
            ? $this->approvals->firstWhere('step_order', $this->current_step_order)
            : $this->approvals()->where('step_order', $this->current_step_order)->first();

        if (!$current || $current->status === FormApproval::STATUS_APPROVED) {
            return false;
        }

        $stepText = strtolower((string) ($current->step_name . ' ' . $current->verifier_position));

        return str_contains($stepText, 'hr')
            || str_contains($stepText, 'human capital')
            || (int) $current->user_id === (int) $user->id;
    }

    /**
     * Determine whether HR is allowed to add or update HR notes on Form Pengajuan Izin (FPI).
     */
    public function canEditFpiHrNotes(User $user): bool
    {
        if (strtoupper((string) ($this->formType?->code ?? '')) !== 'FPI') {
            return false;
        }

        if (in_array($this->status, [self::STATUS_DRAFT, self::STATUS_VOID, self::STATUS_REJECTED], true)) {
            return false;
        }

        return $user->isHr() || $user->isAdmin();
    }

    /**
     * Human-readable stage-aware status label.
     */
    public function getDetailedStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_COMPLETED, self::STATUS_APPROVED => 'Dokumen Selesai',
            self::STATUS_REJECTED, self::STATUS_VOID => 'Ditolak / Dibatalkan',
            self::STATUS_WAITING_APPROVAL, self::STATUS_IN_REVIEW, self::STATUS_SUBMITTED => (function (): string {
                $current = $this->relationLoaded('approvals')
                    ? $this->approvals->firstWhere('step_order', $this->current_step_order)
                    : $this->approvals()->where('step_order', $this->current_step_order)->first();

                if ($current) {
                    $txt = strtolower((string) ($current->step_name . ' ' . $current->verifier_position));
                    if (str_contains($txt, 'hr') || str_contains($txt, 'human capital')) {
                        return 'Menunggu Pemeriksaan HR';
                    }
                    if (str_contains($txt, 'bod') || str_contains($txt, 'direktur') || str_contains($txt, 'direksi')) {
                        return 'Menunggu Approval BOD';
                    }
                    if (str_contains($txt, 'general manager') || str_contains($txt, 'gm')) {
                        return 'Menunggu Approval GM';
                    }
                    if (str_contains($txt, 'manager') || str_contains($txt, 'atasan') || str_contains($txt, 'division')) {
                        return 'Menunggu Approval Manager';
                    }
                }

                return 'Menunggu Persetujuan';
            })(),
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }
}
