<?php

namespace App\Modules\HR\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DepartmentAdminController extends Controller
{
    /**
     * Display a listing of departments.
     *
     * @return View
     */
    public function index(): View
    {
        $departments = Department::withCount('employees')->get();
        return view('hr::admin.departments.index', compact('departments'));
    }

    /**
     * Show the form for creating a new department.
     *
     * @return View
     */
    public function create(): View
    {
        $departments = Department::whereNull('parent_id')->get(); // Top-level departments only
        return view('hr::admin.departments.create', compact('departments'));
    }

    /**
     * Store a newly created department.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:departments,id',
            'location' => 'nullable|string|max:255',
            'budget' => 'nullable|numeric|min:0',
            'headcount' => 'nullable|integer|min:0',
        ]);

        Department::create($validated);

        return redirect()->route('admin.hr.departments')
            ->with('success', 'Department created successfully.');
    }

    /**
     * Display the specified department.
     *
     * @param int $id
     * @return View
     */
    public function show(int $id): View
    {
        $department = Department::with(['employees', 'manager', 'parent', 'children'])->find($id);

        if (! $department) {
            abort(404);
        }

        return view('hr::admin.departments.show', compact('department'));
    }

    /**
     * Show the form for editing the specified department.
     *
     * @param int $id
     * @return View
     */
    public function edit(int $id): View
    {
        $department = Department::find($id);
        $departments = Department::where('id', '!=', $id)->whereNull('parent_id')->get();

        if (! $department) {
            abort(404);
        }

        return view('hr::admin.departments.edit', compact('department', 'departments'));
    }

    /**
     * Update the specified department.
     *
     * @param Request $request
     * @param int $id
     * @return RedirectResponse
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $department = Department::find($id);

        if (! $department) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:departments,id',
            'location' => 'nullable|string|max:255',
            'budget' => 'nullable|numeric|min:0',
            'headcount' => 'nullable|integer|min:0',
        ]);

        $department->update($validated);

        return redirect()->route('admin.hr.departments.show', $id)
            ->with('success', 'Department updated successfully.');
    }

    /**
     * Remove the specified department from storage.
     *
     * @param int $id
     * @return RedirectResponse
     */
    public function destroy(int $id): RedirectResponse
    {
        $department = Department::find($id);

        if (! $department) {
            abort(404);
        }

        // Check for child departments
        if ($department->children->isNotEmpty()) {
            return redirect()->back()
                ->with('error', 'Cannot delete department with sub-departments. Please move or delete sub-departments first.');
        }

        // Check for employees in department
        if ($department->employees->isNotEmpty()) {
            return redirect()->back()
                ->with('error', 'Cannot delete department with employees. Please reassign or terminate employees first.');
        }

        $department->delete();

        return redirect()->route('admin.hr.departments')
            ->with('success', 'Department deleted successfully.');
    }
}