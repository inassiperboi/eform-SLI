<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormDelegation extends Model
{
    use HasFactory;

    protected $fillable = [
        'delegator_user_id',
        'represented_employee_id',
        'form_menu_id',
        'is_active',
        'granted_by',
    ];

    protected function casts(): array
    {
        return [
            'delegator_user_id' => 'integer',
            'represented_employee_id' => 'integer',
            'form_menu_id' => 'integer',
            'is_active' => 'boolean',
            'granted_by' => 'integer',
        ];
    }

    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_user_id');
    }

    public function representedEmployee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'represented_employee_id');
    }

    public function formMenu(): BelongsTo
    {
        return $this->belongsTo(FormMenu::class, 'form_menu_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
