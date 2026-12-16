<?php

namespace App\Http\Middleware\RBAC;

use App\Models\RBAC\Permission;
use App\Models\RBAC\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Middleware to enforce role-based access control.
 *
 * Checks if the authenticated user has the required role(s) or permission(s).
 * Supports wildcard permissions (e.g., 'candidates.*' matches 'candidates.view', 'candidates.edit').
 */
class RBACMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): mixed  $next
     * @param  string|null  $role  Required role name (single or comma-separated)
     * @param  string|null  $permission  Required permission name (single or comma-separated)
     * @param  string|null  $guard  Guard name (default: web)
     */
    public function handle(Request $request, Closure $next, ?string $role = null, ?string $permission = null, ?string $guard = null): mixed
    {
        $user = $request->user();

        if ($user === null) {
            throw new HttpException(401, 'Authentication required.');
        }

        // Check role if specified
        if ($role !== null) {
            $roles = array_map('trim', explode(',', $role));
            if (! $user->hasRole($roles)) {
                throw new HttpException(403, 'Insufficient role permissions.');
            }
        }

        // Check permission if specified
        if ($permission !== null) {
            $permissions = array_map('trim', explode(',', $permission));
            if (! $this->checkPermissions($user, $permissions)) {
                throw new HttpException(403, 'Insufficient permission access.');
            }
        }

        return $next($request);
    }

    /**
     * Check if user has any of the specified permissions (with wildcard support).
     *
     * @param  User  $user
     * @param  array<string>  $permissions
     */
    private function checkPermissions($user, array $permissions): bool
    {
        $userPermissions = $user->permissions->pluck('name')->toArray();

        foreach ($permissions as $required) {
            // Check direct permission match
            if (in_array($required, $userPermissions, true)) {
                return true;
            }

            // Check wildcard permission match
            foreach ($userPermissions as $userPermission) {
                if (Permission::checkWildcard($userPermission, $required)) {
                    return true;
                }
            }

            // Check role-based permission match
            foreach ($user->roles as $role) {
                $rolePermissions = $role->permissions->pluck('name')->toArray();
                foreach ($rolePermissions as $rolePermission) {
                    if (in_array($required, $rolePermission, true)) {
                        return true;
                    }
                    if (Permission::checkWildcard($rolePermission, $required)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
