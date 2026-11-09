<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_submission_id',
        'form_approval_id',
        'user_id',
        'action',
        'step_order',
        'step_name',
        'previous_status',
        'new_status',
        'comments',
        'metadata',
        'ip_address',
        'action_at',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'metadata' => 'array',
            'action_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(FormSubmission::class, 'form_submission_id');
    }

    public function formApproval(): BelongsTo
    {
        return $this->belongsTo(FormApproval::class, 'form_approval_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
