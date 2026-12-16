<?php

namespace App\Models\Concerns;

use App\Models\RBAC\Permission;

/**
 * Wildcard-aware permission check used by the Gate definitions in
 * App\Providers\AuthServiceProvider.
 *
 * Spatie's own HasPermissions::hasAnyPermission() flattens its arguments but
 * resolves each entry as an exact permission name, so a pattern such as
 * 'admin.*' would never match the 'admin.access' permission that the admin
 * role actually holds. This trait keeps the project's original semantics:
 * an entry is satisfied either by an exact name or by a held permission
 * matching the entry as a wildcard pattern.
 *
 * Conflicts with Spatie's HasPermissions::hasAnyPermission(), so every model
 * using it must resolve the clash explicitly:
 *
 *     use HasRoles, HasWildcardPermissions {
 *         HasWildcardPermissions::hasAnyPermission insteadof HasRoles;
 *     }
 */
trait HasWildcardPermissions
{
    /**
     * Check whether the model holds any of the given permissions, treating
     * each entry as an exact name or a wildcard pattern.
     *
     * @param  array<int, string>  $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        $held = $this->getAllPermissions()->pluck('name')->all();

        foreach ($permissions as $required) {
            if (in_array($required, $held, true)) {
                return true;
            }

            foreach ($held as $name) {
                if (Permission::checkWildcard($name, $required)) {
                    return true;
                }
            }
        }

        return false;
    }
}
