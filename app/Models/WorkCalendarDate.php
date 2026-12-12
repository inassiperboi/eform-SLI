<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkCalendarDate extends Model
{
    use HasFactory;

    public const CATEGORY_NORMAL_WORKDAY = 'normal_workday';
    public const CATEGORY_COMPANY_HOLIDAY = 'company_holiday';
    public const CATEGORY_JOINT_LEAVE_DEDUCT = 'joint_leave_deduct';
    public const CATEGORY_JOINT_LEAVE_NO_DEDUCT = 'joint_leave_no_deduct';

    protected $fillable = [
        'year',
        'month',
        'calendar_date',
        'category',
        'title',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'calendar_date' => 'date',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return array<string, string>
     */
    public static function getCategories(): array
    {
        return [
            self::CATEGORY_NORMAL_WORKDAY => 'Hari Kerja Normal',
            self::CATEGORY_COMPANY_HOLIDAY => 'Hari Libur Perusahaan',
            self::CATEGORY_JOINT_LEAVE_DEDUCT => 'Cuti Bersama – Memotong Cuti',
            self::CATEGORY_JOINT_LEAVE_NO_DEDUCT => 'Cuti Bersama – Tidak Memotong Cuti',
        ];
    }

    public function getCategoryLabel(): string
    {
        return self::getCategoryLabelFor($this->category);
    }

    public static function getCategoryLabelFor(string $category): string
    {
        return self::getCategories()[$category] ?? ucfirst(str_replace('_', ' ', $category));
    }
}
