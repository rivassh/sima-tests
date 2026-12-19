<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DesignTokensTest extends TestCase
{
    public function test_app_css_defines_color_tokens(): void
    {
        $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');
        foreach (['--color-primary', '--color-success', '--color-warning', '--color-danger', '--color-border'] as $token) {
            $this->assertStringContainsString($token, $css, $token);
        }
    }

    public function test_chat_and_dashboard_blades_have_no_hardcoded_hex(): void
    {
        foreach (['chat.blade.php', 'dashboard.blade.php'] as $file) {
            $content = (string) file_get_contents(__DIR__.'/../../resources/views/'.$file);
            $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $content, $file);
        }
    }
}
