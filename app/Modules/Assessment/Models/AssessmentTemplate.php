<?php

namespace App\Modules\Assessment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentTemplate extends Model
{
    public $incrementing = false;

    protected $table = 'assessment_templates';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'type',
        'description',
        'is_active',
        'questions',
        'scoring_criteria',
    ];

    protected $casts = [
        'questions' => 'array',
        'scoring_criteria' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    const TYPE_TECHNICAL = 'technical';
    const TYPE_BEHAVIORAL = 'behavioral';
    const TYPE_COGNITIVE = 'cognitive';

    const TYPES = [self::TYPE_TECHNICAL, self::TYPE_BEHAVIORAL, self::TYPE_COGNITIVE];

    public function assessments(): HasMany
    {
        return $this->hasMany(\App\Models\CandidateAssessment::class, 'template_id');
    }

    public function scopeTechnical($query)
    {
        return $query->where('type', self::TYPE_TECHNICAL);
    }

    public function scopeBehavioral($query)
    {
        return $query->where('type', self::TYPE_BEHAVIORAL);
    }

    public function scopeCognitive($query)
    {
        return $query->where('type', self::TYPE_COGNITIVE);
    }
}