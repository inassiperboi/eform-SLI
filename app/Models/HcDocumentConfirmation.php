<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HcDocumentConfirmation extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_NEEDS_REVISION = 'needs_revision';

    protected $fillable = [
        'form_submission_id',
        'user_id',
        'recipient_id',
        'status',
        'sender_notes',
        'attachments_count',
        'sent_at',
        'checked_by',
        'checked_at',
        'hc_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'checked_at' => 'datetime',
            'attachments_count' => 'integer',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(FormSubmission::class, 'form_submission_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }

    public function needsRevision(): bool
    {
        return $this->status === self::STATUS_NEEDS_REVISION;
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_VERIFIED => 'Diterima & Selesai Diperiksa',
            self::STATUS_NEEDS_REVISION => 'Perlu Revisi / Konfirmasi Ulang',
            default => 'Menunggu Pengecekan HC',
        };
    }

    public function getStatusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_VERIFIED => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            self::STATUS_NEEDS_REVISION => 'bg-rose-100 text-rose-800 border-rose-300',
            default => 'bg-amber-100 text-amber-800 border-amber-300',
        };
    }
}
