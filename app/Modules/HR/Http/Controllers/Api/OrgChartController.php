<?php

namespace App/modules/HR/Http/Controllers/API;

use App\Http\Controllers\Controller;
use App\Models\RBAC\User as RBACUser;
use App/modules/HR\Models\User as HRUser;
use App.modules\HR\Models\Department;
use App.modules\HR\Models\EmployeeDocument;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OrgChartController extends Controller
{
    /**
     * Generate full organizational chart.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function generate(Request $request): JsonResponse
    {
        $userId = $request->input('user_id');
        $departmentId = $request->input('department_id');

        $chartData = DB::transaction(function () use ($userId, $departmentId) {
            $users = HRUser::query();

            if ($userId) {
                $users->where('id', $userId);
            }

            if ($departmentId) {
                $users->whereHas('department', fn($q) => $q->where('id', $departmentId));
            }

            $users = $users->with([
                'department',
                'manager',
                'subordinates' => fn($q) => $q->with('manager'),
            ])->get();

            $rootUsers = $users->whereNull('manager_id');

            return $this->buildOrgChart($rootUsers);
        });

        return response()->json([
            'data' => $chartData,
        ]);
    }

    /**
     * Generate organizational chart for a specific user.
     *
     * @param int $userId
     * @return JsonResponse
     */
    public function userChart(int $userId): JsonResponse
    {
        $user = HRUser::where('id', $userId)
            ->with('department')
            ->with('manager.department')
            ->with('subordinates.manager')
            ->first();

        if (! $user) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $chart = $this->buildUserChart($user);

        return response()->json([
            'data' => $chart,
        ]);
    }

    /**
     * Generate organizational chart for a department.
     *
     * @param int $departmentId
     * @return JsonResponse
     */
    public function departmentChart(int $departmentId): JsonResponse
    {
        $department = Department::with(['employees.manager', 'parent'])->find($departmentId);

        if (! $department) {
            return response()->json(['message' => 'Department not found.'], 404);
        }

        $employees = HRUser::whereHas('department', fn($q) => $q->where('id', $departmentId))
            ->orWhereHas('department.parent', fn($q) => $q->where('parent_id', $departmentId))
            ->get();

        $chart = $this->buildDeptChart($employees);

        return response()->json([
            'data' => $chart,
        ]);
    }

    /**
     * Build recursive org chart starting from a user.
     *
     * @param HRUser $user
     * @return array
     */
    private function buildUserChart(HRUser $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'department' => $user->department ? $user->department->name : null,
            'title' => '',
            'subordinates' => $user->subordinates ? array_map(
                fn($s) => $this->buildUserChart($s),
                $user->subordinates->toArray()
            ) : [],
        ];
    }

    /**
     * Build org chart structure for department employees.
     *
     * @param \Illuminate\Support\Collection $employees
     * @return array
     */
    private function buildDeptChart($employees): array
    {
        $result = [];

        foreach ($employees as $employee) {
            $managerId = $employee->manager_id ?? null;
            $manager = null;

            foreach ($employees as $emp) {
                if ($emp->id == $managerId) {
                    $manager = $emp;
                    break;
                }
            }

            $result[] = [
                'id' => $employee->id,
                'name' => $employee->name,
                'department' => $employee->department ? $employee->department->name : null,
                'manager_id' => $managerId,
                'manager_name' => $manager ? $manager->name : null,
            ];
        }

        return $result;
    }

    /**
     * Get employee document.
     *
     * @param string $documentId
     * @return JsonResponse
     */
    public function getDocument(string $documentId): JsonResponse
    {
        $document = EmployeeDocument::find($documentId);

        if (! $document) {
            return response()->json(['message' => 'Document not found.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => $document->id,
                'document_type' => $document->document_type,
                'title' => $document->title,
                'description' => $document->description,
                'file_path' => $document->file_path,
                'file_size' => $document->file_size,
                'mime_type' => $document->mime_type,
                'is_public' => $document->is_public,
                'access_level' => $document->access_level,
                'created_at' => $document->created_at,
                'expires_at' => $document->expires_at,
            ],
        ]);
    }
}