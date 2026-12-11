<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Announcement extends Model
{
    use HasFactory;

    public const SCOPE_ALL = 'all';
    public const SCOPE_DEPARTMENTS = 'departments';

    protected $fillable = [
        'title',
        'content',
        'attachment_path',
        'attachment_name',
        'attachment_mime',
        'target_scope',
        'is_popup',
        'is_active',
        'start_date',
        'end_date',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_popup' => 'boolean',
            'is_active' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'announcement_department');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isImageAttachment(): bool
    {
        if (!$this->attachment_path) {
            return false;
        }

        if ($this->attachment_mime && str_starts_with(strtolower($this->attachment_mime), 'image/')) {
            return true;
        }

        $ext = strtolower(pathinfo((string) ($this->attachment_name ?: $this->attachment_path), PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        $today = now()->timezone('Asia/Jakarta')->toDateString();

        return $query->where('is_active', true)
            ->where(function (Builder $q) use ($today): void {
                $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today);
            })
            ->where(function (Builder $q) use ($today): void {
                $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
            })
            ->where(function (Builder $q) use ($user): void {
                $q->where('target_scope', self::SCOPE_ALL);
                if ($user->department_id) {
                    $q->orWhere(function (Builder $dq) use ($user): void {
                        $dq->where('target_scope', self::SCOPE_DEPARTMENTS)
                            ->whereHas('departments', function (Builder $rel) use ($user): void {
                                $rel->where('departments.id', $user->department_id);
                            });
                    });
                }
            });
    }

    /**
     * Fetch announcements visible to the user that have not been dismissed in the current session.
     *
     * @param array<int, int|string> $dismissedIds
     * @return Collection<int, Announcement>
     */
    public static function activeForUserSession(User $user, array $dismissedIds = []): Collection
    {
        $query = self::query()
            ->with(['departments', 'creator'])
            ->visibleToUser($user)
            ->latest('id');

        $cleanIds = array_values(array_filter(array_map('intval', $dismissedIds)));
        if (!empty($cleanIds)) {
            $query->whereNotIn('id', $cleanIds);
        }

        return $query->get();
    }
}
