<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JobOffer extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'candidate_id',
        'job_post_id',
        'offer_number',
        'position_title',
        'salary_amount',
        'currency',
        'employment_type',
        'start_date',
        'benefits',
        'terms',
        'status',
        'sent_at',
        'responded_at',
        'rejection_reason',
        'created_by',
    ];

    protected $casts = [
        'salary_amount' => 'decimal:2',
        'start_date' => 'date',
        'sent_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
            if (empty($model->offer_number)) {
                $model->offer_number = 'OFF-' . strtoupper(Str::random(8));
            }
        });
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeSent($query)
    {
        return $query->where('status', 'sent');
    }

    public function scopeAccepted($query)
    {
        return $query->where('status', 'accepted');
    }

    public function canAccept(): bool
    {
        return $this->status === 'sent';
    }

    public function canReject(): bool
    {
        return $this->status === 'sent';
    }
}
