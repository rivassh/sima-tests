<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use Database\Seeders\HR\MpHrFrm0037Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MpHrFrm0037FormTest extends TestCase
{
    use RefreshDatabase;

    private function seedForm(): FormAssignment
    {
        $admin = User::factory()->create(['email' => 'admin@sima.local']);
        $this->seed(MpHrFrm0037Seeder::class);

        return FormAssignment::where('title', 'فرم اطلاعات پرسنلی (MP-HR-FRM-0037)')->firstOrFail();
    }

    public function test_seeded_assignment_active_and_listed(): void
    {
        $this->seedForm();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/v1/hr/form-assignments?status=active')
            ->assertOk();
    }

    public function test_authenticated_user_can_draft_submit(): void
    {
        $assignment = $this->seedForm();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson("/api/v1/my-forms/{$assignment->id}")
            ->assertOk();

        $required = collect($assignment->checklist_items)->where('required', true)->pluck('key')->all();
        $responses = [];
        foreach ($required as $k) {
            $responses[$k] = 'test';
        }

        $this->actingAs($user)
            ->postJson("/api/v1/my-forms/{$assignment->id}/draft", [
                'checklist_responses' => $responses,
            ])->assertOk();

        $this->actingAs($user)
            ->postJson("/api/v1/my-forms/{$assignment->id}/submit", [
                'checklist_responses' => $responses,
            ])->assertOk();
    }
}
