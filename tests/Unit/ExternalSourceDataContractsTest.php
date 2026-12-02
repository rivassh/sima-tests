<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ExternalSourceDataContractsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 2);
    }

    private function read(string $relative): string
    {
        $path = $this->root . '/' . $relative;
        $this->assertFileExists($path, "Missing required file: {$relative}");

        $contents = file_get_contents($path);
        $this->assertNotFalse($contents, "Unable to read file: {$relative}");

        return $contents;
    }

    #[Test]
    public function it_documents_external_source_data_contracts(): void
    {
        $doc = $this->read('docs/external-source-data-contracts.md');

        foreach (['JobVision', 'LinkedIn', 'ProcessMaker', 'LLM', 'Elasticsearch', 'Analytics'] as $source) {
            $this->assertStringContainsStringIgnoringCase(
                $source,
                $doc,
                "Contracts doc must cover the {$source} external source."
            );
        }

        foreach (['Authentication', 'Input', 'Output', 'Storage', 'Errors', 'Privacy'] as $aspect) {
            $this->assertStringContainsStringIgnoringCase(
                $aspect,
                $doc,
                "Contracts doc must define the {$aspect} aspect for each source."
            );
        }
    }

    #[Test]
    public function it_links_the_contracts_doc_from_the_readme(): void
    {
        $readme = $this->read('README.md');

        $this->assertStringContainsString(
            'docs/external-source-data-contracts.md',
            $readme,
            'README must link to the external source data contracts document.'
        );
    }
}