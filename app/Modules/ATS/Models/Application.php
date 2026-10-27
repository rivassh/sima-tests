<?php

namespace App\Modules\ATS\Models;

use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    protected $table = 'ats_applications';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    public const STATUS_APPLIED = 'applied';
    public const STATUS_REVIEWED = 'reviewed';
    public const STATUS_SHORTLISTED = 'shortlisted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_HIRED = 'hired';

    protected $fillable = [
        'id',
        'job_post_id',
        'candidate_id',
        'source',
        'status',
        'parsed_profile',
        'screening_result',
        'screening_score',
        'applied_at',
        'screened_at',
    ];

    protected $casts = [
        'parsed_profile' => 'array',
        'screening_result' => 'array',
        'applied_at' => 'datetime',
        'screened_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function jobPost()
    {
        return $this->belongsTo(JobPost::class, 'job_post_id');
    }

    public function candidate()
    {
        return $this->belongsTo(\App\Models\Candidate::class, 'candidate_id');
    }
}
