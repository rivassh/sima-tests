<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class EmployeeDocument extends Model
{
    protected $table = 'employee_documents';

    protected $fillable = [
        'employee_id',
        'document_type',
        'title',
        'description',
        'file_path',
        'file_size',
        'mime_type',
        'is_public',
        'access_level',
        'expires_at',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'is_public' => 'boolean',
        'expires_at' => 'datetime',
    ];

    // Relationships
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    // Document type enum
    public const TYPES = [
        'resume' => 'Resume/CV',
        'cover_letter' => 'Cover Letter',
        'certificate' => 'Certificate',
        'license' => 'License',
        'contract' => 'Employment Contract',
        'tax_form' => 'Tax Form',
        'id_document' => 'ID Document',
        'performance_review' => 'Performance Review',
        'training_record' => 'Training Record',
        'policy_acknowledgement' => 'Policy Acknowledgement',
    ];

    // Access levels
    public const ACCESS_LEVELS = [
        'public' => 'Public',
        'private' => 'Private',
        'confidential' => 'Confidential',
        'restricted' => 'Restricted',
    ];
}