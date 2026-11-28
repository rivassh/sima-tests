<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormAssignment extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'form_assignments';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'title',
        'description',
        'type',
        'form_schema',
        'checklist_items',
        'processmaker_process_id',
        'created_by',
        'assigned_to_type',
        'assigned_to_ids',
        'status',
        'due_date',
        'settings',
        'email_sent_at',
    ];

    protected $casts = [
        'form_schema' => 'array',
        'checklist_items' => 'array',
        'assigned_to_ids' => 'array',
        'settings' => 'array',
        'due_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public const TYPE_STRUCTURED = 'structured';

    public const TYPE_CHECKLIST = 'checklist';

    public const TYPE_PROCESSMAKER = 'processmaker';

    public const ASSIGNEE_USER = 'user';

    public const ASSIGNEE_DEPARTMENT = 'department';

    public const ASSIGNEE_ROLE = 'role';

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class, 'form_assignment_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
