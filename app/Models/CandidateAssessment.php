<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CandidateAssessment extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'candidate_id',
        'job_title',
        'technical_score',
        'cultural_score',
        'overall_score',
        'reasoning',
        'shortlisted',
        'shortlist_id',
        'shortlist_item_id',
        'assessment_template_id',
        'status',
        'timestamp',
    ];

    protected $casts = [
        'technical_score' => 'float',
        'cultural_score' => 'float',
        'overall_score' => 'float',
        'reasoning' => 'array',
        'shortlisted' => 'boolean',
        'shortlist_id' => 'string',
        'shortlist_item_id' => 'string',
        'assessment_template_id' => 'string',
        'status' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function candidate()
    {
        return $this->belongsTo(Candidate::class);
    }

    public function shouldShortlist(float $technicalScore, float $culturalScore): bool
    {
        return (($technicalScore + $culturalScore) / 2.0) >= 0.7;
    }
}