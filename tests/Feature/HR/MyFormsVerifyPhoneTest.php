<?php
declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use App\Modules\HR\Models\FormSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyFormsVerifyPhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_phone_accepts_assigned_user(): void
    {
        $user = User::factory()->create(['phone_number' => '989107870867']);

        $assignment = FormAssignment::create([
            'title' => 'Form',
            'type' => FormAssignment::TYPE_CHECKLIST,
            'checklist_items' => [],
            'created_by' => $user->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$user->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        $response = $this->postJson("/api/v1/my-forms/{$assignment->id}/verify-phone", [
            'phone' => '09107870867',
        ]);

        $response->assertOk()->assertJson(['success' => true]);
    }
}
