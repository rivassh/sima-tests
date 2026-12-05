<?php

namespace Tests\Feature\Admin;

use App\Models\RBAC\Role;
use App\Models\User;
use Tests\TestCase;

class GuardrailSettingsPageTest extends TestCase
{
    protected function makeAdmin(): User
    {
        Role::create([
            'name' => 'admin',
            'display_name' => 'Administrator',
        ]);

        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

        return $admin->fresh();
    }

    public function test_admin_sees_every_guardrail_key(): void
    {
        $response = $this->actingAs($this->makeAdmin())
            ->get('/admin/guardrails');

        $response->assertOk();

        $response->assertSee('pii_enabled');
        $response->assertSee('injection_enabled');
        $response->assertSee('toxicity_enabled');
        $response->assertSee('language_enabled');
        $response->assertSee('faq_enabled');
        $response->assertSee('cost_guard_enabled');
        $response->assertSee('candidate_names_enabled');
        $response->assertSee('Candidate Names Detection');
    }

    public function test_non_admin_cannot_open_the_guardrails_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/guardrails')
            ->assertForbidden();
    }
}
