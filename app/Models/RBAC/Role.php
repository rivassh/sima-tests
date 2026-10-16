<?php

namespace App\Models\RBAC;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use HasRoles;

    protected $fillable = [
        'name',
        'display_name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public $timestamps = true;

    protected $dates = ['deleted_at'];

    // Relationships
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'id', 'role_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    // Check if role has all specified permissions
    public function hasAllPermissions(array $permissions): bool
    {
        $rolePermissions = $this->permissions->pluck('name')->toArray();
        return empty(array_diff($permissions, $rolePermissions));
    }

    // Check if role has any of the specified permissions
    public function hasAnyPermission(array $permissions): bool
    {
        $rolePermissions = $this->permissions->pluck('name')->toArray();
        return !empty(array_intersect($permissions, $rolePermissions));
    }
}