<?php

namespace Tests\Feature;

use App\Models\RBAC\Permission;
use App\Models\RBAC\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class TopMenuRenderingTest extends TestCase
{
    protected function makeUserWithRole(string $role): User
    {
        $this->seedPermissions();
        Role::firstOrCreate(['name' => $role], ['display_name' => ucfirst($role)]);
        $user = User::factory()->create();
        $user->syncRoles([$role]);

        return $user->fresh();
    }

    protected function makeUserWithPermission(string $permission): User
    {
        $this->seedPermissions();
        Permission::firstOrCreate(
            ['name' => $permission],
            ['display_name' => $permission, 'guard_name' => 'web']
        );
        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        return $user->fresh();
    }

    protected function seedPermissions(): void
    {
        $permissions = [
            'hr.view', 'hr.manage',
            'admin.access', 'admin.configure',
            'users.view', 'candidates.view', 'dashboard.view', 'reports.view',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission],
                ['display_name' => $permission, 'guard_name' => 'web']
            );
        }

        $adminRole = Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Administrator', 'guard_name' => 'web']
        );
        $adminRole->syncPermissions(Permission::whereIn('name', $permissions)->get());
    }

    protected function renderAs(User $user): string
    {
        Auth::login($user);

        return view('partials.top-menu')->render();
    }

    public function test_guest_sees_only_chat_link(): void
    {
        Auth::logout();
        $html = view('partials.top-menu')->render();

        $this->assertStringContainsString('گفتگو با دستیار', $html);
        $this->assertStringContainsString('data-auth-required', $html);
        $this->assertStringNotContainsString('داشبورد', $html);
        $this->assertStringNotContainsString('پروفایل', $html);
        $this->assertStringNotContainsString('سوابق گفتگو', $html);
        $this->assertStringNotContainsString('کانبان کاندیدها', $html);
        $this->assertStringNotContainsString('id="simaLogoutLink"', $html);
    }

    public function test_authenticated_user_sees_dashboard_and_profile(): void
    {
        $user = User::factory()->create();
        $html = $this->renderAs($user);

        $this->assertStringContainsString('داشبورد', $html);
        $this->assertStringContainsString('پروفایل', $html);
        $this->assertStringContainsString('گفتگو با دستیار', $html);
        $this->assertStringContainsString('سوابق گفتگو', $html);
        $this->assertStringNotContainsString('کانبان کاندیدها', $html);
        $this->assertStringContainsString('id="simaLogoutLink"', $html);
    }

    public function test_hr_permission_user_sees_kanban(): void
    {
        $user = $this->makeUserWithPermission('hr.view');
        $html = $this->renderAs($user);

        $this->assertStringContainsString('کانبان کاندیدها', $html);
        $this->assertStringContainsString('data-permission="hr.view"', $html);
        $this->assertStringNotContainsString('مدیریت قوانین امنیتی', $html);
    }

    public function test_admin_user_sees_all_gated_items(): void
    {
        $user = $this->makeUserWithRole('admin');
        $html = $this->renderAs($user);

        $this->assertStringContainsString('کانبان کاندیدها', $html);
        $this->assertStringContainsString('مدیریت قوانین امنیتی', $html);
        $this->assertStringContainsString('مدیریت موضوعات گفتگو', $html);
        $this->assertStringContainsString('data-permission="admin.access"', $html);
    }

    public function test_non_hr_user_does_not_see_kanban(): void
    {
        $user = User::factory()->create();
        $html = $this->renderAs($user);

        $this->assertStringNotContainsString('کانبان کاندیدها', $html);
        $this->assertStringNotContainsString('data-permission="hr.view"', $html);
    }
}