<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Candidate;
use App\Services\Talent\CandidateSourceFactory;
use App\Services\Talent\Contracts\CandidateSourceInterface;
use App\Services\Talent\Pipeline\ProfileIngestionPipeline;
use InvalidArgumentException;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProfileIngestionPipelineTest extends TestCase
{
    use RefreshDatabase;
    private function jobVisionPayload(string $fullName = 'John Doe'): array
    {
        return [
            'external_id' => 'jv_98234',
            'profile' => ['full_name' => $fullName],
            'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
            'work_history' => [[
                'title' => 'Senior Developer',
                'company' => 'Tech Corp',
                'duration_years' => 5,
            ]],
            'education_history' => [],
            'public_profiles' => ['https://linkedin.com/in/johndoe'],
            'resume_text' => 'Experienced PHP developer.',
        ];
    }

    public function testIngestsAndPersistsACandidate(): void
    {
        $pipeline = app(ProfileIngestionPipeline::class);

        $result = $pipeline->ingest('jobvision', $this->jobVisionPayload());

        $this->assertSame(1, $result['ingested']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(0, $result['failed']);

        $this->assertDatabaseHas('candidates', [
            'external_id' => 'jv_98234',
            'full_name' => 'John Doe',
            'source' => 'jobvision',
        ]);

        $candidate = Candidate::where('external_id', 'jv_98234')->first();
        $this->assertNotNull($candidate);
        $this->assertContains('PHP', $candidate->skills);
    }

    public function testReIngestingUnchangedPayloadIsSkippedAndDoesNotDuplicate(): void
    {
        $pipeline = app(ProfileIngestionPipeline::class);

        $pipeline->ingest('jobvision', $this->jobVisionPayload());
        $second = $pipeline->ingest('jobvision', $this->jobVisionPayload());

        $this->assertSame(1, $second['skipped']);
        $this->assertSame(0, $second['ingested']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame(1, Candidate::where('external_id', 'jv_98234')->count());
    }

    public function testCrossSourceLinkedinMatchUpdatesInsteadOfDuplicating(): void
    {
        $pipeline = app(ProfileIngestionPipeline::class);

        $pipeline->ingest('jobvision', $this->jobVisionPayload());

        $second = $pipeline->ingest('linkedin', [
            'linkedin_url' => 'https://www.linkedin.com/in/JohnDoe/',
            'full_name' => 'John Doe',
            'skills' => ['PHP'],
        ]);

        $this->assertSame(0, $second['ingested']);
        $this->assertSame(1, $second['updated']);
        $this->assertSame('jobvision', $second['items'][0]['matched_source'] ?? null);
        $this->assertSame(1, Candidate::count());
    }

    public function testChangedPayloadUpdatesTheExistingCandidate(): void
    {
        $pipeline = app(ProfileIngestionPipeline::class);

        $pipeline->ingest('jobvision', $this->jobVisionPayload('John Doe'));
        $second = $pipeline->ingest('jobvision', $this->jobVisionPayload('John Roe'));

        $this->assertSame(1, $second['updated']);
        $this->assertSame(0, $second['ingested']);
        $this->assertSame(1, Candidate::where('external_id', 'jv_98234')->count());
        $this->assertDatabaseHas('candidates', [
            'external_id' => 'jv_98234',
            'full_name' => 'John Roe',
        ]);
    }

    public function testMissingExternalIdIsSkipped(): void
    {
        $pipeline = app(ProfileIngestionPipeline::class);

        $result = $pipeline->ingest('jobvision', [
            'profile' => ['full_name' => 'No Id'],
            'skills' => ['PHP'],
        ]);

        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $result['ingested']);
        $this->assertSame(0, Candidate::count());
    }

    public function testUnsupportedSourceThrows(): void
    {
        $pipeline = app(ProfileIngestionPipeline::class);

        $this->expectException(InvalidArgumentException::class);
        $pipeline->ingest('unsupported_source', ['external_id' => 'x']);
    }

    public function testIngestManyContinuesAfterAFailingItem(): void
    {
        $factory = new CandidateSourceFactory();
        $factory->register('flaky', FlakyProfileSource::class);
        $pipeline = new ProfileIngestionPipeline($factory);

        $result = $pipeline->ingestMany('flaky', [
            ['external_id' => 'flaky_1'],
            ['external_id' => 'flaky_2'],
        ]);

        $this->assertSame(2, $result['failed']);
        $this->assertSame(0, $result['ingested']);
        $this->assertCount(2, $result['items']);
        foreach ($result['items'] as $item) {
            $this->assertSame('failed', $item['status']);
        }
    }
}

class FlakyProfileSource implements CandidateSourceInterface
{
    public function parse(array $rawPayload): array
    {
        throw new \RuntimeException('simulated source failure');
    }
}