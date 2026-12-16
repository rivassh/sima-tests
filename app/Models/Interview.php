<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    use HasFactory;

    protected $fillable = [
        'candidate_id',
        'job_post_id',
        'title',
        'description',
        'status',
        'scheduled_at',
        'duration_minutes',
        'location',
        'meeting_url',
        'interviewer_name',
        'interviewer_email',
        'interviewers',
        'notes',
        'reminder_schedule',
        'last_reminder_sent_at',
        'reminder_attempts',
        'reminders_enabled',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'interviewers' => 'array',
        'reminder_schedule' => 'array',
        'last_reminder_sent_at' => 'datetime',
        'reminder_attempts' => 'integer',
        'reminders_enabled' => 'boolean',
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NO_SHOW = 'no_show';

    public const VALID_STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_NO_SHOW,
    ];

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isUpcoming(): bool
    {
        return $this->isScheduled() && $this->scheduled_at->isFuture();
    }

    public function getReminderSchedule(): array
    {
        return $this->reminder_schedule ?? [];
    }

    public function setReminderSchedule(array $schedule): void
    {
        $this->reminder_schedule = $schedule;
    }

    public function incrementReminderAttempts(): void
    {
        $this->increment('reminder_attempts');
        $this->last_reminder_sent_at = now();
    }
}
