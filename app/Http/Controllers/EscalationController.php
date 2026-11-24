<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\RBAC\RbacPermission;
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
            'user_id' => 'required|integer|exists:users,id',
            'permission' => 'required|string|max:255',
            'resource_type' => 'sometimes|string|max:255',
            'resource_id' => 'nullable|string|max:255',
            'expires_at' => 'required|date|after:now',
        ]);

        $escalation = RbacPermission::create([
            'role' => null,
            'permission' => $validated['permission'],
            'user_id' => $validated['user_id'],
            'resource_type' => $validated['resource_type'] ?? 'system',
            'resource_id' => $validated['resource_id'] ?? null,
            'expires_at' => Carbon::parse($validated['expires_at']),
        ]);

        return response()->json([
            'success' => true,
            'escalation' => [
                'id' => $escalation->id,
                'user_id' => $escalation->user_id,
                'permission' => $escalation->permission,
                'resource_type' => $escalation->resource_type,
                'granted_at' => $escalation->created_at->toIso8601String(),
                'expires_at' => $escalation->expires_at->toIso8601String(),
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
            'permission_id' => 'required|integer|exists:rbac_permissions,id',
        ]);

        $permission = RbacPermission::find($validated['permission_id']);
        if ($permission === null) {
            return response()->json([
                'success' => false,
                'error' => 'Permission not found',
                'message' => 'Permission not found.',
            ], 404);
        }

        $permission->delete();

        return response()->json([
            'success' => true,
            'message' => 'Permission revoked.',
        ]);
    }
}
