<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class RetentionConfigTest extends TestCase
{
    public function test_retention_config_defines_all_data_areas(): void
    {
        $config = require __DIR__.'/../../config/retention.php';

        foreach (['candidates', 'screening_results', 'chat_history', 'documents', 'consent'] as $area) {
            $this->assertArrayHasKey($area, $config, $area);
        }
        $this->assertGreaterThan(0, $config['candidates']['archived_days']);
        $this->assertGreaterThan(0, $config['candidates']['raw_profile_days']);
        $this->assertArrayHasKey('days', $config['documents']);
    }
}
