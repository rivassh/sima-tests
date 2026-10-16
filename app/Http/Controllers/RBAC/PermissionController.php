<?php

namespace App\Http\Controllers\RBAC;

use App\Http\Controllers\Controller;
use App\Models\RBAC\Permission;
use App\Models\RBAC\Role;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    /**
     * Display a listing of permissions.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $permissions = Permission::with('roles')->get();

        return response()->json([
            'data' => $permissions->map(fn($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'display_name' => $p->display_name,
                'guard_name' => $p->guard_name,
                'description' => $p->description,
                'roles' => $p->roles->pluck('name'),
            ]),
        ]);
    }

    /**
     * Store a newly created permission.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'display_name' => 'required|string|max:255',
            'guard_name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'roles' => 'nullable|array',
            'roles.*' => 'exists:roles,name',
        ]);

        $permission = Permission::create([
            'name' => $validated['name'],
            'display_name' => $validated['display_name'],
            'guard_name' => $validated['guard_name'] ?? 'web',
            'description' => $validated['description'] ?? null,
        ]);

        if (isset($validated['roles'])) {
            $roles = Role::whereIn('name', $validated['roles'])->get();
            $permission->syncRoles($roles);
        }

        $permission->load('roles');

        return response()->json([
            'message' => 'Permission created successfully.',
            'data' => [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->display_name,
                'guard_name' => $permission->guard_name,
                'description' => $permission->description,
                'roles' => $permission->roles->pluck('name'),
            ],
        ], 201);
    }

    /**
     * Display the specified permission.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        $permission = Permission::with('roles')->find($id);

        if (! $permission) {
            return response()->json(['message' => 'Permission not found.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->display_name,
                'guard_name' => $permission->guard_name,
                'description' => $permission->description,
                'roles' => $permission->roles->pluck('name'),
            ],
        ]);
    }

    /**
     * Update the specified permission.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $permission = Permission::find($id);

        if (! $permission) {
            return response()->json(['message' => 'Permission not found.'], 404);
        }

        $validated = $request->validate([
            'display_name' => 'sometimes|string|max:255',
            'guard_name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'roles' => 'nullable|array',
            'roles.*' => 'exists:roles,name',
        ]);

        $permission->update($validated);

        if (isset($validated['roles'])) {
            $roles = Role::whereIn('name', $validated['roles'])->get();
            $permission->syncRoles($roles);
        }

        $permission->load('roles');

        return response()->json([
            'message' => 'Permission updated successfully.',
            'data' => [
                'id' => $permission->id,
                'name' => $permission->name,
                'display_name' => $permission->display_name,
                'guard_name' => $permission->guard_name,
                'description' => $permission->description,
                'roles' => $permission->roles->pluck('name'),
            ],
        ]);
    }

    /**
     * Remove the specified permission.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        $permission = Permission::find($id);

        if (! $permission) {
            return response()->json(['message' => 'Permission not found.'], 404);
        }

        $permission->delete();

        return response()->json(['message' => 'Permission deleted successfully.']);
    }
}