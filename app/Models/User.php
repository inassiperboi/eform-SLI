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
        'manager_id',
        'approver_level2_id',
        'skip_level2_approval',
        'approver_level3_id',
        'skip_level3_approval',
        'phone',
        'signature_path',
        'is_active',
        'has_hc_access',
        'has_policy_access',
        'has_document_delete_access',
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
            'has_document_delete_access' => 'boolean',
            'skip_level2_approval' => 'boolean',
            'skip_level3_approval' => 'boolean',
        ];
    }

    public function formDelegations(): HasMany
    {
        return $this->hasMany(FormDelegation::class, 'delegator_user_id');
    }

    public function activeFormDelegations(): HasMany
    {
        return $this->hasMany(FormDelegation::class, 'delegator_user_id')->where('is_active', true);
    }

    public function hasActiveHppDelegation(): bool
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('form_delegations')) {
            return false;
        }

        return $this->activeFormDelegations()
            ->whereHas('formMenu', fn ($q) => $q->where('code', FormMenu::CODE_HPP1))
            ->whereHas('representedEmployee', fn ($q) => $q->where('is_active', true))
            ->exists();
    }

    public function canCreateHpp(): bool
    {
        return $this->canAccessHpp() || $this->hasActiveHppDelegation();
    }

    public function canViewDocumentAudit(): bool
    {
        return $this->isAdmin() || $this->can('audit.view') || $this->can('documents.audit');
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

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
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

        if (str_contains($posName, 'sekretaris')) {
            return false;
        }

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

        return str_contains($posName, 'human capital')
            || str_contains($posName, 'hr ')
            || str_contains($posName, 'hrd')
            || str_ends_with($posName, 'hr')
            || (bool) $this->has_hc_access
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
     * Rincian lengkap jatah, potongan cuti bersama, penyesuaian individu, penggunaan pribadi, dan sisa cuti tahunan.
     *
     * @return array{
     *     year: int,
     *     default_quota: int,
     *     joint_leave_deduct: int,
     *     policy_quota: int,
     *     individual_adjustment: int,
     *     quota: int,
     *     used_approved: int,
     *     used_pending: int,
     *     used: int,
     *     remaining: int
     * }
     */
    public function getAnnualLeaveBreakdown(int $year, ?int $excludeSubmissionId = null): array
    {
        $calendarService = app(\App\Services\WorkCalendarService::class);
        $defaultQuota = $calendarService->getDefaultQuota($year);
        $jointLeaveDeduct = $calendarService->getJointLeaveDeductCount($year);
        $policyQuota = $defaultQuota - $jointLeaveDeduct;

        $record = $this->relationLoaded('annualLeaves')
            ? $this->annualLeaves->firstWhere('year', $year)
            : UserAnnualLeave::where('user_id', $this->id)->where('year', $year)->first();

        $individualAdjustment = $record ? (int) $record->adjustment_days : 0;
        $effectiveQuota = $policyQuota + $individualAdjustment;

        $usage = $this->getUsedAnnualLeaveBreakdown($year, $excludeSubmissionId);

        return [
            'year' => $year,
            'default_quota' => $defaultQuota,
            'joint_leave_deduct' => $jointLeaveDeduct,
            'policy_quota' => $policyQuota,
            'individual_adjustment' => $individualAdjustment,
            'quota' => $effectiveQuota,
            'used_approved' => $usage['approved'],
            'used_pending' => $usage['pending'],
            'used' => $usage['total'],
            'remaining' => $effectiveQuota - $usage['total'],
        ];
    }

    /**
     * Jatah cuti tahunan pegawai berdasarkan kebijakan kalender kerja (default 12 hari - cuti bersama memotong cuti)
     * ditambah penyesuaian khusus individu bila ada.
     */
    public function getAnnualLeaveQuota(int $year): int
    {
        $policyQuota = app(\App\Services\WorkCalendarService::class)->getPolicyQuota($year);

        $record = $this->relationLoaded('annualLeaves')
            ? $this->annualLeaves->firstWhere('year', $year)
            : UserAnnualLeave::where('user_id', $this->id)->where('year', $year)->first();

        $individualAdjustment = $record ? (int) $record->adjustment_days : 0;

        return $policyQuota + $individualAdjustment;
    }

    /**
     * Menghitung rincian hari cuti tahunan yang telah disetujui dan yang sedang menunggu persetujuan.
     *
     * @return array{approved: int, pending: int, total: int}
     */
    public function getUsedAnnualLeaveBreakdown(int $year, ?int $excludeSubmissionId = null): array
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
                $q->whereHas('values', function ($vq) use ($year) {
                    $vq->where('field_name', 'tanggal_mulai')
                        ->where(function ($dq) use ($year): void {
                            $dq->where('value', 'like', "{$year}-%")
                                ->orWhere('value', 'like', "%/{$year}");
                        });
                })->orWhere(function ($sq) use ($year): void {
                    $sq->whereDoesntHave('values', function ($vq): void {
                        $vq->where('field_name', 'tanggal_mulai');
                    })->whereYear('submitted_at', $year);
                });
            });

        if ($excludeSubmissionId) {
            $query->where('id', '!=', $excludeSubmissionId);
        }

        $submissions = $query->with('values')->get();
        $approvedDays = 0;
        $pendingDays = 0;

        foreach ($submissions as $sub) {
            $jenisCuti = $sub->getValue('jenis_cuti');
            // Hanya cuti tahunan yang memotong kuota cuti tahunan
            if (!$jenisCuti || strtolower((string) $jenisCuti) === 'tahunan') {
                $days = (int) ($sub->getValue('jumlah_hari') ?? 0);
                if (in_array($sub->status, [FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED], true)) {
                    $approvedDays += $days;
                } else {
                    $pendingDays += $days;
                }
            }
        }

        return [
            'approved' => $approvedDays,
            'pending' => $pendingDays,
            'total' => $approvedDays + $pendingDays,
        ];
    }

    /**
     * Menghitung total hari cuti tahunan yang telah digunakan/diajukan pada tahun kalender tertentu.
     */
    public function getUsedAnnualLeaveDays(int $year, ?int $excludeSubmissionId = null): int
    {
        return $this->getUsedAnnualLeaveBreakdown($year, $excludeSubmissionId)['total'];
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

    /**
     * Determine whether this user has general access to the confidential FORM HPP 1 module.
     * Restricted to Divisi Bisnis, BOD, HR, Administrator, or explicit `hpp1.access` permission.
     */
    public function canAccessHpp(): bool
    {
        if ($this->isAdmin() || $this->isSuperAdmin() || $this->isBod() || $this->isHr()) {
            return true;
        }

        if ($this->can('hpp1.access')) {
            return true;
        }

        if ($this->isBusinessTeam()) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether this user belongs to Divisi Bisnis & Logistik (Tim Bisnis).
     */
    public function isBusinessTeam(): bool
    {
        $divisionCode = strtoupper((string) ($this->division?->code ?? ''));
        $divisionName = strtolower((string) ($this->division?->name ?? ''));
        $departmentName = strtolower((string) ($this->department?->name ?? ''));

        return in_array($divisionCode, ['DIV-BUS', 'BIS'], true)
            || str_contains($divisionName, 'bisnis')
            || str_contains($divisionName, 'business')
            || str_contains($departmentName, 'bisnis')
            || str_contains($departmentName, 'business');
    }

    /**
     * Determine whether this user belongs to Divisi Bisnis or BOD (eligible HPP 1 collaborator).
     */
    public function isBusinessDivisionOrBod(): bool
    {
        if ($this->isBod()) {
            return true;
        }

        $divisionCode = strtoupper((string) ($this->division?->code ?? ''));
        $divisionName = strtolower((string) ($this->division?->name ?? ''));

        return in_array($divisionCode, ['DIV-BUS', 'BIS'], true)
            || str_contains($divisionName, 'bisnis');
    }

    /**
     * Determine whether this user is either authorized in HPP 1 or assigned as a signer on at least one HPP 1 document.
     */
    public function hasAnyHppVisibility(): bool
    {
        if ($this->canCreateHpp()) {
            return true;
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('hpp_document_contributors')
            && $this->hppContributions()->exists()) {
            return true;
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('hpp_signers')) {
            return false;
        }

        return HppSigner::where(function ($q): void {
            $q->where('user_id', $this->id)
                ->orWhere('email', $this->email);
        })->whereHas('revision.document', function ($dq): void {
            $dq->whereNotIn('status', [
                HppDocument::STATUS_DRAFT,
                HppDocument::STATUS_CANCELLED,
            ]);
        })->exists();
    }

    /**
     * Determine whether this user can access the folder-style Employee Submission Recap.
     */
    public function hppContributions(): HasMany
    {
        return $this->hasMany(HppDocumentContributor::class, 'user_id');
    }

    public function canManageHppMasters(): bool
    {
        return $this->isAdmin()
            || $this->isSuperAdmin()
            || $this->can('hpp1.master_manage')
            || $this->canAccessHpp();
    }

    public function canAccessEmployeeRecap(): bool
    {
        return $this->isAdmin()
            || $this->isSuperAdmin()
            || $this->isGeneralManager()
            || $this->isBod()
            || $this->isHr()
            || $this->canManageAnnualLeave()
            || $this->canAccessHcDocumentConfirmation()
            || $this->can('documents.view_all');
    }

    /**
     * Hak akses hapus dokumen (BA & HPP) yang diatur melalui Master Pegawai & Akun Pengguna.
     */
    public function canDeleteRestrictedDocuments(): bool
    {
        return $this->isSuperAdmin()
            || (bool) $this->has_document_delete_access
            || $this->can('documents.delete');
    }
}
