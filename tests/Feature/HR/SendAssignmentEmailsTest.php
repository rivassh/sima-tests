<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Jobs\SendAssignmentEmails;
use App\Models\User;
use App\Modules\HR\Models\FormAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendAssignmentEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function makeAssignment(array $overrides = []): FormAssignment
    {
        return FormAssignment::create(array_merge([
            'title' => 'درخواست تستی ارسال ایمیل',
            'type' => FormAssignment::TYPE_CHECKLIST,
            'checklist_items' => [],
            'status' => FormAssignment::STATUS_ACTIVE,
            'created_by' => User::factory()->create()->id,
            'assigned_to_type' => FormAssignment::ASSIGNEE_USER,
            'assigned_to_ids' => [],
        ], $overrides));
    }

    public function test_job_marks_email_sent_at_for_active_assignment_with_recipient(): void
    {
        Mail::fake();
        Notification::fake();

        $user = User::factory()->create();
        $assignment = $this->makeAssignment([
            'assigned_to_ids' => [$user->id],
        ]);

        $job = new SendAssignmentEmails($assignment->id);
        $job->handle();

        $this->assertNotNull($assignment->refresh()->email_sent_at);
    }

    public function test_job_does_not_resend_already_sent_assignment(): void
    {
        Mail::fake();
        Notification::fake();

        $user = User::factory()->create();
        $assignment = $this->makeAssignment([
            'assigned_to_ids' => [$user->id],
            'email_sent_at' => now(),
        ]);

        $job = new SendAssignmentEmails($assignment->id);
        $job->handle();

        Notification::assertNothingSent();
        $this->assertNotNull($assignment->refresh()->email_sent_at);
    }

    public function test_job_marks_email_sent_at_for_assignment_without_recipients(): void
    {
        Mail::fake();
        Notification::fake();

        $assignment = $this->makeAssignment([
            'assigned_to_ids' => [],
        ]);

        $job = new SendAssignmentEmails($assignment->id);
        $job->handle();

        Notification::assertNothingSent();
        $this->assertNotNull($assignment->refresh()->email_sent_at);
    }

    public function test_job_only_processes_active_assignments(): void
    {
        Mail::fake();
        Notification::fake();

        User::factory()->create();
        $this->makeAssignment([
            'status' => FormAssignment::STATUS_ARCHIVED,
        ]);

        $job = new SendAssignmentEmails;
        $job->handle();

        Notification::assertNothingSent();
    }

    public function test_job_processes_all_pending_assignments(): void
    {
        Mail::fake();
        Notification::fake();

        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $this->makeAssignment(['assigned_to_ids' => [$user1->id]]);
        $this->makeAssignment(['assigned_to_ids' => [$user2->id]]);

        $job = new SendAssignmentEmails;
        $job->handle();

        $this->assertSame(0, FormAssignment::whereNull('email_sent_at')->count());
    }
}
