<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;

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
     * The job post this candidate applied to (nullable; seeded/legacy rows may
     * have no link).
     */
    public function jobPost()
    {
        return $this->belongsTo(JobPost::class, 'job_post_id');
    }

    public function hasSkill(string $skill): bool
    {
        return in_array(strtolower($skill), array_map('strtolower', $this->skills ?? []), true);
    }

    public function addSkill(string $skill): void
    {
        $skills = $this->skills ?? [];
        if (!in_array($skill, $skills, true)) {
            $skills[] = $skill;
            $this->skills = $skills;
        }
    }

    public function hasStatus(string ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    public function updateStatus(string $status): void
    {
        if (in_array($status, [
            self::STATUS_APPLIED,
            self::STATUS_REVIEWED,
            self::STATUS_SHORTLISTED,
            self::STATUS_REJECTED,
            self::STATUS_HIRED,
            self::STATUS_ARCHIVED,
        ], true)) {
            $this->status = $status;
        }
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
}