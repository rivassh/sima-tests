<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Contracts\StructuredResponse;
use App\Modules\Chat\Tools\FinalAnswerTool;
use PHPUnit\Framework\TestCase;

class StructuredResponseContractTest extends TestCase
{
    public function test_valid_samples_pass_contract_validation(): void
    {
        foreach (['structured-response-candidate-search.json', 'structured-response-job-count.json'] as $file) {
            $payload = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/chat/'.$file), true);
            $this->assertIsArray($payload, $file);
            $this->assertSame([], StructuredResponse::validate($payload), $file);
            $this->assertTrue(StructuredResponse::isValid($payload), $file);
        }
    }

    public function test_missing_or_empty_summary_is_invalid(): void
    {
        $this->assertNotSame([], StructuredResponse::validate(['sections' => []]));
        $this->assertNotSame([], StructuredResponse::validate(['summary' => '  ', 'sections' => []]));
    }

    public function test_section_without_title_or_body_is_invalid(): void
    {
        $this->assertNotSame([], StructuredResponse::validate([
            'summary' => 'x',
            'sections' => [['content' => 'body']],
        ]));
        $this->assertNotSame([], StructuredResponse::validate([
            'summary' => 'x',
            'sections' => [['title' => 't', 'content' => '', 'items' => []]],
        ]));
    }

    public function test_sections_split_on_headings_and_summary_derived(): void
    {
        $markdown = "خلاصهٔ کلی پاسخ اینجاست.\n\n## نامزدها\n- علی\n- سارا\n\n## گام بعدی\nمتن پایانی.";
        $payload = StructuredResponse::fromFinalAnswer($markdown);

        $this->assertSame('خلاصهٔ کلی پاسخ اینجاست.', $payload['summary']);
        $this->assertCount(2, $payload['sections']);
        $this->assertSame('نامزدها', $payload['sections'][0]['title']);
        $this->assertSame(['علی', 'سارا'], $payload['sections'][0]['items']);
        $this->assertTrue(StructuredResponse::isValid($payload));
    }

    public function test_final_answer_tool_returns_summary_and_sections(): void
    {
        $tool = new FinalAnswerTool;
        $result = $tool(['final_answer' => "خلاصهٔ پاسخ.\n\n## بخش اول\n- یک"]);

        $this->assertTrue($result['success']);
        $this->assertSame('خلاصهٔ پاسخ.', $result['summary']);
        $this->assertSame('بخش اول', $result['sections'][0]['title']);
        $this->assertArrayHasKey('sources', $result);
        $this->assertArrayHasKey('links', $result);
    }

    public function test_schema_requires_summary_and_sections(): void
    {
        $schema = StructuredResponse::schema();
        $this->assertSame(['summary', 'sections'], $schema['required']);
    }

    public function test_schema_file_matches_contract_schema(): void
    {
        $fileSchema = json_decode((string) file_get_contents(__DIR__.'/../../../docs/chat/structured-response.schema.json'), true);
        $this->assertIsArray($fileSchema);
        $this->assertSame(StructuredResponse::schema()['required'], $fileSchema['required']);
        $this->assertSame(
            StructuredResponse::schema()['properties']['sections']['items']['properties'],
            $fileSchema['properties']['sections']['items']['properties']
        );
    }

    public function test_section_items_must_be_strings(): void
    {
        $errors = StructuredResponse::validate([
            'summary' => 'x',
            'sections' => [['title' => 't', 'items' => [123]]],
        ]);
        $this->assertNotSame([], $errors);
    }

    public function test_derived_summary_preserves_internal_hyphens(): void
    {
        $payload = StructuredResponse::fromFinalAnswer("well-known results for 2024-01-01.\n\n## بخش\n- یک");
        $this->assertSame('well-known results for 2024-01-01.', $payload['summary']);
    }

    public function test_explicit_sections_are_normalized_to_canonical_shape(): void
    {
        $payload = StructuredResponse::fromFinalAnswer('متن خلاصه.', [], [], null, [
            ['title' => 't', 'content' => 'body'],
        ]);
        $this->assertSame([['title' => 't', 'content' => 'body', 'items' => []]], $payload['sections']);
        $this->assertTrue(StructuredResponse::isValid($payload));
    }
}
