<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewEvaluation extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'interview_id',
        'interviewer_id',
        'overall_rating',
        'technical_rating',
        'communication_rating',
        'culture_fit_rating',
        'strengths',
        'concerns',
        'recommendation',
        'hire_decision',
    ];

    protected $casts = [
        'overall_rating' => 'integer',
        'technical_rating' => 'integer',
        'communication_rating' => 'integer',
        'culture_fit_rating' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
