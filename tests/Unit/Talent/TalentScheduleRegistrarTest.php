<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Console\Scheduling\TalentScheduleRegistrar;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class TalentScheduleRegistrarTest extends TestCase
{
    use RefreshDatabase;
    public function testRegistersTheTalentIngestCommand(): void
    {
        $schedule = new Schedule();

        TalentScheduleRegistrar::register($schedule);

        $commands = array_map(
            static fn ($event) => $event->command,
            $schedule->events()
        );

        $found = false;
        foreach ($commands as $command) {
            if (str_contains($command, 'talent:ingest')) {
                $found = true;
                break;
            }
        }

        $this->assertTrue($found, 'talent:ingest should be registered in the schedule');
    }
}