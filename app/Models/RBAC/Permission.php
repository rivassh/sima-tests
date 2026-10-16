<?php

namespace App\Models\RBAC;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $fillable = [
        'name',
        'display_name',
        'guard_name',
        'description',
    ];

    protected $casts = [
        'guard_name' => 'string',
    ];

    public $timestamps = true;

    protected $dates = ['deleted_at'];

    // Relationships
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    // Helper method to check if permission matches a pattern
    public static function checkWildcard(string $permission, string $wildcard): bool
    {
        $pattern = str_replace('*', '.*', preg_quote($wildcard, '/'));
        return (bool) preg_match('/^' . $pattern . '$/', $permission);
    }
}