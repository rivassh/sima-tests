<?php

namespace Database\Seeders\HR;

use Illuminate\Database\Seeder;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\User as HRUser;
use App\Models\RBAC\Role;
use App\Models\RBAC\Permission;
use Illuminate\Support\Facades\Hash;

class HRSeeder extends Seeder
{
    public function run(): void
    {
        // Create executive department (root)
        $execDept = Department::create([
            'name' => 'Executive',
            'type' => 'executive',
            'description' => 'Executive leadership department',
            'parent_id' => null,
            'location' => 'Headquarters',
        ]);

        // Create HR department
        $hrDept = Department::create([
            'name' => 'Human Resources',
            'type' => 'hr',
            'description' => 'Human resources and talent management',
            'parent_id' => $execDept->id,
            'location' => 'Building A',
        ]);

        // Create Engineering department
        $engDept = Department::create([
            'name' => 'Engineering',
            'type' => 'engineering',
            'description' => 'Software engineering and product development',
            'parent_id' => $execDept->id,
            'location' => 'Building B',
        ]);

        // Create Sales department
        $salesDept = Department::create([
            'name' => 'Sales',
            'type' => 'sales',
            'description' => 'Sales and business development',
            'parent_id' => $execDept->id,
            'location' => 'Building C',
        ]);

        // Admin user
        $adminUser = HRUser::create([
            'name' => 'System Administrator',
            'email' => 'admin@sima.local',
            'password' => Hash::make('admin123'),
            'department_id' => $execDept->id,
            'manager_id' => null,
            'hire_date' => now()->subYear()->format('Y-m-d'),
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);

        // Assign Admin role
        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole) {
            $adminUser->syncRoles(['admin']);
        }

        // Recruiter user in HR department
        $recruiterUser = HRUser::create([
            'name' => 'HR Recruiter',
            'email' => 'recruiter@sima.local',
            'password' => Hash::make('recruiter123'),
            'department_id' => $hrDept->id,
            'manager_id' => $adminUser->id,
            'hire_date' => now()->subMonths(6)->format('Y-m-d'),
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);

        $recruiterRole = Role::where('name', 'recruiter')->first();
        if ($recruiterRole) {
            $recruiterUser->syncRoles(['recruiter']);
        }

        // Hiring Manager in Engineering
        $hmUser = HRUser::create([
            'name' => 'Engineering Hiring Manager',
            'email' => 'hm@sima.local',
            'password' => Hash::make('manager123'),
            'department_id' => $engDept->id,
            'manager_id' => $adminUser->id,
            'hire_date' => now()->subMonths(8)->format('Y-m-d'),
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);

        $hmRole = Role::where('name', 'hiring_manager')->first();
        if ($hmRole) {
            $hmUser->syncRoles(['hiring_manager']);
        }

        // Auditor
        $auditorUser = HRUser::create([
            'name' => 'Compliance Auditor',
            'email' => 'auditor@sima.local',
            'password' => Hash::make('auditor123'),
            'department_id' => $execDept->id,
            'manager_id' => null,
            'hire_date' => now()->subMonths(12)->format('Y-m-d'),
            'employment_type' => 'full_time',
            'status' => 'active',
        ]);

        $auditorRole = Role::where('name', 'auditor')->first();
        if ($auditorRole) {
            $auditorUser->syncRoles(['auditor']);
        }
    }
}