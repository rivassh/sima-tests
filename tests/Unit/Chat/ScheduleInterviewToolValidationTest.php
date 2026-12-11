<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Tools\ScheduleInterviewTool;
use PHPUnit\Framework\TestCase;

class ScheduleInterviewToolValidationTest extends TestCase
{
    private function future(): string
    {
        return (new \DateTimeImmutable('+1 day'))->format(DATE_ATOM);
    }

    public function test_missing_candidate_id_is_rejected(): void
    {
        $tool = new ScheduleInterviewTool;
        $result = $tool(['proposed_at' => $this->future()]);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('candidate_id', $result['error']);
    }

    public function test_invalid_datetime_is_rejected(): void
    {
        $tool = new ScheduleInterviewTool;
        $result = $tool(['candidate_id' => 'x', 'proposed_at' => 'not-a-date']);
        $this->assertFalse($result['success']);
    }

    public function test_past_datetime_is_rejected(): void
    {
        $tool = new ScheduleInterviewTool;
        $result = $tool(['candidate_id' => 'x', 'proposed_at' => '2000-01-01T00:00:00+00:00']);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('future', $result['error']);
    }

    public function test_duration_out_of_range_is_rejected(): void
    {
        $tool = new ScheduleInterviewTool;
        $result = $tool(['candidate_id' => 'x', 'proposed_at' => $this->future(), 'duration_minutes' => 5]);
        $this->assertFalse($result['success']);
    }

    public function test_invalid_mode_is_rejected(): void
    {
        $tool = new ScheduleInterviewTool;
        $result = $tool(['candidate_id' => 'x', 'proposed_at' => $this->future(), 'mode' => 'carrier_pigeon']);
        $this->assertFalse($result['success']);
    }
}
