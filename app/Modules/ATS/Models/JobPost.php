<?php

namespace App\Modules\ATS\Models;

use Illuminate\Database\Eloquent\Model;

class JobPost extends Model
{
    protected $table = 'ats_job_posts';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'external_id',
        'source',
        'title',
        'department',
        'location',
        'employment_type',
        'description',
        'requirements_matrix',
        'raw_requirements',
        'status',
        'openings',
        'posted_at',
        'closed_at',
    ];

    protected $casts = [
        'requirements_matrix' => 'array',
        'raw_requirements' => 'array',
        'posted_at' => 'datetime',
        'closed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_CLOSED = 'closed';

    public function applications()
    {
        return $this->hasMany(Application::class, 'job_post_id');
    }

    public function shortlists()
    {
        return $this->hasMany(Shortlist::class, 'job_post_id');
    }
}
