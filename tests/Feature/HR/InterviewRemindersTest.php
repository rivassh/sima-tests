<?php

declare(strict_types=1);

namespace Tests\Feature\HR;

use App\Jobs\SendInterviewReminder;
use App\Models\Candidate;
use App\Models\Interview;
use App\Models\InterviewReminder;
use App\Models\User;
use App\Notifications\HR\InterviewReminderNotification;
use App\Services\Talent\Scheduling\InterviewReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use RuntimeException;
use Tests\TestCase;

class InterviewRemindersTest extends TestCase
{
    use MockeryPHPUnitIntegration;
    use RefreshDatabase;

    private function makeCandidate(array $overrides = []): Candidate
    {
        return Candidate::create(array_merge([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid()->toString(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'email' => 'candidate@example.com',
            'phone' => '0000000000',
            'location' => 'Tehran',
            'status' => 'applied',
            'skills' => ['PHP', 'Laravel'],
            'experience_years' => 5,
            'employment_type' => 'full_time',
            'education_level' => 'bachelor',
        ], $overrides));
    }

    private function makeInterview(array $overrides = []): Interview
    {
        return Interview::create(array_merge([
            'id' => (string) Str::uuid(),
            'candidate_id' => $this->makeCandidate()->id,
            'title' => 'Technical Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => now()->addMinutes(30),
            'duration_minutes' => 30,
            'location' => 'Tehran Office',
        ], $overrides));
    }

    public function test_command_queues_due_reminder_jobs_for_configured_offsets(): void
    {
        Queue::fake();
        config(['hr.interview_reminders.enabled' => true, 'hr.interview_reminders.offsets_minutes' => [60, 15]]);
        $due60 = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);
        $due15 = $this->makeInterview(['scheduled_at' => now()->addMinutes(10)]);
        $this->makeInterview(['scheduled_at' => now()->addDays(3)]);
        $this->makeInterview(['status' => 'cancelled', 'scheduled_at' => now()->addMinutes(10)]);

        $this->artisan('hr:send-interview-reminders')->assertExitCode(0);

        // +30m interview is due at 60 only; +10m interview is due at both 60 and 15.
        Queue::assertPushedTimes(SendInterviewReminder::class, 3);
        Queue::assertPushed(SendInterviewReminder::class, fn ($job) => $job->interviewId === $due60->id && $job->offsetMinutes === 60);
        Queue::assertPushed(SendInterviewReminder::class, fn ($job) => $job->interviewId === $due15->id && $job->offsetMinutes === 15);
    }

    public function test_command_offset_option_narrows_to_single_offset(): void
    {
        Queue::fake();
        $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $this->artisan('hr:send-interview-reminders', ['--offset' => 15])->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_command_rejects_non_positive_offset(): void
    {
        $this->artisan('hr:send-interview-reminders', ['--offset' => 0])
            ->assertExitCode(\Illuminate\Console\Command::INVALID);
    }

    public function test_command_does_nothing_when_reminders_disabled(): void
    {
        Queue::fake();
        config(['hr.interview_reminders.enabled' => false]);
        $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $this->artisan('hr:send-interview-reminders')->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_command_sync_sends_reminders_without_queue(): void
    {
        Notification::fake();
        $interview = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $this->artisan('hr:send-interview-reminders', ['--offset' => 60, '--sync' => true])->assertExitCode(0);

        Notification::assertSentTo($interview->candidate, InterviewReminderNotification::class);
        $this->assertDatabaseHas('interview_reminders', [
            'interview_id' => $interview->id,
            'offset_minutes' => 60,
        ]);
    }

    public function test_job_sends_reminder_and_retries_on_error(): void
    {
        Notification::fake();
        $interview = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $job = new SendInterviewReminder($interview->id, 60);
        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300, 900], $job->backoff());

        $job->handle();

        Notification::assertSentTo($interview->candidate, InterviewReminderNotification::class);
        $this->assertDatabaseHas('interview_reminders', ['interview_id' => $interview->id, 'offset_minutes' => 60]);
    }

    public function test_job_propagates_service_failure_so_queue_can_retry(): void
    {
        $interview = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $mock = \Mockery::mock(InterviewReminderService::class);
        $mock->shouldReceive('sendReminder')->once()->andThrow(new RuntimeException('SMTP down'));
        $this->app->instance(InterviewReminderService::class, $mock);

        $this->expectException(RuntimeException::class);
        (new SendInterviewReminder($interview->id, 60))->handle();
    }

    public function test_job_handle_is_noop_for_missing_interview(): void
    {
        Notification::fake();
        $job = new SendInterviewReminder((string) Str::uuid(), 60);

        $job->handle();

        Notification::assertNothingSent();
        $this->assertSame(0, InterviewReminder::count());
    }

    public function test_reminders_endpoint_queues_jobs_for_offset(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create());
        $interview = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $response = $this->getJson('/api/v1/hr/interviews/reminders/60');

        $response->assertOk();
        $response->assertJsonPath('data.offset_minutes', 60);
        $response->assertJsonPath('data.dispatched', 1);
        Queue::assertPushed(SendInterviewReminder::class, fn ($job) => $job->interviewId === $interview->id && $job->offsetMinutes === 60);
    }

    public function test_reminders_endpoint_rejects_non_positive_offset(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/v1/hr/interviews/reminders/0')->assertStatus(422);
    }

    public function test_notification_to_mail_contains_template_fields_and_ics_attachment(): void
    {
        $interviewer = User::factory()->create(['name' => 'Sara Interviewer']);
        $interview = $this->makeInterview([
            'interviewer_id' => $interviewer->id,
            'timezone' => 'Asia/Tehran',
            'scheduled_at' => now()->addMinutes(60),
            'video_link' => 'https://meet.example.com/abc',
        ]);
        $interview->load(['candidate', 'interviewer']);

        $notification = new InterviewReminderNotification($interview, 60);
        $mail = $notification->toMail($interview->candidate);

        $this->assertStringContainsString('Technical Interview', $mail->subject);
        $lines = implode("\n", array_merge($mail->introLines, $mail->outroLines));
        $this->assertStringContainsString('Tehran Office', $lines);
        $this->assertStringContainsString('https://meet.example.com/abc', $lines);
        $this->assertNotEmpty($mail->rawAttachments);
        $this->assertSame('interview-'.$interview->id.'.ics', $mail->rawAttachments[0]['name']);
        $this->assertStringContainsString('BEGIN:VEVENT', $mail->rawAttachments[0]['data']);
    }

    public function test_notification_to_array_payload_for_database_channel(): void
    {
        $interview = $this->makeInterview(['scheduled_at' => now()->addHour()]);
        $interview->load(['candidate', 'interviewer']);

        $notification = new InterviewReminderNotification($interview, 60);
        $payload = $notification->toArray($interview->candidate);

        $this->assertSame('interview_reminder', $payload['type']);
        $this->assertSame($interview->id, $payload['interview_id']);
        $this->assertSame(60, $payload['offset_minutes']);
        $this->assertSame('Technical Interview', $payload['title']);
        $this->assertNotEmpty($payload['scheduled_at']);
    }

    public function test_notification_via_respects_configured_channels(): void
    {
        $interview = $this->makeInterview();
        $notification = new InterviewReminderNotification($interview, 60);

        config(['hr.interview_reminders.channels' => ['mail']]);
        $this->assertSame(['mail'], $notification->via($interview->candidate));

        config(['hr.interview_reminders.channels' => 'database,mail,sms']);
        $this->assertSame(['database', 'mail'], $notification->via($interview->candidate));
    }
}
