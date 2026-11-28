<?php
declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormAssignmentSendVerifyPhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_then_verify_phone_works(): void
    {
        $admin = User::factory()->create();
        $recipient = User::factory()->create(['phone_number' => '+989107870867']);

        $assignment = FormAssignment::create([
            'title' => 'Form',
            'type' => FormAssignment::TYPE_CHECKLIST,
            'checklist_items' => [],
            'created_by' => $admin->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [$admin->id],
            'status' => FormAssignment::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)->postJson("/api/v1/hr/form-assignments/{$assignment->id}/send", [
            'user_id' => $recipient->id,
        ])->assertOk();

        $this->postJson("/api/v1/my-forms/{$assignment->id}/verify-phone", [
            'phone' => '09107870867',
        ])->assertOk()->assertJson(['success' => true]);
    }
}
