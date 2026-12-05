<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class FormSubmission extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'form_submissions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'form_assignment_id',
        'user_id',
        'form_data',
        'checklist_responses',
        'status',
        'reviewer_notes',
        'reviewed_by',
        'submitted_at',
        'reviewed_at',
        'pm4_request_id',
        'pm4_task_id',
        'pm4_process_id',
        'pm4_sync_status',
        'pm4_synced_at',
        'pm4_last_error',
        'submitted_snapshot',
        'manifest',
    ];

    protected $casts = [
        'form_data' => 'array',
        'checklist_responses' => 'array',
        'reviewer_notes' => 'array',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'pm4_synced_at' => 'datetime',
        'submitted_snapshot' => 'array',
        'manifest' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_REVIEWED = 'reviewed';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const PM4_SYNC_NONE = 'none';
    public const PM4_SYNC_PENDING = 'pending';
    public const PM4_SYNC_SYNCED = 'synced';
    public const PM4_SYNC_FAILED = 'failed';

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(FormAssignment::class, 'form_assignment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(FormAssignmentFile::class, 'submission_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }
}
