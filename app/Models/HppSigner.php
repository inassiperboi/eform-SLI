<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppSigner extends Model
{
    use HasFactory;

    public const GROUP_MEMBUAT = 'membuat';
    public const GROUP_MENGETAHUI = 'mengetahui';
    public const GROUP_MENYETUJUI = 'menyetujui';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVISION_REQUESTED = 'revision_requested';

    protected $fillable = [
        'hpp_revision_id',
        'signer_group',
        'order_index',
        'user_id',
        'name',
        'position',
        'email',
        'status',
        'signed_at',
        'signature_data',
        'signature_ip',
        'decision_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
            'signed_at' => 'datetime',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether the authenticated user matches this designated signer.
     */
    public function matchesUser(User $user): bool
    {
        if ($this->user_id !== null && (int) $this->user_id === (int) $user->id) {
            return true;
        }

        return $this->email !== null && strcasecmp($this->email, (string) $user->email) === 0;
    }

    /**
     * Return human-readable group label.
     */
    public function groupLabel(): string
    {
        return match ($this->signer_group) {
            self::GROUP_MEMBUAT => 'Membuat',
            self::GROUP_MENGETAHUI => 'Mengetahui',
            self::GROUP_MENYETUJUI => 'Menyetujui',
            default => ucfirst($this->signer_group),
        };
    }
}
