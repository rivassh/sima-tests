<?php

namespace App\Http\Controllers\RBAC;

use App\Http\Controllers\Controller;
use App\Models\RBAC\AuditLog;
use App\Models\RBAC\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('users.view');

        $users = User::with(['roles', 'permissions'])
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

    public function show(User $user): JsonResponse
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

    public function update(Request $request, User $user): JsonResponse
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

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('users.delete', $user);

        if ($user->id === auth()->id()) {
            return response()->json(['message' => 'Cannot delete own account.'], 422);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }

    public function auditLogs(User $user, Request $request): JsonResponse
    {
        $this->authorize('audit.access');

        $logs = AuditLog::where('user_id', $user->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $logs,
        ]);
    }
}
