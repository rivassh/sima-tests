<?php

namespace App\Modules\ATS\Models;

use Illuminate\Database\Eloquent\Model;

class Shortlist extends Model
{
    protected $table = 'ats_shortlists';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'job_post_id',
        'name',
        'rationale',
        'candidates',
        'limit',
        'status',
        'generated_at',
    ];

    protected $casts = [
        'candidates' => 'array',
        'generated_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function jobPost()
    {
        return $this->belongsTo(JobPost::class);
    }

    public function items()
    {
        return $this->hasMany(ShortlistItem::class)->orderBy('rank');
    }
}
