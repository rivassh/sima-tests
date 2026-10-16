<?php

namespace App\Modules\HR\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class DepartmentController extends Controller
{
    /**
     * Display a listing of departments.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $query = Department::query();

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->has('parent_id')) {
            $query->where('parent_id', $request->input('parent_id'));
        }

        // Only show top-level departments if no parent specified
        if (! $request->has('parent_id') || $request->input('parent_id') === null) {
            $query->whereNull('parent_id');
        }

        $departments = $query->withCount('employees')->get();

        return response()->json([
            'data' => $departments->map(fn($d) => [
                'id' => $d->id,
                'name' => $d->name,
                'description' => $d->description,
                'parent_id' => $d->parent_id,
                'location' => $d->location,
                'budget' => $d->budget,
                'headcount' => $d->headcount,
                'type' => $d->type,
                'employee_count' => $d->employees_count,
                'created_at' => $d->created_at,
                'updated_at' => $d->updated_at,
            ]),
        ]);
    }

    /**
     * Store a newly created department.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:departments,id',
            'location' => 'nullable|string|max:255',
            'budget' => 'nullable|numeric|min:0',
            'headcount' => 'nullable|integer|min:0',
            'type' => 'nullable|string|max:50',
        ]);

        $department = Department::create($validated);

        return response()->json([
            'message' => 'Department created successfully.',
            'data' => [
                'id' => $department->id,
                'name' => $department->name,
                'parent_id' => $department->parent_id,
                'type' => $department->type,
            ],
        ], 201);
    }

    /**
     * Display the specified department.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        $department = Department::with(['employees', 'manager', 'parent', 'children'])
            ->find($id);

        if (! $department) {
            return response()->json(['message' => 'Department not found.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => $department->id,
                'name' => $department->name,
                'description' => $department->description,
                'parent_id' => $department->parent_id,
                'location' => $department->location,
                'budget' => $department->budget,
                'headcount' => $department->headcount,
                'type' => $department->type,
                'created_at' => $department->created_at,
                'updated_at' => $department->updated_at,
            ],
        ]);
    }

    /**
     * Update the specified department.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $department = Department::find($id);

        if (! $department) {
            return response()->json(['message' => 'Department not found.'], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:departments,id',
            'location' => 'nullable|string|max:255',
            'budget' => 'nullable|numeric|min:0',
            'headcount' => 'nullable|integer|min:0',
            'type' => 'nullable|string|max:50',
        ]);

        $department->update($validated);

        return response()->json([
            'message' => 'Department updated successfully.',
            'data' => [
                'id' => $department->id,
                'name' => $department->name,
            ],
        ]);
    }

    /**
     * Remove the specified department.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function destroy(int $id): JsonResponse
    {
        $department = Department::find($id);

        if (! $department) {
            return response()->json(['message' => 'Department not found.'], 404);
        }

        // Check for child departments
        if ($department->children->isNotEmpty()) {
            return response()->json([
                'message' => 'Cannot delete department with children. Move children first.'
            ], 422);
        }

        $department->delete();

        return response()->json(['message' => 'Department deleted successfully.']);
    }

    /**
     * Get organizational tree.
     *
     * @return JsonResponse
     */
    public function tree(): JsonResponse
    {
        $departments = Department::with(['children.children', 'parent'])->get();
        $rootDepartments = $departments->whereNull('parent_id');

        return response()->json([
            'data' => $rootDepartments->map(fn($d) => $this->buildTree($d)),
        ]);
    }

    /**
     * Build tree structure for a department.
     *
     * @param Department $department
     * @return array
     */
    private function buildTree(Department $department): array
    {
        return [
            'id' => $department->id,
            'name' => $department->name,
            'type' => $department->type,
            'location' => $department->location,
            'employee_count' => $department->employees_count ?? 0,
            'children' => $department->children->map(fn($c) => $this->buildTree($c))->toArray(),
        ];
    }

    /**
     * Get employees of a department.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function employees(int $id): JsonResponse
    {
        $department = Department::with('employees')->find($id);

        if (! $department) {
            return response()->json(['message' => 'Department not found.'], 404);
        }

        return response()->json([
            'data' => $department->employees->map(fn($e) => [
                'id' => $e->id,
                'name' => $e->name,
                'email' => $e->email,
                'status' => $e->status,
                'employment_type' => $e->employment_type,
                'hire_date' => $e->hire_date,
            ]),
        ]);
    }

    /**
     * Get department budget history.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function budgetHistory(int $id): JsonResponse
    {
        $department = Department::find($id);

        if (! $department) {
            return response()->json(['message' => 'Department not found.'], 404);
        }

        return response()->json([
            'data' => [
                'current_budget' => $department->budget,
                'headcount' => $department->headcount,
            ],
        ]);
    }

    /**
     * Get statistics by department.
     *
     * @return JsonResponse
     */
    public function statsByDepartment(): JsonResponse
    {
        $departments = Department::withCount('employees')->get();

        return response()->json([
            'data' => $departments->map(fn($d) => [
                'id' => $d->id,
                'name' => $d->name,
                'employee_count' => $d->employees_count,
                'budget' => $d->budget,
            ]),
        ]);
    }
}