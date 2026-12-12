<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkCalendarHistory extends Model
{
    use HasFactory;

    public const ACTION_MONTH_ACTIVATED = 'month_activated';
    public const ACTION_MONTH_DEACTIVATED = 'month_deactivated';
    public const ACTION_QUOTA_UPDATED = 'quota_updated';
    public const ACTION_DATE_SET = 'date_set';
    public const ACTION_DATE_UPDATED = 'date_updated';
    public const ACTION_DATE_DELETED = 'date_deleted';
    public const ACTION_BULK_DATES_SET = 'bulk_dates_set';
    public const ACTION_BULK_DATES_DELETED = 'bulk_dates_deleted';

    protected $fillable = [
        'year',
        'month',
        'target_date',
        'affected_dates',
        'action_type',
        'previous_category',
        'new_category',
        'previous_title',
        'new_title',
        'description',
        'changed_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'target_date' => 'date',
            'affected_dates' => 'array',
        ];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function getActionLabel(): string
    {
        return match ($this->action_type) {
            self::ACTION_MONTH_ACTIVATED => 'Aktivasi Bulan',
            self::ACTION_MONTH_DEACTIVATED => 'Nonaktifkan Bulan',
            self::ACTION_QUOTA_UPDATED => 'Ubah Jatah Default',
            self::ACTION_DATE_SET => 'Tambah Pengaturan Tanggal',
            self::ACTION_DATE_UPDATED => 'Ubah Pengaturan Tanggal',
            self::ACTION_DATE_DELETED => 'Hapus Pengaturan Tanggal',
            self::ACTION_BULK_DATES_SET => 'Pengaturan Massal Tanggal',
            self::ACTION_BULK_DATES_DELETED => 'Hapus Massal Tanggal',
            default => ucfirst(str_replace('_', ' ', $this->action_type)),
        };
    }
}
