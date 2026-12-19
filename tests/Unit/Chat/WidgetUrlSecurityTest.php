<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Contracts\CanonicalUiSchema;
use App\Modules\Chat\UI\Widgets\FormWidget;
use PHPUnit\Framework\TestCase;

/**
 * task-wbs-071: widget URL / action security.
 *
 * Widget nodes are built from tool/LLM payloads and rendered in
 * chat.blade.php. Dangerous URL schemes (javascript:, data:, vbscript:)
 * in `action` / action `target` props, and unsafe href interpolation in
 * the frontend link renderer, are XSS vectors. Positive controls assert
 * the existing escaping/sanitisation that does work.
 */
class WidgetUrlSecurityTest extends TestCase
{
    private function chatBlade(): string
    {
        $contents = file_get_contents(dirname(__DIR__, 3).'/resources/views/chat.blade.php');
        $this->assertIsString($contents);

        return $contents;
    }

    public function test_javascript_scheme_in_widget_action_is_rejected(): void
    {
        $node = CanonicalUiSchema::build([
            'component' => 'form',
            'title' => 'Apply',
            'action' => 'javascript:alert(1)',
        ]);

        $errors = CanonicalUiSchema::validate($node);

        $this->assertNotSame([], $errors, 'javascript: widget action must fail validation');
        $this->assertStringContainsString('action', implode('; ', $errors));
    }

    public function test_data_scheme_in_widget_action_is_rejected(): void
    {
        $node = CanonicalUiSchema::build([
            'component' => 'card',
            'title' => 'Profile',
            'action' => 'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
        ]);

        $this->assertNotSame([], CanonicalUiSchema::validate($node));
    }

    public function test_javascript_scheme_in_action_target_is_rejected(): void
    {
        $node = CanonicalUiSchema::build(
            ['component' => 'card', 'title' => 'Candidate'],
            [],
            [['name' => 'open', 'target' => 'javascript:alert(1)']],
        );

        $errors = CanonicalUiSchema::validate($node);

        $this->assertNotSame([], $errors, 'javascript: action target must fail validation');
    }

    public function test_internal_and_https_widget_actions_are_accepted(): void
    {
        foreach (['/hr/candidates', 'https://example.com/apply', 'candidates'] as $action) {
            $node = CanonicalUiSchema::build([
                'component' => 'form',
                'title' => 'Apply',
                'action' => $action,
            ]);

            $this->assertSame([], CanonicalUiSchema::validate($node), $action);
        }
    }

    public function test_form_widget_with_javascript_action_is_rejected_at_render(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new FormWidget)->render([
            'title' => 'Requirements',
            'fields' => [['key' => 'skills', 'type' => 'textarea']],
            'action' => 'javascript:alert(1)',
        ]);
    }

    public function test_frontend_link_renderer_rejects_dangerous_schemes(): void
    {
        $blade = $this->chatBlade();

        // renderLinksBlock must scheme-allowlist interpolated hrefs
        // (javascript:/data:/vbscript:), not merely HTML-escape them.
        // assertTrue(str_contains(...)) keeps failure output small
        // (assertStringContainsString would dump the whole blade).
        $this->assertTrue(
            str_contains($blade, 'javascript:'),
            'missing javascript: scheme guard in link renderer'
        );
        $this->assertFalse(
            str_contains($blade, '<a href="${url}">'),
            'unguarded href interpolation in renderLinksBlock'
        );
    }

    public function test_frontend_widget_rendering_escapes_title_and_action(): void
    {
        $blade = $this->chatBlade();

        $this->assertStringContainsString('esc(String(title))', $blade);
        $this->assertStringContainsString('esc(String(action))', $blade);
    }

    public function test_frontend_external_links_open_with_noopener(): void
    {
        $blade = $this->chatBlade();

        $this->assertStringContainsString('noopener noreferrer', $blade);
    }

    public function test_frontend_markdown_is_sanitised_with_dompurify(): void
    {
        $blade = $this->chatBlade();

        $this->assertStringContainsString('DOMPurify.sanitize', $blade);
    }
}
