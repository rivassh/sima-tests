<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * ScreeningResult model.
 *
 * Tracks asynchronous screening job results (candidate_id, assessment_id,
 * raw payloads). Stored so the frontend can poll for results after the
 * queue job completes.
 *
 * @package App\Models
 */
class ScreeningResult extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'job_id',
        'source',
        'external_id',
        'full_name',
        'candidate_id',
        'assessment_id',
        'result_data',
        'status',
        'error_message',
    ];

    protected $casts = [
        'result_data' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public static function generateId(): string
    {
        return Str::uuid()->toString();
    }
}
