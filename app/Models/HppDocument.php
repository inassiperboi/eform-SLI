<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HppDocument extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'Draft';
    public const STATUS_PREVIEW = 'Preview';
    public const STATUS_WAITING_SIGNATURE = 'Waiting for Signature';
    public const STATUS_PARTIALLY_APPROVED = 'Partially Approved';
    public const STATUS_REVISION_REQUESTED = 'Revision Requested';
    public const STATUS_REJECTED = 'Rejected';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_AMENDED = 'Amended';
    public const STATUS_CANCELLED = 'Dibatalkan';

    protected $fillable = [
        'hpp_project_id',
        'sequence_number',
        'base_document_number',
        'current_revision_number',
        'current_revision_id',
        'status',
        'version_lock',
        'current_version_number',
        'created_by',
        'created_by_user_id',
        'represented_employee_id',
        'delegation_id',
        'updated_by',
        'cancelled_by_user_id',
        'cancelled_at',
        'cancel_reason',
        'completed_at',
        'last_modified_at',
        'last_modified_by_name',
        'editing_by_user_id',
        'editing_heartbeat_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence_number' => 'integer',
            'current_revision_number' => 'integer',
            'current_revision_id' => 'integer',
            'version_lock' => 'integer',
            'current_version_number' => 'integer',
            'created_by' => 'integer',
            'created_by_user_id' => 'integer',
            'represented_employee_id' => 'integer',
            'delegation_id' => 'integer',
            'updated_by' => 'integer',
            'cancelled_by_user_id' => 'integer',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_modified_at' => 'datetime',
            'editing_by_user_id' => 'integer',
            'editing_heartbeat_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(HppProject::class, 'hpp_project_id');
    }

    public function currentRevision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'current_revision_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(HppRevision::class)->orderBy('revision_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(FormDelegation::class, 'delegation_id');
    }

    /**
     * Public/business-facing owner identity ("Atas Nama"), falling back to legacy creator when undelegated.
     */
    public function displayOwnerName(): string
    {
        return $this->representedEmployee?->name ?? $this->creator?->name ?? '-';
    }

    /**
     * Last modifier label safe for business views (masks internal delegator unless viewer holds audit access).
     */
    public function displayLastModifiedByFor(?User $viewer = null): string
    {
        if ($viewer && $viewer->canViewDocumentAudit()) {
            return (string) ($this->last_modified_by_name ?: $this->updatedByUser?->name ?: $this->creator?->name ?: 'User');
        }

        if (
            $this->delegation_id !== null
            && ((int) ($this->updated_by ?? $this->created_by_user_id) === (int) $this->created_by_user_id)
        ) {
            return $this->displayOwnerName();
        }

        return (string) ($this->last_modified_by_name ?: $this->displayOwnerName());
    }

    public function approvalHistories(): HasMany
    {
        return $this->hasMany(HppApprovalHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function contributors(): HasMany
    {
        return $this->hasMany(HppDocumentContributor::class)->orderBy('id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(HppDocumentVersion::class)->orderByDesc('version_number');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function activeLock(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(HppDocumentLock::class, 'hpp_document_id');
    }

    public function getValidActiveLock(): ?HppDocumentLock
    {
        $lock = $this->relationLoaded('activeLock')
            ? $this->activeLock
            : $this->activeLock()->with('lockedByUser')->first();

        if (!$lock || $lock->isExpired()) {
            return null;
        }

        return $lock;
    }

    public function isFinalCompleted(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isCancelled(): bool
    {
        return in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_REJECTED], true);
    }

    public function displayStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_WAITING_SIGNATURE, self::STATUS_PARTIALLY_APPROVED => 'Menunggu Approval',
            self::STATUS_CANCELLED, self::STATUS_REJECTED => 'Dibatalkan',
            self::STATUS_APPROVED => 'Dokumen Selesai',
            default => 'Draft',
        };
    }

    public function editingByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editing_by_user_id');
    }

    public function activeConcurrentEditor(?User $viewer = null): ?User
    {
        if (
            !$this->editing_by_user_id
            || !$this->editing_heartbeat_at
            || $this->editing_heartbeat_at->lt(now()->subMinutes(3))
        ) {
            return null;
        }

        if ($viewer && (int) $this->editing_by_user_id === (int) $viewer->id) {
            return null;
        }

        return $this->editingByUser;
    }

    /**
     * Format revision document number cleanly (e.g. 001/SLI/XII/2026 or 001/SLI/XII/2026-1).
     */
    public function formatRevisionNumber(int $revisionNumber): string
    {
        if ($revisionNumber <= 0) {
            return $this->base_document_number;
        }

        return "{$this->base_document_number}-{$revisionNumber}";
    }

    /**
     * Determine whether the given user is authorized to view this confidential HPP document.
     */
    public function isAccessibleBy(User $user): bool
    {
        if ($user->canAccessHpp()) {
            return true;
        }

        if (
            (int) $this->created_by === (int) $user->id
            || ($this->created_by_user_id !== null && (int) $this->created_by_user_id === (int) $user->id)
            || ($this->represented_employee_id !== null && (int) $this->represented_employee_id === (int) $user->id)
        ) {
            return true;
        }

        if ($this->contributors()->where('user_id', $user->id)->exists()) {
            return true;
        }

        return $this->revisions()
            ->whereHas('signers', function ($query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->exists();
    }

    /**
     * Determine whether the given user has editing privileges on this document.
     */
    public function canBeEditedBy(User $user): bool
    {
        if (
            $user->canAccessHpp()
            || (int) $this->created_by === (int) $user->id
            || ($this->created_by_user_id !== null && (int) $this->created_by_user_id === (int) $user->id)
        ) {
            return true;
        }

        return $this->contributors()
            ->where('user_id', $user->id)
            ->where('role', HppDocumentContributor::ROLE_EDITOR)
            ->exists();
    }

    /**
     * Determine whether the given user may manage collaborators/contributors on this document.
     */
    public function canManageContributors(User $user): bool
    {
        return $user->isAdmin()
            || $user->canAccessHpp()
            || (int) $this->created_by === (int) $user->id
            || ($this->created_by_user_id !== null && (int) $this->created_by_user_id === (int) $user->id);
    }

    /**
     * Determine whether this document may be permanently deleted by the user.
     * Rules:
     * - User must hold explicit delete permission (`has_document_delete_access` / Super Admin).
     * - Completed/Approved final documents cannot be deleted.
     * - Approval stage gating (Membuat -> Mengetahui -> Menyetujui):
     *   * No approval yet: creator / Membuat signer with delete permission may delete.
     *   * Membuat approved, Mengetahui pending: only Mengetahui signer with delete permission may delete.
     *   * Mengetahui approved (or skipped directly to Menyetujui): only Menyetujui signer with delete permission may delete.
     */
    public function canBeDeletedBy(User $user): bool
    {
        if ($this->isFinalCompleted()) {
            return false;
        }

        if (!$user->canDeleteRestrictedDocuments()) {
            return false;
        }

        $revision = $this->relationLoaded('currentRevision')
            ? $this->currentRevision
            : $this->currentRevision()->with('signers')->first();

        $signers = $revision
            ? ($revision->relationLoaded('signers') ? $revision->signers : $revision->signers()->get())
            : collect();

        $membuatSigners = $signers->where('signer_group', HppSigner::GROUP_MEMBUAT);
        $mengetahuiSigners = $signers->where('signer_group', HppSigner::GROUP_MENGETAHUI);
        $menyetujuiSigners = $signers->where('signer_group', HppSigner::GROUP_MENYETUJUI);

        $membuatApproved = $membuatSigners->where('status', HppSigner::STATUS_APPROVED)->isNotEmpty();
        $mengetahuiApproved = $mengetahuiSigners->where('status', HppSigner::STATUS_APPROVED)->isNotEmpty();
        $menyetujuiApproved = $menyetujuiSigners->where('status', HppSigner::STATUS_APPROVED)->isNotEmpty();

        // Stage 2: Reached/passed Mengetahui -> only Menyetujui (with delete permission) may delete
        if ($mengetahuiApproved || $menyetujuiApproved || ($membuatApproved && $mengetahuiSigners->isEmpty())) {
            if ($user->isSuperAdmin()) {
                return true;
            }

            return $menyetujuiSigners->contains(fn (HppSigner $s): bool => $s->matchesUser($user));
        }

        // Stage 1: Membuat approved, Mengetahui not yet approved -> only Mengetahui (with delete permission) may delete
        if ($membuatApproved) {
            if ($user->isSuperAdmin()) {
                return true;
            }

            return $mengetahuiSigners->contains(fn (HppSigner $s): bool => $s->matchesUser($user));
        }

        // Stage 0: No approvals yet -> Pembuat / Membuat signer (or Admin/SuperAdmin with delete permission) may delete
        if ($user->isSuperAdmin() || $user->isAdmin()) {
            return true;
        }

        if (
            (int) $this->created_by === (int) $user->id
            || ($this->created_by_user_id !== null && (int) $this->created_by_user_id === (int) $user->id)
            || ($this->represented_employee_id !== null && (int) $this->represented_employee_id === (int) $user->id)
        ) {
            return true;
        }

        return $membuatSigners->contains(fn (HppSigner $s): bool => $s->matchesUser($user));
    }
}
