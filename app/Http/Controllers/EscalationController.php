<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\RBAC\User;
use App\Models\RBAC\Permission;

class EscalationController extends Controller
{
    /**
     * Grant temporary elevated permissions to a user.
     *
     * @param Request $request HTTP request with user_id, permission_id, and duration
     * @return JsonResponse
     */
    public function grant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:rbac_users,id',
            'permission_id' => 'required|exists:rbac_permissions,id',
            'duration_minutes' => 'required|integer|min:1',
        ]);

        $permission = Permission::find($validated['permission_id']);
        $user = User::find($validated['user_id']);

        $user->givePermissionTo($permission->name);

        return response()->json([
            'success' => true,
            'message' => 'Permission granted temporarily.',
            'data' => [
                'user_id' => $user->id,
                'permission' => $permission->name,
                'duration_minutes' => $validated['duration_minutes'],
            ],
        ], 200);
    }

    /**
     * Revoke temporary elevated permissions from a user.
     *
     * @param Request $request HTTP request with user_id, permission_id
     * @return JsonResponse
     */
    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:rbac_users,id',
            'permission_id' => 'required|exists:rbac_permissions,id',
        ]);

        $permission = Permission::find($validated['permission_id']);
        $user = User::find($validated['user_id']);

        $user->revokePermissionTo($permission->name);

        return response()->json([
            'success' => true,
            'message' => 'Permission revoked.',
            'data' => [
                'user_id' => $user->id,
                'permission' => $permission->name,
            ],
        ], 200);
    }
}