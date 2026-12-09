<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\RBAC\User;
use App\Modules\HR\Models\User as HRUser;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\EmployeeDocument;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="HR Users",
 *     description="HR users — index, stats overview"
 * )
 */
class UserController extends Controller
{
    /**
     * Display a listing of HR users.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = HRUser::with(['department', 'manager', 'subordinates']);

        if ($request->has('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'data' => $users->items(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
                'per_page' => $users->perPage(),
            ],
        ]);
    }

    /**
     * Store a newly created HR user.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'department_id' => 'nullable|exists:departments,id',
            'manager_id' => 'nullable|exists:users,id',
            'hire_date' => 'nullable|date',
            'employment_type' => 'nullable|in:full_time,part_time,contract,intern',
            'status' => 'nullable|in:active,inactive,on_leave,terminated',
            'phone_number' => 'nullable|string|max:20',
        ]);

        $user = HRUser::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($validated['password']),
            'department_id' => $validated['department_id'] ?? null,
            'manager_id' => $validated['manager_id'] ?? null,
            'hire_date' => $validated['hire_date'] ?? null,
            'employment_type' => $validated['employment_type'] ?? 'full_time',
            'status' => $validated['status'] ?? 'active',
            'phone_number' => $validated['phone_number'] ?? null,
        ]);

        return response()->json([
            'message' => 'Employee created successfully.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'department_id' => $user->department_id,
                'manager_id' => $user->manager_id,
                'status' => $user->status,
                'employment_type' => $user->employment_type,
                'phone_number' => $user->phone_number,
            ],
        ], 201);
    }

    /**
     * Display the specified HR user.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        $user = HRUser::with(['department', 'manager', 'subordinates'])->find($id);

        if (! $user) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'department' => $user->department ? [
                    'id' => $user->department->id,
                    'name' => $user->department->name,
                ] : null,
                'manager' => $user->manager ? [
                    'id' => $user->manager->id,
                    'name' => $user->manager->name,
                ] : null,
                'subordinates' => $user->subordinates->map(fn($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                ]),
                'hire_date' => $user->hire_date,
                'employment_type' => $user->employment_type,
                'status' => $user->status,
                'created_at' => $user->created_at,
                'phone_number' => $user->phone_number,
            ],
        ]);
    }

    /**
     * Update the specified HR user.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = HRUser::find($id);

        if (! $user) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $id,
            'department_id' => 'nullable|exists:departments,id',
            'manager_id' => 'nullable|exists:users,id',
            'hire_date' => 'nullable|date',
            'employment_type' => 'sometimes|in:full_time,part_time,contract,intern',
            'status' => 'sometimes|in:active,inactive,on_leave,terminated',
            'phone_number' => 'sometimes|nullable|string|max:20',
        ]);

        $user->update($validated);

        return response()->json([
            'message' => 'Employee updated successfully.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'department_id' => $user->department_id,
                'manager_id' => $user->manager_id,
                'status' => $user->status,
                'employment_type' => $user->employment_type,
                'phone_number' => $user->phone_number,
            ],
        ]);
    }

    /**
     * Remove the specified HR user.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        $user = HRUser::find($id);

        if (! $user) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        // Prevent self-deletion
        if ($user->id === auth()->id()) {
            return response()->json(['message' => 'Cannot delete your own account.'], 422);
        }

        $user->delete();

        return response()->json(['message' => 'Employee deleted successfully.']);
    }

    /**
     * Get subordinates of a user.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function subordinates(int $id): JsonResponse
    {
        $user = HRUser::with('subordinates')->find($id);

        if (! $user) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        return response()->json([
            'data' => $user->subordinates->map(fn($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'email' => $s->email,
                'status' => $s->status,
            ]),
        ]);
    }

    /**
     * Get reporting line of a user.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function reportingLine(int $id): JsonResponse
    {
        $user = HRUser::find($id);

        if (! $user) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $line = [];
        $current = $user;

        while ($current = $current->manager()->first()) {
            $line[] = [
                'id' => $current->id,
                'name' => $current->name,
                'email' => $current->email,
            ];
        }

        return response()->json([
            'data' => array_reverse($line),
        ]);
    }

    /**
     * Get documents of a user.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function documents(int $id): JsonResponse
    {
        $user = HRUser::find($id);

        if (! $user) {
            return response()->json(['message' => 'Employee not found.'], 404);
        }

        $documents = EmployeeDocument::where('employee_id', $id)->get();

        return response()->json([
            'data' => $documents->map(fn($doc) => [
                'id' => $doc->id,
                'document_type' => $doc->document_type,
                'title' => $doc->title,
                'file_path' => $doc->file_path,
                'file_size' => $doc->file_size,
                'mime_type' => $doc->mime_type,
                'access_level' => $doc->access_level,
                'created_at' => $doc->created_at,
                'expires_at' => $doc->expires_at,
            ]),
        ]);
    }

    /**
     * Get HR statistics overview.
     *
     * @param Request $request
     * @return JsonResponse
     *
     * @OA\Get(
     *     path="/api/v1/hr/stats",
     *     tags={"HR Users"},
     *     summary="HR stats overview",
     *     description="Get HR statistics overview.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="HR stats",
     *         @OA\JsonContent(
     *             @OA\Property(property="total", type="integer"),
     *             @OA\Property(property="active", type="integer"),
     *             @OA\Property(property="on_leave", type="integer"),
     *             @OA\Property(property="terminated", type="integer"),
     *             @OA\Property(property="by_department", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function statsOverview(Request $request): JsonResponse
    {
        $total = HRUser::count();
        $active = HRUser::where('status', 'active')->count();
        $onLeave = HRUser::where('status', 'on_leave')->count();
        $terminated = HRUser::where('status', 'terminated')->count();
        $byDepartment = Department::withCount('employees')->get()->map(fn($d) => [
            'id' => $d->id,
            'name' => $d->name,
            'employee_count' => $d->employees_count,
        ]);

        return response()->json([
            'total' => $total,
            'active' => $active,
            'on_leave' => $onLeave,
            'terminated' => $terminated,
            'by_department' => $byDepartment,
        ]);
    }
}