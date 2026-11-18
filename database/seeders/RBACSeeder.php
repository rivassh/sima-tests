<?php

namespace Database\Seeders;

use App\Models\RBAC\Permission;
use App\Models\RBAC\Role;
use App\Models\RBAC\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RBACSeeder extends Seeder
{
    public function run(): void
    {
        // Create default permissions
        $this->createDefaultPermissions();

        // Create roles with appropriate permissions
        $this->createDefaultRoles();
    }

    protected function createDefaultPermissions(): void
    {
        $permissions = [
            // User management
            'users.view',
            'users.create',
            'users.edit',
            'users.delete',

            // Candidate management
            'candidates.view',
            'candidates.create',
            'candidates.edit',
            'candidates.delete',
            'candidates.export',

            // Document management
            'documents.view',
            'documents.upload',
            'documents.download',
            'documents.delete',

            // Dashboard widgets
            'dashboard.view',
            'dashboard.widgets.manage',

            // Interview management
            'interviews.view',
            'interviews.create',
            'interviews.edit',

            // Reporting
            'reports.view',
            'reports.export',

            // HR module
            'hr.view',
            'hr.manage',

            // HR forms (assignments, submissions, reviews, exports)
            'hr.form.view',
            'hr.form.create',
            'hr.form.assign',
            'hr.form.review',
            'hr.form.export',

            // System administration
            'admin.access',
            'admin.configure',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission],
                [
                    'display_name' => Str::replaceFirst('.', ucfirst(explode('.', $permission)[1]), $permission),
                    'guard_name' => 'web',
                    'description' => 'Default permission: '.$permission,
                ]
            );
        }
    }

    protected function createDefaultRoles(): void
    {
        // 1. Admin role - full access
        $adminRole = Role::create([
            'name' => 'admin',
            'display_name' => 'System Administrator',
            'description' => 'Full system access with all permissions.',
        ]);

        $adminPermissions = Permission::whereIn('name', [
            'users.view', 'users.create', 'users.edit', 'users.delete',
            'candidates.view', 'candidates.create', 'candidates.edit', 'candidates.delete', 'candidates.export',
            'documents.view', 'documents.upload', 'documents.download', 'documents.delete',
            'dashboard.view', 'dashboard.widgets.manage',
            'interviews.view', 'interviews.create', 'interviews.edit',
            'reports.view', 'reports.export',
            'hr.view', 'hr.manage',
            'hr.form.view', 'hr.form.create', 'hr.form.assign', 'hr.form.review', 'hr.form.export',
            'admin.access', 'admin.configure',
        ])->get();

        $adminRole->syncPermissions($adminPermissions);

        // 2. Recruiter role - hiring focused
        $recruiterRole = Role::create([
            'name' => 'recruiter',
            'display_name' => 'Recruiter',
            'description' => 'Hiring and candidate management access.',
        ]);

        $recruiterPermissions = Permission::whereIn('name', [
            'candidates.view', 'candidates.create', 'candidates.edit',
            'documents.view', 'documents.upload', 'documents.download',
            'dashboard.view', 'dashboard.widgets.manage',
            'interviews.view', 'interviews.create', 'interviews.edit',
            'reports.view',
        ])->get();

        $recruiterRole->syncPermissions($recruiterPermissions);

        // 3. Hiring Manager role - team-focused
        $hmRole = Role::create([
            'name' => 'hiring_manager',
            'display_name' => 'Hiring Manager',
            'description' => 'Team hiring management access.',
        ]);

        $hmPermissions = Permission::whereIn('name', [
            'candidates.view', 'candidates.create',
            'documents.view', 'documents.upload',
            'dashboard.view',
            'interviews.view', 'interviews.create',
            'reports.view',
        ])->get();

        $hmRole->syncPermissions($hmPermissions);

        // 4. Auditor role - read-only compliance
        $auditorRole = Role::create([
            'name' => 'auditor',
            'display_name' => 'Compliance Auditor',
            'description' => 'Read-only access for compliance and auditing purposes.',
            'is_active' => true,
        ]);

        $auditorPermissions = Permission::whereIn('name', [
            'users.view',
            'candidates.view',
            'documents.view',
            'dashboard.view',
            'reports.view',
            'audit.access',
        ])->get();

        $auditorRole->syncPermissions($auditorPermissions);
    }
}
