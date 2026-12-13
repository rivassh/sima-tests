<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Tools\CandidatesTool;
use PHPUnit\Framework\TestCase;

class CandidatesToolApprovedFieldsTest extends TestCase
{
    public function test_unapproved_fields_are_stripped(): void
    {
        $result = CandidatesTool::filterApprovedRequirements([
            [
                'skill' => 'PHP',
                'email' => 'a@b.c',
                'phone' => '0912',
                'status' => 'hired',
                'source' => 'jobvision',
                'external_id' => 'secret-id',
                'raw_profile' => ['x' => 1],
                'weight' => 2,
            ],
        ]);

        $this->assertSame([['skill' => 'PHP', 'weight' => 2]], $result);
    }

    public function test_string_requirement_becomes_skill(): void
    {
        $this->assertSame([['skill' => 'Laravel']], CandidatesTool::filterApprovedRequirements(['Laravel']));
    }

    public function test_requirement_with_only_unapproved_fields_is_dropped(): void
    {
        $result = CandidatesTool::filterApprovedRequirements([
            ['email' => 'a@b.c', 'phone' => '0912'],
            ['skill' => 'PHP'],
        ]);

        $this->assertSame([['skill' => 'PHP']], $result);
    }

    public function test_empty_requirement_is_dropped(): void
    {
        $this->assertSame([], CandidatesTool::filterApprovedRequirements([[]]));
    }

    public function test_definition_rejects_additional_properties(): void
    {
        $tool = new CandidatesTool;
        $props = $tool->definition()['parameters']['properties']['job_requirements']['items'];
        $this->assertFalse($props['additionalProperties']);
        $this->assertSame(CandidatesTool::APPROVED_FIELDS, array_keys($props['properties']));
    }
}
