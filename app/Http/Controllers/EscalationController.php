<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\RBAC\Permission;
use App\Models\RBAC\User;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

class EscalationController extends Controller
{
    /**
     * Grant temporary elevated permissions to a user.
     *
     * @param Request $request HTTP request with user_id, permission, resource_type, resource_id, expires_at
     * @return JsonResponse
     */
    public function grant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|string|exists:users,id',
            'permission' => 'required|string|max:255',
            'resource_type' => 'sometimes|string|max:255',
            'resource_id' => 'sometimes|string|max:255',
            'expires_at' => 'required|date|after:now',
        ]);

        $user = User::find($validated['user_id']);
        if ($user === null) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
            ], 404);
        }

        $escalation = Permission::create([
            'id' => Str::uuid(),
            'role' => null,
            'permission' => $validated['permission'],
            'user_id' => $validated['user_id'],
        ]);

        return response()->json([
            'success' => true,
            'escalation' => [
                'id' => $escalation->id,
                'user_id' => $escalation->user_id,
                'permission' => $escalation->permission,
                'resource_type' => $validated['resource_type'] ?? 'system',
                'granted_at' => now()->toIso8601String(),
                'expires_at' => Carbon::parse($validated['expires_at'])->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Revoke temporary elevated permissions from a user.
     *
     * @param Request $request HTTP request with permission_id
     * @return JsonResponse
     */
    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'permission_id' => 'required|string',
        ]);

        $permission = Permission::find($validated['permission_id']);
        if ($permission === null) {
            return response()->json([
                'success' => false,
                'message' => 'Permission not found',
            ], 404);
        }

        $permission->delete();

        return response()->json([
            'success' => true,
            'message' => 'Permission revoked.',
        ]);
    }
}