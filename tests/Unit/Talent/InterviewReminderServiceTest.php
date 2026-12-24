<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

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

class InterviewReminderServiceTest extends TestCase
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
        ], $overrides));
    }

    public function test_configured_offsets_default_to_24h_1h_15m(): void
    {
        $service = app(InterviewReminderService::class);

        $this->assertSame([1440, 60, 15], $service->offsets());
    }

    public function test_configured_offsets_parse_csv_string_and_drop_invalid_values(): void
    {
        config(['hr.interview_reminders.offsets_minutes' => '60, 1440,60,0,-5,abc,15']);
        $service = app(InterviewReminderService::class);

        $this->assertSame([1440, 60, 15], $service->offsets());
    }

    public function test_configured_offsets_fall_back_to_defaults_when_empty(): void
    {
        config(['hr.interview_reminders.offsets_minutes' => []]);
        $service = app(InterviewReminderService::class);

        $this->assertSame([1440, 60, 15], $service->offsets());
    }

    public function test_due_for_reminder_uses_catch_up_window_not_exact_tick(): void
    {
        $service = app(InterviewReminderService::class);
        $in30Minutes = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        // Scheduler ticks are coarse (5 min) and may be delayed: an interview
        // 30 minutes away is due for the 60-minute reminder but not the 15.
        $this->assertContains($in30Minutes->id, $service->dueForReminder(60)->pluck('id')->all());
        $this->assertNotContains($in30Minutes->id, $service->dueForReminder(15)->pluck('id')->all());
    }

    public function test_due_for_reminder_excludes_past_cancelled_and_already_sent(): void
    {
        $service = app(InterviewReminderService::class);
        $past = $this->makeInterview(['scheduled_at' => now()->subMinutes(10)]);
        $cancelled = $this->makeInterview(['status' => 'cancelled', 'scheduled_at' => now()->addMinutes(30)]);
        $alreadySent = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);
        InterviewReminder::create([
            'interview_id' => $alreadySent->id,
            'offset_minutes' => 60,
            'sent_at' => now(),
        ]);

        $dueIds = $service->dueForReminder(60)->pluck('id')->all();

        $this->assertNotContains($past->id, $dueIds);
        $this->assertNotContains($cancelled->id, $dueIds);
        $this->assertNotContains($alreadySent->id, $dueIds);
        // A different offset row does not suppress due-ness for this offset:
        // $past-with-row case is covered by $alreadySent being absent above,
        // while a fresh interview 10 minutes out is due at the 15 offset.
        $fresh = $this->makeInterview(['scheduled_at' => now()->addMinutes(10)]);
        $this->assertContains($fresh->id, $service->dueForReminder(15)->pluck('id')->all());
    }

    public function test_send_reminder_notifies_candidate_and_interviewer_and_records_row(): void
    {
        Notification::fake();
        $service = app(InterviewReminderService::class);
        $interviewer = User::factory()->create();
        $interview = $this->makeInterview(['interviewer_id' => $interviewer->id]);

        $this->assertTrue($service->sendReminder($interview, 60));

        Notification::assertSentTo($interview->candidate, InterviewReminderNotification::class);
        Notification::assertSentTo($interviewer, InterviewReminderNotification::class);
        $this->assertDatabaseHas('interview_reminders', [
            'interview_id' => $interview->id,
            'offset_minutes' => 60,
        ]);
    }

    public function test_send_reminder_is_idempotent_for_same_offset(): void
    {
        Notification::fake();
        $service = app(InterviewReminderService::class);
        $interview = $this->makeInterview();

        $this->assertTrue($service->sendReminder($interview, 60));
        $this->assertFalse($service->sendReminder($interview, 60));

        Notification::assertSentToTimes($interview->candidate, InterviewReminderNotification::class, 1);
        $this->assertSame(1, InterviewReminder::where('interview_id', $interview->id)->count());
        // A different offset is a separate reminder.
        $this->assertTrue($service->sendReminder($interview, 15));
        $this->assertSame(2, InterviewReminder::where('interview_id', $interview->id)->count());
    }

    public function test_send_reminder_propagates_delivery_failure_and_writes_no_row(): void
    {
        $service = app(InterviewReminderService::class);
        $interview = $this->makeInterview();

        $mock = \Mockery::mock();
        $mock->shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP down'));
        Notification::swap($mock);

        try {
            $service->sendReminder($interview, 60);
            $this->fail('Expected delivery failure to bubble up for queue retry.');
        } catch (RuntimeException $e) {
            $this->assertSame('SMTP down', $e->getMessage());
        }

        $this->assertDatabaseMissing('interview_reminders', ['interview_id' => $interview->id]);
    }

    public function test_send_all_due_continues_after_a_single_failure(): void
    {
        $service = app(InterviewReminderService::class);
        $first = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);
        $second = $this->makeInterview(['scheduled_at' => now()->addMinutes(40)]);

        $calls = 0;
        $mock = \Mockery::mock();
        $mock->shouldReceive('send')->twice()->andReturnUsing(function () use (&$calls) {
            $calls++;
            if ($calls === 1) {
                throw new RuntimeException('SMTP down');
            }
        });
        Notification::swap($mock);

        $this->assertSame(1, $service->sendAllDue(60));
        $this->assertDatabaseMissing('interview_reminders', ['interview_id' => $first->id]);
        $this->assertDatabaseHas('interview_reminders', ['interview_id' => $second->id]);
    }

    public function test_send_reminder_returns_false_for_past_or_cancelled_interview(): void
    {
        Notification::fake();
        $service = app(InterviewReminderService::class);
        $past = $this->makeInterview(['scheduled_at' => now()->subMinutes(5)]);
        $cancelled = $this->makeInterview(['status' => 'cancelled', 'scheduled_at' => now()->addMinutes(30)]);

        $this->assertFalse($service->sendReminder($past, 60));
        $this->assertFalse($service->sendReminder($cancelled, 60));
        Notification::assertNothingSent();
        $this->assertSame(0, InterviewReminder::count());
    }

    public function test_send_reminder_rejects_non_positive_offset(): void
    {
        $service = app(InterviewReminderService::class);

        $this->expectException(\InvalidArgumentException::class);
        $service->sendReminder($this->makeInterview(), 0);
    }

    public function test_queue_due_reminders_pushes_one_job_per_due_offset(): void
    {
        Queue::fake();
        config(['hr.interview_reminders.offsets_minutes' => [60, 15]]);
        $service = app(InterviewReminderService::class);
        $interview = $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $this->assertSame(1, $service->queueDueReminders());

        Queue::assertPushedTimes(SendInterviewReminder::class, 1);
        Queue::assertPushed(SendInterviewReminder::class, fn ($job) => $job->interviewId === $interview->id && $job->offsetMinutes === 60);
    }

    public function test_queue_due_reminders_dispatches_nothing_when_disabled(): void
    {
        Queue::fake();
        config(['hr.interview_reminders.enabled' => false]);
        $service = app(InterviewReminderService::class);
        $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $this->assertSame(0, $service->queueDueReminders());
        Queue::assertNothingPushed();
    }

    public function test_queue_due_reminders_for_single_offset(): void
    {
        Queue::fake();
        $service = app(InterviewReminderService::class);
        $this->makeInterview(['scheduled_at' => now()->addMinutes(30)]);

        $this->assertSame(0, $service->queueDueReminders(15));
        $this->assertSame(1, $service->queueDueReminders(60));
        Queue::assertPushedTimes(SendInterviewReminder::class, 1);
    }
}
