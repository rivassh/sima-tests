<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Models\Candidate;
use App\Models\RBAC\Role;
use App\Models\User;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\FormAssignment;
use App\Services\Search\Services\SearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Laravel\Sanctum\Sanctum;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

/**
 * task-wbs-071: security tests for actions, forms and data.
 *
 * Covers authentication/authorization on API + web actions, CSRF token
 * enforcement on state-changing web routes, user-input validation
 * (forms, filters, search, file upload) and injection resistance.
 * Widget-URL coverage lives in Tests\Unit\Chat\WidgetUrlSecurityTest.
 *
 * Tests that encode the *expected secure* behaviour and currently fail
 * document confirmed findings; see the task-wbs-071 report.
 */
class SecurityActionsFormsDataTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        Role::create(['name' => 'admin', 'display_name' => 'Administrator']);
        $admin = User::factory()->create();
        $admin->syncRoles(['admin']);

        return $admin->fresh();
    }

    private function makeCandidate(array $overrides = []): Candidate
    {
        return Candidate::create(array_merge([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid()->toString(),
            'source' => 'test',
            'full_name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'phone' => '0000000000',
            'location' => 'Tehran',
            'status' => 'applied',
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 5,
            'employment_type' => 'full_time',
            'education_level' => 'bachelor',
        ], $overrides));
    }

    private function makeAssignment(User $user): FormAssignment
    {
        return FormAssignment::create([
            'title' => 'Onboarding checklist',
            'type' => FormAssignment::TYPE_CHECKLIST,
            'status' => FormAssignment::STATUS_ACTIVE,
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
        ]);
    }

    // ------------------------------------------------------------------
    // Authentication: API actions must reject guests
    // ------------------------------------------------------------------

    public function test_unauthenticated_cannot_list_candidates(): void
    {
        config(['hr.kanban_auth_bypass' => false]);

        $this->getJson('/api/v1/hr/candidates')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_list_departments(): void
    {
        $this->getJson('/api/v1/hr/departments')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_create_department(): void
    {
        $this->postJson('/api/v1/hr/departments', ['name' => 'Hacked Dept'])
            ->assertStatus(401);

        $this->assertDatabaseMissing('departments', ['name' => 'Hacked Dept']);
    }

    public function test_unauthenticated_cannot_read_audit_logs(): void
    {
        $this->getJson('/api/v1/audit/logs')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_read_audit_stats(): void
    {
        $this->getJson('/api/v1/audit/stats')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_list_rbac_roles(): void
    {
        $this->getJson('/api/v1/rbac/roles')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_read_profile(): void
    {
        $this->getJson('/api/v1/profile')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_read_chat_stats(): void
    {
        $this->getJson('/api/v1/chat/stats')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_use_v2_chat_collections(): void
    {
        $this->getJson('/api/v2/chat/collections')->assertStatus(401);
    }

    public function test_unauthenticated_cannot_upload_form_file(): void
    {
        $user = User::factory()->create();
        $assignment = $this->makeAssignment($user);

        // Accept: application/json so the auth middleware answers 401 JSON;
        // a browser-style POST currently 500s on the missing `login` route
        // (documented in the task-wbs-071 report).
        $this->withHeaders(['Accept' => 'application/json'])
            ->post(
                '/api/v1/my-forms/'.$assignment->id.'/files',
                [
                    'checklist_item_key' => 'cv',
                    'file' => \Illuminate\Http\UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'),
                ]
            )->assertStatus(401);
    }

    // ------------------------------------------------------------------
    // Authorization: authenticated non-admins must not cross role gates
    // ------------------------------------------------------------------

    public function test_non_admin_cannot_list_rbac_roles(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/api/v1/rbac/roles')
            ->assertStatus(403);
    }

    public function test_non_admin_cannot_grant_self_permissions_via_escalation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/v1/escalation/grant', [
                'user_id' => $user->id,
                'permission' => 'admin.*',
                'expires_at' => now()->addDay()->toDateTimeString(),
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('rbac_permissions', [
            'user_id' => $user->id,
            'permission' => 'admin.*',
        ]);
    }

    public function test_non_admin_cannot_open_admin_guardrails_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/admin/guardrails')
            ->assertForbidden();
    }

    public function test_non_admin_is_redirected_from_candidate_profile_page(): void
    {
        config(['hr.kanban_auth_bypass' => false]);

        $this->actingAs(User::factory()->create())
            ->get('/hr/candidates/'.Str::uuid())
            ->assertRedirect('/chat');
    }

    public function test_guest_is_redirected_from_protected_web_pages(): void
    {
        $this->get('/profile')->assertRedirect('/chat');
        $this->get('/')->assertRedirect('/chat');
        $this->get('/admin/guardrails')->assertRedirect('/chat');
    }

    public function test_admin_can_open_guardrails_page(): void
    {
        $this->actingAs($this->makeAdmin())
            ->get('/admin/guardrails')
            ->assertOk();
    }

    // ------------------------------------------------------------------
    // CSRF: state-changing web routes require a valid token; the API
    // (token-authenticated) is exempt by design.
    // ------------------------------------------------------------------

    public function test_csrf_token_mismatch_is_rejected(): void
    {
        $middleware = app(VerifyCsrfToken::class);
        $tokensMatch = new ReflectionMethod($middleware, 'tokensMatch');
        $tokensMatch->setAccessible(true);

        session(['_token' => 'known-token']);

        $bad = Request::create('/admin/chat/topics', 'POST', ['_token' => 'forged-token']);
        $bad->setLaravelSession(app('session.store'));
        $this->assertFalse($tokensMatch->invoke($middleware, $bad));

        $missing = Request::create('/admin/chat/topics', 'POST', []);
        $missing->setLaravelSession(app('session.store'));
        $this->assertFalse($tokensMatch->invoke($middleware, $missing));

        $good = Request::create('/admin/chat/topics', 'POST', ['_token' => 'known-token']);
        $good->setLaravelSession(app('session.store'));
        $this->assertTrue($tokensMatch->invoke($middleware, $good));
    }

    public function test_csrf_middleware_wraps_state_changing_web_routes(): void
    {
        // The `web` group carries CSRF protection (PreventRequestForgery,
        // a.k.a. VerifyCsrfToken in older Laravel) and every state-changing
        // admin route must sit inside that group.
        $webGroup = app('router')->getMiddlewareGroups()['web'] ?? [];
        $this->assertTrue(
            in_array(VerifyCsrfToken::class, $webGroup, true)
                || in_array(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, $webGroup, true),
            'web middleware group must include CSRF protection'
        );

        foreach (['admin.chat.topics.store', 'admin.guardrails.update'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('web', $route->gatherMiddleware(), $name.' must sit in the CSRF-protected web group');
        }
    }

    // ------------------------------------------------------------------
    // User input: form validation (departments are the canonical form)
    // ------------------------------------------------------------------

    public function test_authenticated_user_can_create_department_with_valid_input(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/hr/departments', [
                'name' => 'Engineering',
                'code' => 'ENG',
                'budget' => 1000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('department.name', 'Engineering');

        $this->assertDatabaseHas('departments', ['name' => 'Engineering', 'code' => 'ENG']);
    }

    public function test_negative_budget_is_rejected(): void
    {
        // API validation errors use the custom envelope from bootstrap/app.php:
        // {error: "Validation failed", messages: {field: [...]}}.
        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/hr/departments', ['name' => 'NegBudget', 'budget' => -100]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('messages.budget'));

        $this->assertDatabaseMissing('departments', ['name' => 'NegBudget']);
    }

    public function test_nonexistent_or_injected_parent_id_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/hr/departments', [
                'name' => 'InjectedParent',
                'parent_id' => "' OR 1=1 --",
            ]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('messages.parent_id'));

        $this->assertDatabaseMissing('departments', ['name' => 'InjectedParent']);
    }

    public function test_overlong_name_is_rejected(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/hr/departments', ['name' => str_repeat('A', 300)]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('messages.name'));
    }

    public function test_xss_payload_in_name_is_returned_only_as_json(): void
    {
        $payload = '<script>alert(1)</script>';

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/hr/departments', ['name' => $payload, 'code' => 'XSS1']);

        $response->assertStatus(201);
        $this->assertStringContainsString(
            'application/json',
            (string) $response->headers->get('Content-Type')
        );
        $response->assertJsonPath('department.name', $payload);
    }

    public function test_forged_primary_key_in_form_input_is_ignored(): void
    {
        $forgedId = (string) Str::uuid();

        $response = $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/hr/departments', ['id' => $forgedId, 'name' => 'MassAssign', 'code' => 'MA1']);

        $response->assertStatus(201);
        $this->assertNotSame($forgedId, $response->json('department.id'));
        $this->assertDatabaseMissing('departments', ['id' => $forgedId]);
    }

    // ------------------------------------------------------------------
    // User input: filters / search must be injection-resistant
    // ------------------------------------------------------------------

    public function test_department_type_filter_injection_matches_nothing(): void
    {
        $dept = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $dept->forceFill(['type' => 'department'])->save();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/v1/hr/departments?type=' OR '1'='1")
            ->assertStatus(200)
            ->assertJsonCount(0, 'departments');
    }

    public function test_candidate_search_injection_matches_nothing_on_sql_fallback(): void
    {
        $this->makeCandidate();

        $this->mock(SearchService::class, function (Mockery\MockInterface $mock) {
            $mock->shouldReceive('searchCandidates')
                ->andThrow(new \RuntimeException('Elasticsearch unavailable'));
        });

        $this->actingAs(User::factory()->create())
            ->getJson("/api/v1/hr/candidates/search?q=' OR '1'='1")
            ->assertStatus(200)
            ->assertJson(['total' => 0, 'degraded' => true]);
    }

    // ------------------------------------------------------------------
    // User input: file upload on forms
    // ------------------------------------------------------------------

    public function test_oversized_form_upload_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $assignment = $this->makeAssignment($user);
        Sanctum::actingAs($user);

        $this->post(
            '/api/v1/my-forms/'.$assignment->id.'/files',
            [
                'checklist_item_key' => 'cv',
                'file' => \Illuminate\Http\UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf'),
            ]
        )->assertStatus(422);
    }

    public function test_executable_form_upload_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $assignment = $this->makeAssignment($user);
        Sanctum::actingAs($user);

        $this->post(
            '/api/v1/my-forms/'.$assignment->id.'/files',
            [
                'checklist_item_key' => 'cv',
                'file' => \Illuminate\Http\UploadedFile::fake()->create('shell.php', 10, 'application/x-php'),
            ]
        )->assertStatus(422);
    }

    public function test_html_form_upload_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $assignment = $this->makeAssignment($user);
        Sanctum::actingAs($user);

        $this->post(
            '/api/v1/my-forms/'.$assignment->id.'/files',
            [
                'checklist_item_key' => 'cv',
                'file' => \Illuminate\Http\UploadedFile::fake()->create('evil.html', 10, 'text/html'),
            ]
        )->assertStatus(422);
    }
}
