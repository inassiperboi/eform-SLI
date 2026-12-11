<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveAdjustmentHistory extends Model
{
    use HasFactory;

    public const ACTION_ADDITION = 'addition';
    public const ACTION_DEDUCTION = 'deduction';
    public const ACTION_ADD = 'add';
    public const ACTION_DEDUCT = 'deduct';
    public const ACTION_SET = 'set';
    public const ACTION_RESET = 'reset';
    public const ACTION_MASS_HOLIDAY = 'mass_holiday';
    public const ACTION_QUOTA_RESET = 'quota_reset';

    public const SCOPE_GLOBAL = 'global';
    public const SCOPE_INDIVIDUAL = 'individual';
    public const SCOPE_DEPARTMENT = 'department';
    public const SCOPE_MASS_HOLIDAY = 'mass_holiday';

    protected $fillable = [
        'user_id',
        'adjusted_by',
        'year',
        'action_type',
        'scope',
        'days',
        'balance_before',
        'balance_after',
        'quota_before',
        'quota_after',
        'reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'days' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'quota_before' => 'integer',
            'quota_after' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function adjustedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    public function adjustedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adjusted_by');
    }

    /**
     * @return array<string, string>
     */
    public static function getActionTypes(): array
    {
        return [
            self::ACTION_ADD => 'Penambahan (+)',
            self::ACTION_DEDUCT => 'Pengurangan (-)',
            self::ACTION_MASS_HOLIDAY => 'Libur Perusahaan / Massal (-)',
            self::ACTION_SET => 'Penetapan Kuota (=)',
            self::ACTION_RESET => 'Reset Standar (12 Hari)',
        ];
    }

    /**
     * Label representasi jenis aksi untuk UI dan audit trail.
     */
    public function getActionLabel(): string
    {
        return match ($this->action_type) {
            self::ACTION_ADD, self::ACTION_ADDITION => 'Penambahan (+)',
            self::ACTION_DEDUCT, self::ACTION_DEDUCTION => 'Pengurangan (-)',
            self::ACTION_MASS_HOLIDAY => 'Libur Perusahaan / Massal (-)',
            self::ACTION_SET, self::ACTION_QUOTA_RESET => 'Penetapan Kuota (=)',
            self::ACTION_RESET => 'Reset Standar (12 Hari)',
            default => ucfirst(str_replace('_', ' ', $this->action_type)),
        };
    }
}
