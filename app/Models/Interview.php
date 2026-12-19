<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Interview extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'candidate_id',
        'job_post_id',
        'title',
        'description',
        'type',
        'status',
        'scheduled_at',
        'ends_at',
        'timezone',
        'location',
        'video_link',
        'agenda',
        'interviewer_id',
        'interviewer_notes',
        'duration_minutes',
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
        'ends_at' => 'datetime',
        'duration_minutes' => 'integer',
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

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function reminders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InterviewReminder::class, 'interview_id');
    }

    public function evaluations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InterviewEvaluation::class, 'interview_id');
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(InterviewParticipant::class, 'interview_id');
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeUpcoming($query)
    {
        return $query->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now());
    }

    public function isScheduled(): bool
    {
        return $this->status === self::STATUS_SCHEDULED;
    }

    public function isUpcoming(): bool
    {
        return $this->isScheduled() && $this->scheduled_at?->isFuture();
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

    public function hasConflict(string $interviewerId, string $scheduledAt, int $durationMinutes, ?string $excludeId = null): bool
    {
        $query = Interview::where('interviewer_id', $interviewerId)
            ->where('status', '!=', 'cancelled');

        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        $newStart = \Carbon\Carbon::parse($scheduledAt);
        $newEnd = $newStart->copy()->addMinutes($durationMinutes);

        return $query->get()->contains(function (Interview $existing) use ($newStart, $newEnd): bool {
            $existingStart = $existing->scheduled_at;
            $existingEnd = $existing->ends_at ?? $existingStart->copy()->addMinutes($existing->duration_minutes);

            return $newStart->lt($existingEnd) && $newEnd->gt($existingStart);
        });
    }
}