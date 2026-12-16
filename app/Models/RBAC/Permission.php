<?php

namespace App\Models\RBAC;

use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * @property int|string $id
 * @property string $name
 * @property string $guard_name
 */
class Permission extends SpatiePermission
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'guard_name',
        'display_name',
        'description',
    ];

    protected $casts = [
        'guard_name' => 'string',
    ];

    /**
     * Helper method to check if permission matches a pattern
     */
    public static function checkWildcard(string $permission, string $wildcard): bool
    {
        // preg_quote() escapes '*' to '\*', so the wildcard has to be expanded
        // from the escaped form — replacing a bare '*' would leave the
        // backslash behind and never match.
        $pattern = str_replace('\*', '.*', preg_quote($wildcard, '/'));

        return (bool) preg_match('/^'.$pattern.'$/', $permission);
    }
}
