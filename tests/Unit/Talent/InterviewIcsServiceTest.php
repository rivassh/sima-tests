<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Models\Candidate;
use App\Models\Interview;
use App\Models\User;
use App\Services\Talent\Scheduling\InterviewIcsService;
use App\Services\Talent\Scheduling\InterviewScheduler;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * task-wbs-030: ICS invite generation (RFC 5545).
 */
class InterviewIcsServiceTest extends TestCase
{
    use RefreshDatabase;
    private InterviewIcsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(InterviewIcsService::class);
    }

    private function makeInterview(array $attrs = [], ?Candidate $candidate = null, ?User $interviewer = null): Interview
    {
        $interview = new Interview(array_merge([
            'id' => (string) Str::uuid(),
            'title' => 'Technical Interview',
            'type' => 'video',
            'status' => 'scheduled',
            'scheduled_at' => Carbon::parse('2026-12-20 10:00:00'),
            'duration_minutes' => 45,
            'description' => 'Bring portfolio',
            'location' => 'Tehran Office',
        ], $attrs));

        if ($candidate !== null) {
            $interview->setRelation('candidate', $candidate);
        }
        if ($interviewer !== null) {
            $interview->setRelation('interviewer', $interviewer);
        }

        return $interview;
    }

    private function makeCandidate(array $attrs = []): Candidate
    {
        return new Candidate(array_merge([
            'id' => (string) Str::uuid(),
            'full_name' => 'Ali Reza',
            'email' => 'ali@example.com',
        ], $attrs));
    }

    private function makeInterviewer(array $attrs = []): User
    {
        return new User(array_merge([
            'name' => 'Sara Manager',
            'email' => 'sara@example.com',
        ], $attrs));
    }

    private function unfold(string $ics): string
    {
        return str_replace("\r\n ", '', $ics);
    }

    public function test_generate_structure_and_crlf(): void
    {
        $ics = $this->service->generate($this->makeInterview([], $this->makeCandidate(), $this->makeInterviewer()));

        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString("\r\nVERSION:2.0\r\n", $ics);
        $this->assertStringContainsString('PRODID:' . InterviewIcsService::PROD_ID, $ics);
        $this->assertStringContainsString("\r\nBEGIN:VEVENT\r\n", $ics);
        $this->assertStringContainsString("\r\nEND:VEVENT\r\n", $ics);
        $this->assertStringContainsString("\r\nBEGIN:VALARM\r\n", $ics);
        $this->assertStringContainsString("\r\nTRIGGER:-PT15M\r\n", $ics);

        // Every line ending is CRLF (no bare LF from unescaped newlines).
        $this->assertSame(substr_count($ics, "\n"), substr_count($ics, "\r\n"));
        $this->assertSame(substr_count($ics, "\n"), substr_count($ics, "\r"));
    }

    public function test_generate_uid_timestamps_and_duration_fallback(): void
    {
        $interview = $this->makeInterview([], $this->makeCandidate(), $this->makeInterviewer());
        $ics = $this->unfold($this->service->generate($interview));

        $this->assertStringContainsString('UID:' . $interview->id . '@sima.local', $ics);
        $this->assertMatchesRegularExpression('/DTSTAMP:\d{8}T\d{6}Z/', $ics);

        $expectedStart = Carbon::parse($interview->scheduled_at)->utc();
        $this->assertStringContainsString('DTSTART:' . $expectedStart->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString(
            'DTEND:' . $expectedStart->copy()->addMinutes(45)->format('Ymd\THis\Z'),
            $ics,
        );
    }

    public function test_generate_ends_at_takes_precedence_over_duration(): void
    {
        $endsAt = Carbon::parse('2026-12-20 12:30:00');
        $interview = $this->makeInterview(['ends_at' => $endsAt], $this->makeCandidate(), $this->makeInterviewer());

        $ics = $this->unfold($this->service->generate($interview));

        $this->assertStringContainsString(
            'DTEND:' . $endsAt->copy()->utc()->format('Ymd\THis\Z'),
            $ics,
        );
    }

    public function test_generate_escapes_text_and_normalizes_cr(): void
    {
        $interview = $this->makeInterview([
            'title' => "A, B; C\\D\nE\r\nF\rG",
        ], $this->makeCandidate(), $this->makeInterviewer());

        $ics = $this->unfold($this->service->generate($interview));

        $this->assertStringContainsString('SUMMARY:A\\, B\\; C\\\\D\\nE\\nF\\nG', $ics);
    }

    public function test_generate_folds_long_lines_without_splitting_utf8(): void
    {
        $title = str_repeat('مصاحبه فنی با کاندیدا برای موقعیت شغلی ', 6);
        $interview = $this->makeInterview(['title' => $title], $this->makeCandidate(), $this->makeInterviewer());

        $ics = $this->service->generate($interview);

        foreach (explode("\r\n", $ics) as $physicalLine) {
            $this->assertLessThanOrEqual(75, strlen($physicalLine), "Line exceeds 75 octets: {$physicalLine}");
        }

        $this->assertStringContainsString('SUMMARY:' . $title, $this->unfold($ics));
    }

    public function test_generate_organizer_attendee_and_cn_quoting(): void
    {
        $candidate = $this->makeCandidate(['full_name' => 'Ali: Reza']);
        $interviewer = $this->makeInterviewer(['name' => 'Sara, Manager', 'email' => 'sara@example.com']);

        $ics = $this->unfold($this->service->generate($this->makeInterview([], $candidate, $interviewer)));

        $this->assertStringContainsString('ORGANIZER;CN=Sara\\, Manager:mailto:sara@example.com', $ics);
        $this->assertStringContainsString('ATTENDEE;CN="Ali: Reza";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:ali@example.com', $ics);
    }

    public function test_generate_omits_empty_description_and_location(): void
    {
        $interview = $this->makeInterview([
            'description' => null,
            'location' => null,
            'video_link' => null,
        ], $this->makeCandidate(), $this->makeInterviewer());

        $ics = $this->unfold($this->service->generate($interview));

        $this->assertStringNotContainsString("\r\nDESCRIPTION:\r\n", $ics);
        $this->assertStringNotContainsString("\r\nLOCATION:", $ics);
        // VALARM still carries its own DESCRIPTION.
        $this->assertStringContainsString('DESCRIPTION:Reminder: Technical Interview', $ics);
    }

    public function test_generate_location_falls_back_to_video_link(): void
    {
        $interview = $this->makeInterview([
            'location' => null,
            'video_link' => 'https://meet.example.com/abc',
        ], $this->makeCandidate(), $this->makeInterviewer());

        $ics = $this->unfold($this->service->generate($interview));

        $this->assertStringContainsString('LOCATION:https://meet.example.com/abc', $ics);
    }

    public function test_generate_without_candidate_or_interviewer_or_duration(): void
    {
        $interview = $this->makeInterview([
            'duration_minutes' => null,
            'candidate_id' => null,
            'interviewer_id' => null,
        ]);

        $ics = $this->unfold($this->service->generate($interview));

        $this->assertStringContainsString('ORGANIZER;CN=Sima HR:mailto:noreply@sima.local', $ics);
        $this->assertStringContainsString('ATTENDEE;CN=Candidate;', $ics);
        $this->assertStringContainsString(':mailto:noreply@sima.local', $ics);

        $expectedEnd = Carbon::parse($interview->scheduled_at)->utc()
            ->addMinutes(InterviewScheduler::SLOT_DURATION_MINUTES);
        $this->assertStringContainsString('DTEND:' . $expectedEnd->format('Ymd\THis\Z'), $ics);
    }

    public function test_filename(): void
    {
        $interview = $this->makeInterview();

        $this->assertSame('interview-' . $interview->id . '.ics', $this->service->filename($interview));
    }
}
