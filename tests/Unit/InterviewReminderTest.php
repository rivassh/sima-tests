<?php

namespace Tests\Unit;

use App\Jobs\InterviewReminderJob;
use App\Models\Candidate;
use App\Models\Interview;
use App\Models\JobPost;
use App\Notifications\InterviewReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class InterviewReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_interview_model_casts_and_fillable(): void
    {
        $interview = new Interview;
        $this->assertContains('candidate_id', $interview->getFillable());
        $this->assertContains('job_post_id', $interview->getFillable());
        $this->assertContains('title', $interview->getFillable());
        $this->assertContains('status', $interview->getFillable());
        $this->assertContains('scheduled_at', $interview->getFillable());
        $this->assertContains('reminder_schedule', $interview->getFillable());
        $this->assertContains('reminders_enabled', $interview->getFillable());

        $this->assertArrayHasKey('scheduled_at', $interview->getCasts());
        $this->assertEquals('array', $interview->getCasts()['reminder_schedule']);
        $this->assertEquals('boolean', $interview->getCasts()['reminders_enabled']);
    }

    public function test_interview_status_constants(): void
    {
        $this->assertEquals('scheduled', Interview::STATUS_SCHEDULED);
        $this->assertEquals('completed', Interview::STATUS_COMPLETED);
        $this->assertEquals('cancelled', Interview::STATUS_CANCELLED);
        $this->assertEquals('no_show', Interview::STATUS_NO_SHOW);
    }

    public function test_interview_is_scheduled_and_upcoming(): void
    {
        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'test@example.com',
            'status' => Candidate::STATUS_APPLIED,
            'skills' => ['PHP'],
        ]);
        $jobPost = JobPost::create([
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'title' => 'Test Job',
            'company' => 'Test Co',
            'status' => 'active',
        ]);

        $interview = Interview::create([
            'candidate_id' => $candidate->id,
            'job_post_id' => $jobPost->id,
            'title' => 'Technical Interview',
            'status' => Interview::STATUS_SCHEDULED,
            'scheduled_at' => now()->addHour(),
            'duration_minutes' => 60,
            'reminders_enabled' => true,
        ]);

        $this->assertTrue($interview->isScheduled());
        $this->assertTrue($interview->isUpcoming());

        $interview->status = Interview::STATUS_COMPLETED;
        $this->assertFalse($interview->isScheduled());
        $this->assertFalse($interview->isUpcoming());

        $interview->status = Interview::STATUS_SCHEDULED;
        $interview->scheduled_at = now()->subHour();
        $this->assertTrue($interview->isScheduled());
        $this->assertFalse($interview->isUpcoming());
    }

    public function test_interview_reminder_schedule_getter_setter(): void
    {
        $interview = new Interview;

        $this->assertEquals([], $interview->getReminderSchedule());

        $schedule = [
            '2025-01-15 10:00:00' => '24h',
            '2025-01-15 10:45:00' => '15m',
        ];
        $interview->setReminderSchedule($schedule);
        $this->assertEquals($schedule, $interview->getReminderSchedule());
    }

    public function test_interview_reminder_attempts_increment(): void
    {
        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'test@example.com',
            'status' => Candidate::STATUS_APPLIED,
            'skills' => ['PHP'],
        ]);
        $jobPost = JobPost::create([
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'title' => 'Test Job',
            'company' => 'Test Co',
            'status' => 'active',
        ]);

        $interview = Interview::create([
            'candidate_id' => $candidate->id,
            'job_post_id' => $jobPost->id,
            'title' => 'Test Interview',
            'status' => Interview::STATUS_SCHEDULED,
            'scheduled_at' => now()->addHour(),
            'reminder_attempts' => 0,
        ]);

        $this->assertEquals(0, $interview->reminder_attempts);

        $interview->incrementReminderAttempts();
        $this->assertEquals(1, $interview->reminder_attempts);
        $this->assertNotNull($interview->last_reminder_sent_at);

        $interview->incrementReminderAttempts();
        $this->assertEquals(2, $interview->reminder_attempts);
    }

    public function test_interview_reminder_job_dispatches(): void
    {
        Queue::fake();

        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'test@example.com',
            'status' => Candidate::STATUS_APPLIED,
            'skills' => ['PHP'],
        ]);
        $jobPost = JobPost::create([
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'title' => 'Test Job',
            'company' => 'Test Co',
            'status' => 'active',
        ]);

        $interview = Interview::create([
            'candidate_id' => $candidate->id,
            'job_post_id' => $jobPost->id,
            'title' => 'Technical Interview',
            'status' => Interview::STATUS_SCHEDULED,
            'scheduled_at' => now()->addHour(),
            'reminders_enabled' => true,
            'reminder_schedule' => [
                now()->addMinutes(30)->toIso8601String() => '15m',
            ],
        ]);

        InterviewReminderJob::dispatch($interview->id, '15m');

        Queue::assertPushed(InterviewReminderJob::class, function ($job) use ($interview) {
            return $job->interviewId === $interview->id && $job->reminderType === '15m';
        });
    }

    public function test_interview_reminder_job_retry_config(): void
    {
        $job = new InterviewReminderJob(1, '1h');

        $this->assertEquals(3, $job->tries);
        $this->assertEquals(60, $job->backoff);
        $this->assertEquals(60, $job->timeout);
    }

    public function test_interview_reminder_notification_via_channels(): void
    {
        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'test@example.com',
            'status' => Candidate::STATUS_APPLIED,
            'skills' => ['PHP'],
        ]);
        $jobPost = JobPost::create([
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'title' => 'Test Job',
            'company' => 'Test Co',
            'status' => 'active',
        ]);

        $interview = Interview::create([
            'candidate_id' => $candidate->id,
            'job_post_id' => $jobPost->id,
            'title' => 'Test Interview',
            'status' => Interview::STATUS_SCHEDULED,
            'scheduled_at' => now()->addHour(),
        ]);

        $notification = new InterviewReminderNotification($interview, '1h');

        $this->assertEquals(['mail', 'database'], $notification->via($candidate));
    }

    public function test_schedule_interview_reminders_command_dry_run(): void
    {
        Queue::fake();
        Notification::fake();

        $candidate = Candidate::create([
            'id' => (string) Str::uuid(),
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'full_name' => 'Test Candidate',
            'first_name' => 'Test',
            'last_name' => 'Candidate',
            'email' => 'test@example.com',
            'status' => Candidate::STATUS_APPLIED,
            'skills' => ['PHP'],
        ]);
        $jobPost = JobPost::create([
            'external_id' => 'ext-'.Str::uuid(),
            'source' => 'test',
            'title' => 'Test Job',
            'company' => 'Test Co',
            'status' => 'active',
        ]);

        $interview = Interview::create([
            'candidate_id' => $candidate->id,
            'job_post_id' => $jobPost->id,
            'title' => 'Test Interview',
            'status' => Interview::STATUS_SCHEDULED,
            'scheduled_at' => now()->addMinutes(30),
            'reminders_enabled' => true,
            'reminder_schedule' => [
                now()->addMinutes(15)->toIso8601String() => '15m',
            ],
        ]);

        // Debug: check what's in the database
        $dbInterview = Interview::find($interview->id);
        $this->assertEquals('scheduled', $dbInterview->status);
        $this->assertEquals(1, count($dbInterview->getReminderSchedule()));

        $this->artisan('interviews:schedule-reminders --dry-run --window=60')
            ->expectsOutput('Found 1 upcoming interview(s) in the next 60 minutes.')
            ->expectsOutputToContain("Would schedule: Interview {$interview->id} - 15m")
            ->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    public function test_interview_reminder_job_handles_missing_interview(): void
    {
        Queue::fake();

        $job = new InterviewReminderJob(99999, '1h');

        $this->expectNotToPerformAssertions();
        // Job should handle missing interview gracefully without throwing
        $job->handle();

        Queue::assertNothingPushed();
    }
}
