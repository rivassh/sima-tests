<?php

namespace App\Models\RBAC;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A temporary permission granted to a user.
 *
 * Distinct from {@see Permission}, which models the catalogue of
 * assignable permission names (table `permissions`).
 */
class RbacPermission extends Model
{
    protected $table = 'rbac_permissions';

    protected $fillable = [
        'role',
        'permission',
        'user_id',
        'resource_type',
        'resource_id',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
