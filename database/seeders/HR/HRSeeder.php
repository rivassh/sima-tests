<?php

namespace Database\Seeders\HR;

use App\Models\RBAC\Role;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\User as HRUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class HRSeeder extends Seeder
{
    public function run(): void
    {
        // Create executive department (root)
        $execDept = Department::firstOrCreate(
            ['name' => 'Executive', 'type' => 'executive'],
            [
                'description' => 'Executive leadership department',
                'parent_id' => null,
                'location' => 'Headquarters',
            ]
        );

        // Create HR department
        $hrDept = Department::firstOrCreate(
            ['name' => 'Human Resources', 'type' => 'hr'],
            [
                'description' => 'Human resources and talent management',
                'parent_id' => $execDept->id,
                'location' => 'Building A',
            ]
        );

        // Create Engineering department
        $engDept = Department::firstOrCreate(
            ['name' => 'Engineering', 'type' => 'engineering'],
            [
                'description' => 'Software engineering and product development',
                'parent_id' => $execDept->id,
                'location' => 'Building B',
            ]
        );

        // Create Sales department
        Department::firstOrCreate(
            ['name' => 'Sales', 'type' => 'sales'],
            [
                'description' => 'Sales and business development',
                'parent_id' => $execDept->id,
                'location' => 'Building C',
            ]
        );

        // Admin user
        $adminUser = HRUser::updateOrCreate(
            ['email' => 'admin@sima.local'],
            [
                'name' => 'System Administrator',
                'password' => Hash::make('admin123'),
                'department_id' => $execDept->id,
                'manager_id' => null,
                'hire_date' => now()->subYear()->format('Y-m-d'),
                'employment_type' => 'full_time',
                'status' => 'active',
            ]
        );

        // Assign Admin role
        $adminRole = Role::where('name', 'admin')->first();
        if ($adminRole) {
            $adminUser->syncRoles(['admin']);
        }

        // Recruiter user in HR department
        $recruiterUser = HRUser::updateOrCreate(
            ['email' => 'recruiter@sima.local'],
            [
                'name' => 'HR Recruiter',
                'password' => Hash::make('recruiter123'),
                'department_id' => $hrDept->id,
                'manager_id' => $adminUser->id,
                'hire_date' => now()->subMonths(6)->format('Y-m-d'),
                'employment_type' => 'full_time',
                'status' => 'active',
            ]
        );

        $recruiterRole = Role::where('name', 'recruiter')->first();
        if ($recruiterRole) {
            $recruiterUser->syncRoles(['recruiter']);
        }

        // Hiring Manager in Engineering
        $hmUser = HRUser::updateOrCreate(
            ['email' => 'hm@sima.local'],
            [
                'name' => 'Engineering Hiring Manager',
                'password' => Hash::make('manager123'),
                'department_id' => $engDept->id,
                'manager_id' => $adminUser->id,
                'hire_date' => now()->subMonths(8)->format('Y-m-d'),
                'employment_type' => 'full_time',
                'status' => 'active',
            ]
        );

        $hmRole = Role::where('name', 'hiring_manager')->first();
        if ($hmRole) {
            $hmUser->syncRoles(['hiring_manager']);
        }

        // Auditor
        $auditorUser = HRUser::updateOrCreate(
            ['email' => 'auditor@sima.local'],
            [
                'name' => 'Compliance Auditor',
                'password' => Hash::make('auditor123'),
                'department_id' => $execDept->id,
                'manager_id' => null,
                'hire_date' => now()->subMonths(12)->format('Y-m-d'),
                'employment_type' => 'full_time',
                'status' => 'active',
            ]
        );

        $auditorRole = Role::where('name', 'auditor')->first();
        if ($auditorRole) {
            $auditorUser->syncRoles(['auditor']);
        }
    }
}
