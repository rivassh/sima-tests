<?php

namespace App\Http\Controllers\RBAC;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('users.view');

        $users = \App\Models\RBAC\User::with(['roles', 'permissions'])
            ->paginate($request->input('per_page', 20));

        return response()->json([
            'data' => $users->items(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function show(\App\Models\RBAC\User $user): \Illuminate\Http\JsonResponse
    {
        $this->authorize('users.view');

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'created_at' => $user->created_at,
                'roles' => $user->roles->pluck('name'),
                'permissions' => $user->permissions->pluck('name'),
            ],
        ]);
    }

    public function update(Request $request, \App\Models\RBAC\User $user): \Illuminate\Http\JsonResponse
    {
        $this->authorize('users.edit', $user);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'roles' => 'nullable|array',
        ]);

        $user->update($validated);

        if (isset($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        }

        return response()->json([
            'message' => 'User updated.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name'),
            ],
        ]);
    }

    public function destroy(\App\Models\RBAC\User $user): \Illuminate\Http\JsonResponse
    {
        $this->authorize('users.delete', $user);

        if ($user->id === auth()->id()) {
            return response()->json(['message' => 'Cannot delete own account.'], 422);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }

    public function auditLogs(\App\Models\RBAC\User $user, Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('audit.access');

        $logs = \App\Models\RBAC\AuditLog::where('user_id', $user->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $logs,
        ]);
    }
}