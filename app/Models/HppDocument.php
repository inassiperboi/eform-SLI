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

    protected $fillable = [
        'hpp_project_id',
        'sequence_number',
        'base_document_number',
        'current_revision_number',
        'current_revision_id',
        'status',
        'created_by',
        'updated_by',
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

    public function approvalHistories(): HasMany
    {
        return $this->hasMany(HppApprovalHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Format revision document number cleanly (e.g. 001/SLI/XII/2026 or Rev.1 001/SLI/XII/2026).
     */
    public function formatRevisionNumber(int $revisionNumber): string
    {
        if ($revisionNumber <= 0) {
            return $this->base_document_number;
        }

        return "Rev.{$revisionNumber} {$this->base_document_number}";
    }

    /**
     * Determine whether the given user is authorized to view this confidential HPP document.
     */
    public function isAccessibleBy(User $user): bool
    {
        if ($user->canAccessHpp()) {
            return true;
        }

        if ((int) $this->created_by === (int) $user->id) {
            return true;
        }

        return $this->revisions()
            ->whereHas('signers', function ($query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->exists();
    }
}
