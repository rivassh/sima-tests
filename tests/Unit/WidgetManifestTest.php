<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Chat\Contracts\CanonicalUiSchema;
use PHPUnit\Framework\TestCase;

class WidgetManifestTest extends TestCase
{
    public function test_manifest_entries_are_complete_and_unique(): void
    {
        $config = require __DIR__.'/../../config/widgets.php';
        $widgets = $config['widgets'];
        $this->assertNotEmpty($widgets);

        $names = array_column($widgets, 'name');
        $this->assertSame($names, array_unique($names), 'widget names must be unique');

        foreach ($widgets as $widget) {
            $this->assertNotEmpty($widget['name'] ?? null);
            $this->assertContains($widget['type'] ?? null, CanonicalUiSchema::TYPES, $widget['name']);
            $this->assertNotEmpty($widget['tool'] ?? null, $widget['name']);
            $this->assertContains('title', $widget['required_props'] ?? [], $widget['name']);
        }
    }

    public function test_e2e_flow_widgets_are_registered(): void
    {
        $config = require __DIR__.'/../../config/widgets.php';
        $names = array_column($config['widgets'], 'name');
        foreach (['candidate_table', 'screening_result', 'interview_confirmation'] as $expected) {
            $this->assertContains($expected, $names);
        }
    }
}
