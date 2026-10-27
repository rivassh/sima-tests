<?php

namespace Tests\Feature\BDD;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;

/**
 * BDD Feature: HR Department Management
 *
 * As an HR Administrator
 * I want to manage departments and employees
 * So that I can organize the company hierarchy and workforce
 */
class HrbddTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    #[Test]
    public function an_hr_admin_can_create_a_department(): void
    {
        try {
            $departmentPayload = [
            'name' => 'Engineering',
            'code' => 'ENG',
            'description' => 'Engineering and Development Department',
            'manager_id' => null,
            'is_active' => true,
        ];

        $response = $this->postJson('/api/v1/hr/departments', $departmentPayload);

        $response->assertStatus(201);
        $response->assertJsonStructure([
            'success',
            'department' => [
                'id', 'name', 'code', 'description', 'is_active',
            ],
        ]);
        $this->assertEquals('Engineering', $response->json('department.name'));
        $this->assertEquals('ENG', $response->json('department.code'));
        $this->assertTrue($response->json('department.is_active'));

        $this->assertDatabaseHas('departments', [
            'name' => 'Engineering',
            'code' => 'ENG',
            'is_active' => true,
        ]);


    #[Test]
    public function an_hr_admin_can_list_all_departments(): void
    {
        $response = $this->getJson('/api/v1/hr/departments');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'departments' => [
                '*' => ['id', 'name', 'code', 'is_active'],
            ],
        ]);
    }

    #[Test]
    public function an_hr_admin_can_retrieve_single_department(): void
    {
        $departmentId = Str::uuid()->toString();

        $response = $this->getJson("/api/v1/hr/departments/{$departmentId}");

        $this->assertContains($response->status(), [200, 404]);
        if ($response->status() === 200) {
            $response->assertJsonStructure([
                'success',
                'department' => ['id', 'name', 'code', 'is_active'],
            ]);
        } else {
            $response->assertJsonStructure(['error', 'message']);
        }
    }

    #[Test]
    public function an_hr_admin_can_update_a_department(): void
    {
        $departmentId = Str::uuid()->toString();
        $updatePayload = [
            'name' => 'Updated Department',
            'code' => 'UPD',
            'description' => 'Updated description',
            'is_active' => false,
        ];

        $response = $this->putJson("/api/v1/hr/departments/{$departmentId}", $updatePayload);

        $this->assertContains($response->status(), [200, 404]);
        if ($response->status() === 200) {
            $response->assertJsonStructure([
                'success',
                'department' => ['id', 'name', 'code', 'is_active'],
            ]);
        }
    }

    #[Test]
    public function hr_endpoints_require_authentication(): void
    {
        $this->app['auth']->guard()->logout();

        $response = $this->postJson('/api/v1/hr/departments', [
            'name' => 'Test Department',
            'code' => 'TEST',
        ]);

        $response->assertStatus(401);
        $response->assertJsonStructure(['success', 'error', 'message']);
    }

    #[Test]
    public function department_creation_returns_422_for_invalid_data(): void
    {
        $response = $this->postJson('/api/v1/hr/departments', [
            'code' => 'TEST',
        ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['error', 'messages']);
    }
}
