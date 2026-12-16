<?php

namespace App\Models;

use App\Services\Talent\Pipeline\CandidatePipeline;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use InvalidArgumentException;
use Illuminate\Support\Str;

class Candidate extends Model
{
    use HasFactory, Notifiable;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'external_id',
        'source',
        'job_post_id',
        'full_name',
        'first_name',
        'last_name',
        'email',
        'phone',
        'location',
        'city',
        'status',
        'board_status',
        'experience_years',
        'expected_salary',
        'currency',
        'skills',
        'employment_type',
        'education_level',
        'source_url',
        'hash',
        'document_id',
        'resume_file',
        'raw_profile',
        'score',
    ];

    protected $casts = [
        'skills' => 'array',
        'raw_profile' => 'array',
        'experience_years' => 'integer',
        'job_post_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public const STATUS_APPLIED = 'applied';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_SHORTLISTED = 'shortlisted';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_HIRED = 'hired';

    public const STATUS_ARCHIVED = 'archived';

    public function assessments()
    {
        return $this->hasMany(CandidateAssessment::class);
    }

    /**
     * Pipeline stage change history, newest first (task-wbs-024).
     */
    public function stageHistories(): HasMany
    {
        return $this->hasMany(CandidateStageHistory::class, 'candidate_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * The job post this candidate applied to (nullable; seeded/legacy rows may
     * have no link).
     */
    public function jobPost()
    {
        return $this->belongsTo(JobPost::class, 'job_post_id');
    }

    public function interviews()
    {
        return $this->hasMany(Interview::class, 'candidate_id');
    }

    public function jobOffers()
    {
        return $this->hasMany(JobOffer::class, 'candidate_id');
    }

    public function hasSkill(string $skill): bool
    {
        return in_array(strtolower($skill), array_map('strtolower', $this->skills ?? []), true);
    }

    public function addSkill(string $skill): void
    {
        $skills = $this->skills ?? [];
        if (! in_array($skill, $skills, true)) {
            $skills[] = $skill;
            $this->skills = $skills;
        }
    }

    public function hasStatus(string ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    /**
     * Backwards-compatible status setter (legacy callers).
     *
     * Invalid stage values are silently ignored (previous behaviour);
     * valid changes are delegated to {@see self::transitionTo()} so they
     * are recorded in the stage history. Illegal transitions out of
     * terminal stages are also ignored here — use transitionTo() when
     * the caller needs strict validation.
     */
    public function updateStatus(string $status): void
    {
        if (! CandidatePipeline::isValid($status)) {
            return;
        }

        $current = is_string($this->status) && $this->status !== '' ? $this->status : self::STATUS_APPLIED;

        if ($current === $status || ! CandidatePipeline::canTransition($current, $status)) {
            return;
        }

        $this->transitionTo($status);
    }

    /**
     * Strictly transition the candidate to another pipeline stage and
     * record the change in {@see self::stageHistories()}.
     *
     * @param  string|null  $changedBy  Acting user uuid, null for system moves.
     * @return bool True when the stage actually changed; false for a no-op (same stage).
     *
     * @throws InvalidArgumentException For unknown stages or transitions out of terminal stages.
     */
    public function transitionTo(string $stage, ?string $changedBy = null, ?string $reason = null): bool
    {
        if (! CandidatePipeline::isValid($stage)) {
            throw new InvalidArgumentException("Unknown candidate pipeline stage: {$stage}");
        }

        $current = is_string($this->status) && $this->status !== '' ? $this->status : null;

        if ($current === $stage) {
            return false;
        }

        if ($current !== null && ! CandidatePipeline::canTransition($current, $stage)) {
            throw new InvalidArgumentException(
                "Cannot transition candidate from terminal stage {$current} to {$stage}"
            );
        }

        $this->status = $stage;
        $this->save();
        $this->recordStageHistory($current, $stage, $changedBy, $reason);

        return true;
    }

    /**
     * Append one stage-history row for this candidate.
     */
    public function recordStageHistory(?string $fromStage, string $toStage, ?string $changedBy = null, ?string $reason = null): CandidateStageHistory
    {
        return $this->stageHistories()->create([
            'id' => (string) Str::uuid(),
            'from_stage' => $fromStage,
            'to_stage' => $toStage,
            'changed_by' => $changedBy,
            'reason' => $reason,
        ]);
    }

    /**
     * Resolve an effective board status for kanban grouping/display.
     *
     * When the authoritative JobVision `board_status` is present, it wins.
     * Otherwise derive a sensible column key from the internal `status` so the
     * board remains usable before migration/backfill parity.
     */
    public function resolvedBoardStatus(): string
    {
        $board = $this->board_status;
        if (is_string($board) && trim($board) !== '') {
            return trim($board);
        }

        $status = is_string($this->status) && $this->status !== '' ? $this->status : self::STATUS_APPLIED;

        return in_array($status, [
            self::STATUS_APPLIED,
            self::STATUS_REVIEWED,
            self::STATUS_SHORTLISTED,
            self::STATUS_REJECTED,
            self::STATUS_HIRED,
        ], true) ? $status : self::STATUS_APPLIED;
    }

    public static function boardLabelForStatus(string $status): string
    {
        $labels = [
            self::STATUS_APPLIED => 'درخواست داده',
            self::STATUS_REVIEWED => 'بررسی شده',
            self::STATUS_SHORTLISTED => 'شورت‌لیست',
            self::STATUS_REJECTED => 'رد شده',
            self::STATUS_HIRED => 'پذیرفته شده',
        ];

        return $labels[$status] ?? $status;
    }

    /**
     * Candidate card fields for kanban board display (task-wbs-026).
     *
     * Returns: name, up to 3 skills, experience_years, score, education summary.
     */
    public function cardFields(): array
    {
        $skills = is_array($this->skills) ? $this->skills : [];
        $topSkills = array_slice($skills, 0, 3);

        return [
            'id' => $this->id,
            'name' => $this->full_name,
            'skills' => $topSkills,
            'experience_years' => (int) $this->experience_years,
            'score' => $this->score ?? null,
            'education_level' => $this->education_level,
            'location' => $this->location,
            'status' => $this->status,
            'board_status' => $this->resolvedBoardStatus(),
            'board_status_label' => self::boardLabelForStatus($this->resolvedBoardStatus()),
        ];
    }
}
