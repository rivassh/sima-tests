<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Job post model backed by the `job_posts` table.
 *
 * Serves as the ســـیــمـا counterpart of cchat's `JobPostCurrent` model: it holds
 * the latest observed state of a job post for a given source.
 */
class JobPost extends Model
{
    use HasFactory;

    protected $table = 'job_posts';

    protected $fillable = [
        'external_id',
        'source',
        'title',
        'company',
        'location',
        'description',
        'skills',
        'experience_years',
        'employment_type',
        'status',
        'published_at',
        'acl_roles',
        'content_hash',
        'payload',
    ];

    protected $casts = [
        'skills' => 'array',
        'acl_roles' => 'array',
        'payload' => 'array',
        'published_at' => 'datetime',
        'experience_years' => 'integer',
    ];

    public function candidates()
    {
        return $this->hasMany(Candidate::class, 'source', 'source');
    }
}
