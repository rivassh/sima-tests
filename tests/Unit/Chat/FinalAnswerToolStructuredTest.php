<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Contracts\StructuredResponse;
use App\Modules\Chat\Tools\FinalAnswerTool;
use PHPUnit\Framework\TestCase;

class FinalAnswerToolStructuredTest extends TestCase
{
    public function test_invoke_derives_contract_payload_from_markdown(): void
    {
        $result = (new FinalAnswerTool)([
            'final_answer' => "Executive intro.\n\n## Skills\n\n- FEA\n- CNC\n\n## Experience\n\nFive years.",
            'sources' => [['collection' => 'jobvision-chat', 'chunks' => 2]],
            'links' => [['url' => '/chat/jobs/1', 'internal' => true, 'label' => 'Job 1']],
        ]);

        $this->assertTrue($result['success']);
        $this->assertSame('Executive intro.', $result['summary']);
        $this->assertSame(['Skills', 'Experience'], array_column($result['sections'], 'title'));
        $this->assertSame(['FEA', 'CNC'], $result['sections'][0]['items']);
        $this->assertSame([], StructuredResponse::validate($result));
    }

    public function test_invoke_prefers_explicit_summary_and_sections(): void
    {
        $result = (new FinalAnswerTool)([
            'final_answer' => "## Ignored\n\nbody",
            'summary' => 'Explicit summary',
            'sections' => [['title' => 'Provided', 'content' => 'body', 'items' => []]],
        ]);

        $this->assertSame('Explicit summary', $result['summary']);
        $this->assertSame('Provided', $result['sections'][0]['title']);
        $this->assertSame([], StructuredResponse::validate($result));
    }

    public function test_invoke_emits_a_contract_valid_payload_even_for_plain_text(): void
    {
        $result = (new FinalAnswerTool)(['final_answer' => 'Plain answer without headings.']);

        $this->assertSame('Plain answer without headings.', $result['summary']);
        $this->assertSame([], $result['sections']);
        $this->assertSame([], StructuredResponse::validate($result));
    }
}
