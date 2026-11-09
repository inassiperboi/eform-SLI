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
        'phone',
        'signature_path',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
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
}
