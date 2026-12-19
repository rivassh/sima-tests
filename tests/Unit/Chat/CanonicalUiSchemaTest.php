<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Contracts\CanonicalUiSchema;
use PHPUnit\Framework\TestCase;

class CanonicalUiSchemaTest extends TestCase
{
    public function test_build_produces_valid_canonical_node(): void
    {
        $node = CanonicalUiSchema::build([
            'component' => 'table',
            'title' => 'نامزدها',
            'fields' => [['key' => 'name']],
            'data' => [['candidate_id' => '1']],
        ]);

        $this->assertSame('1.0', $node['schema_version']);
        $this->assertSame('table', $node['type']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_unknown_component_falls_back_to_card(): void
    {
        $node = CanonicalUiSchema::build(['component' => 'widget-x', 'title' => 't', 'data' => null]);
        $this->assertSame('card', $node['type']);
        $this->assertSame('widget-x', $node['props']['component']);
    }

    public function test_validation_rejects_bad_nodes(): void
    {
        $this->assertNotSame([], CanonicalUiSchema::validate([
            'schema_version' => '9.9', 'type' => 'nope', 'props' => [], 'children' => 'x',
        ]));
        // Empty title falls back to 'Result' in build() (review fix).
        $node = CanonicalUiSchema::build(['component' => 'card', 'title' => '', 'data' => null]);
        $this->assertSame('Result', $node['props']['title']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_nested_children_validated(): void
    {
        $child = CanonicalUiSchema::build(['component' => 'card', 'title' => 'c', 'data' => []]);
        $parent = CanonicalUiSchema::build(
            ['component' => 'card', 'title' => 'p', 'data' => null],
            [$child],
            [['name' => 'refresh']],
        );
        $this->assertSame([], CanonicalUiSchema::validate($parent));
    }
}
