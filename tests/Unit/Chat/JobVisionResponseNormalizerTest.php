<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Services\Chat\Parsers\JobVisionResponseNormalizer;
use PHPUnit\Framework\TestCase;

class JobVisionResponseNormalizerTest extends TestCase
{
    public function test_aliased_job_post_payload_is_normalized_to_scalar_columns(): void
    {
        $normalized = (new JobVisionResponseNormalizer)->normalize([
            'jobPostId' => 9001,
            'jobTitle' => 'برنامه‌نویس ارشد',
            'organizationTitle' => 'شرکت نمونه',
            'city' => ['title' => 'تهران', 'titleEn' => 'Tehran'],
            'employmentType' => ['title' => 'تمام وقت'],
            'status' => ['title' => 'منتشر شده'],
            'requiredSkills' => 'PHP, Laravel',
            'workExperienceYears' => '5',
            'publishedAt' => '2026-12-01T10:00:00Z',
            'applicationCount' => 7,
        ]);

        $this->assertSame(9001, $normalized['external_id']);
        $this->assertSame('برنامه‌نویس ارشد', $normalized['title']);
        $this->assertSame('شرکت نمونه', $normalized['company']);
        $this->assertSame('تهران', $normalized['city_name']);
        $this->assertSame('تمام وقت', $normalized['employment_type']);
        $this->assertSame('منتشر شده', $normalized['status']);
        $this->assertSame(['PHP', 'Laravel'], $normalized['skills']);
        $this->assertSame(5, $normalized['experience_years']);
        $this->assertSame(7, $normalized['application_count']);
        $this->assertSame('2026-12-01T10:00:00Z', $normalized['published_at']);
        $this->assertSame('jobvision', $normalized['source_key']);
    }

    public function test_nested_objects_never_leak_into_scalar_fields(): void
    {
        $normalized = (new JobVisionResponseNormalizer)->normalize([
            'id' => 1,
            'title' => ['title' => 'Nested title'],
            'company' => ['name' => 'Nested company'],
            'city' => ['name' => 'اصفهان'],
            'employment_type' => ['label' => 'پاره‌وقت'],
        ]);

        $this->assertSame('Nested title', $normalized['title']);
        $this->assertSame('Nested company', $normalized['company']);
        $this->assertSame('اصفهان', $normalized['city_name']);
        $this->assertSame('پاره‌وقت', $normalized['employment_type']);
    }

    public function test_skill_objects_and_empty_values_are_cleaned_up(): void
    {
        $normalized = (new JobVisionResponseNormalizer)->normalize([
            'id' => 2,
            'skills' => [['name' => 'PHP'], ['title' => 'MySQL'], ['name' => ''], 'Git', null],
            'description' => '',
        ]);

        $this->assertSame(['PHP', 'MySQL', 'Git'], $normalized['skills']);
        $this->assertArrayNotHasKey('description', $normalized);
    }

    public function test_empty_payload_yields_only_the_source_key(): void
    {
        $this->assertSame(['source_key' => 'jobvision'], (new JobVisionResponseNormalizer)->normalize([]));
    }
}
