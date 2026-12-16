<?php

namespace App\Modules\HR\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\HR\Models\User;
use App\Modules\HR\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Hash;

class UserAdminController extends Controller
{
    /**
     * Display a listing of users.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        $query = User::with(['department', 'manager']);

        if ($request->has('department_id') && $request->input('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }

        if ($request->has('status') && $request->input('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->has('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->paginate(20);
        $departments = Department::all();

        return view('hr::admin.users.index', compact('users', 'departments'));
    }

    /**
     * Display a listing of users.
     *
     * @param Request $request
     * @return View
     */
    public function create(): View
    {
        $departments = Department::all();
        $managers = User::where('status', 'active')->get();

        return view('hr::admin.users.create', compact('departments', 'managers'));
    }

    /**
     * Store a newly created user.
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'department_id' => 'nullable|exists:departments,id',
            'manager_id' => 'nullable|exists:users,id',
            'hire_date' => 'nullable|date',
            'employment_type' => 'sometimes|in:full_time,part_time,contract,intern',
            'status' => 'sometimes|in:active,inactive,on_leave,terminated',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'department_id' => $validated['department_id'] ?? null,
            'manager_id' => $validated['manager_id'] ?? null,
            'hire_date' => $validated['hire_date'] ?? null,
            'employment_type' => $validated['employment_type'] ?? 'full_time',
            'status' => $validated['status'] ?? 'active',
        ]);

        return redirect()->route('admin.hr.users')
            ->with('success', 'User created successfully.');
    }

    /**
     * Display the specified user.
     *
     * @param int $id
     * @return View
     */
    public function show(int $id): View
    {
        $user = User::with(['department', 'manager', 'subordinates', 'subordinates.manager'])->find($id);

        if (! $user) {
            abort(404);
        }

        return view('hr::admin.users.show', compact('user'));
    }

    /**
     * Show the form for editing the specified user.
     *
     * @param int $id
     * @return View
     */
    public function edit(int $id): View
    {
        $user = User::find($id);
        $departments = Department::all();
        $managers = User::where('id', '!=', $id)->where('status', 'active')->get();

        if (! $user) {
            abort(404);
        }

        return view('hr::admin.users.edit', compact('user', 'departments', 'managers'));
    }

    /**
     * Update the specified user.
     *
     * @param Request $request
     * @param int $id
     * @return RedirectResponse
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $user = User::find($id);

        if (! $user) {
            abort(404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $id,
            'department_id' => 'nullable|exists:departments,id',
            'manager_id' => 'nullable|exists:users,id',
            'hire_date' => 'nullable|date',
            'employment_type' => 'sometimes|in:full_time,part_time,contract,intern',
            'status' => 'sometimes|in:active,inactive,on_leave,terminated',
        ]);

        $user->update($validated);

        return redirect()->route('admin.hr.users.show', $id)
            ->with('success', 'User updated successfully.');
    }

    /**
     * Remove the specified user from storage.
     *
     * @param int $id
     * @return RedirectResponse
     */
    public function destroy(int $id): RedirectResponse
    {
        $user = User::find($id);

        if (! $user) {
            abort(404);
        }

        // Cannot delete self
        if ($user->id === auth()->id()) {
            return redirect()->back()
                ->with('error', 'Cannot delete your own account.');
        }

        // Archive instead of delete
        $user->update(['status' => 'terminated']);

        return redirect()->route('admin.hr.users')
            ->with('success', 'User archive successful.');
    }
}