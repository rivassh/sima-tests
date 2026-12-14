<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class GenerativeUiWidgetTest extends TestCase
{
    // Note (task-wbs-042 merge): public/chat.html tests from ses_b9b94cfc's original
    // version were dropped — that file was deleted upstream on develop (56b55a3
    // "repair screening"); frontend widget rendering lives in chat.blade.php only.
    public function test_chat_blade_contains_widget_rendering_functions(): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $chatBladePath = $projectRoot.'/resources/views/chat.blade.php';
        $contents = file_get_contents($chatBladePath);

        $this->assertIsString($contents);

        // Check for renderDynamicUiWidget function
        $this->assertStringContainsString('renderDynamicUiWidget', $contents);

        // Check for handling of all 5 base widget types
        $widgetTypes = ['card', 'table', 'form', 'layout', 'chart'];
        foreach ($widgetTypes as $type) {
            $this->assertStringContainsString($type, $contents, "Missing widget type: {$type}");
        }
    }

    public function test_chat_blade_uses_design_tokens_for_widgets(): void
    {
        $projectRoot = dirname(__DIR__, 2);
        $chatBladePath = $projectRoot.'/resources/views/chat.blade.php';
        $contents = file_get_contents($chatBladePath);

        $this->assertIsString($contents);

        // Check for design token usage (CSS variables)
        $this->assertStringContainsString('--sima-', $contents);
    }

}
