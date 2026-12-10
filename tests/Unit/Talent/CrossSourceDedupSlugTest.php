<?php

declare(strict_types=1);

namespace Tests\Unit\Talent;

use App\Services\Talent\Pipeline\ProfileIngestionPipeline;
use PHPUnit\Framework\TestCase;

class CrossSourceDedupSlugTest extends TestCase
{
    public function test_extracts_normalized_linkedin_slugs(): void
    {
        $slugs = ProfileIngestionPipeline::linkedinSlugs([
            ['platform' => 'linkedin', 'url' => 'https://www.linkedin.com/in/JohnDoe/'],
            'https://linkedin.com/in/johndoe',
            ['url' => 'https://twitter.com/johndoe'],
        ]);

        $this->assertSame(['johndoe'], $slugs);
    }

    public function test_non_linkedin_profiles_yield_no_slugs(): void
    {
        $this->assertSame([], ProfileIngestionPipeline::linkedinSlugs([
            ['url' => 'https://github.com/johndoe'],
        ]));
    }
}
