<?php

declare(strict_types=1);

namespace Tests\Unit\Chat;

use App\Modules\Chat\Contracts\CanonicalUiSchema;
use App\Modules\Chat\UI\Widgets\BaseWidgetRegistry;
use App\Modules\Chat\UI\Widgets\CardWidget;
use App\Modules\Chat\UI\Widgets\ChartWidget;
use App\Modules\Chat\UI\Widgets\FormWidget;
use App\Modules\Chat\UI\Widgets\LayoutWidget;
use App\Modules\Chat\UI\Widgets\TableWidget;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BaseWidgetsTest extends TestCase
{
    public function test_registry_covers_exactly_the_canonical_types(): void
    {
        $registryTypes = BaseWidgetRegistry::types();
        sort($registryTypes);
        $canonicalTypes = CanonicalUiSchema::TYPES;
        sort($canonicalTypes);

        $this->assertSame($canonicalTypes, $registryTypes);
        $this->assertContains('layout', BaseWidgetRegistry::types());

        foreach (BaseWidgetRegistry::types() as $type) {
            $this->assertTrue(BaseWidgetRegistry::has($type), $type);
            $this->assertSame($type, BaseWidgetRegistry::make($type)->type());
        }
    }

    public function test_registry_rejects_unknown_type(): void
    {
        $this->assertFalse(BaseWidgetRegistry::has('nope'));

        $this->expectException(InvalidArgumentException::class);
        BaseWidgetRegistry::make('nope');
    }

    public function test_card_widget_renders_valid_canonical_node(): void
    {
        $widget = new CardWidget;

        $this->assertSame('card', $widget->type());
        $this->assertContains('title', $widget->requiredProps());

        $node = $widget->render(
            ['title' => 'Candidate', 'data' => ['candidate_id' => '1', 'candidate_name' => 'A']],
            [],
            [['name' => 'refresh']],
        );

        $this->assertSame('card', $node['type']);
        $this->assertSame('card', $node['props']['component']);
        $this->assertSame('Candidate', $node['props']['title']);
        $this->assertSame([['name' => 'refresh']], $node['actions']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_card_widget_requires_title(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CardWidget)->render(['data' => []]);
    }

    public function test_table_widget_renders_valid_canonical_node(): void
    {
        $widget = new TableWidget;

        $this->assertSame('table', $widget->type());
        $this->assertContains('title', $widget->requiredProps());
        $this->assertContains('fields', $widget->requiredProps());

        $node = $widget->render([
            'title' => 'Candidates',
            'fields' => [['key' => 'candidate_id'], ['key' => 'name', 'label' => 'Name']],
            'data' => [['candidate_id' => '1', 'name' => 'A']],
        ]);

        $this->assertSame('table', $node['type']);
        $this->assertSame('Candidates', $node['props']['title']);
        $this->assertCount(2, $node['props']['fields']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_table_widget_requires_non_empty_fields_with_keys(): void
    {
        $widget = new TableWidget;

        foreach ([[], ['title' => 'T'], ['title' => 'T', 'fields' => []], ['title' => 'T', 'fields' => [['label' => 'Name']]]] as $props) {
            try {
                $widget->render($props);
                $this->fail('Expected InvalidArgumentException for props: '.json_encode($props));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_form_widget_renders_valid_canonical_node(): void
    {
        $widget = new FormWidget;

        $this->assertSame('form', $widget->type());
        $this->assertContains('title', $widget->requiredProps());
        $this->assertContains('fields', $widget->requiredProps());

        $node = $widget->render([
            'title' => 'Requirements',
            'fields' => [['key' => 'skills', 'type' => 'textarea']],
            'data' => [],
        ]);

        $this->assertSame('form', $node['type']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_form_widget_requires_fields(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new FormWidget)->render(['title' => 'Requirements']);
    }

    public function test_chart_widget_renders_valid_canonical_node(): void
    {
        $widget = new ChartWidget;

        $this->assertSame('chart', $widget->type());
        $this->assertContains('title', $widget->requiredProps());

        $node = $widget->render([
            'title' => 'Metrics',
            'data' => ['series' => [['label' => 'Hired', 'value' => 3]]],
        ]);

        $this->assertSame('chart', $node['type']);
        $this->assertSame([['label' => 'Hired', 'value' => 3]], $node['data']['series']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_chart_widget_requires_non_empty_series(): void
    {
        $widget = new ChartWidget;

        foreach ([['title' => 'M'], ['title' => 'M', 'data' => []], ['title' => 'M', 'data' => ['series' => []]]] as $props) {
            try {
                $widget->render($props);
                $this->fail('Expected InvalidArgumentException for props: '.json_encode($props));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_layout_widget_composes_valid_children(): void
    {
        $widget = new LayoutWidget;

        $this->assertSame('layout', $widget->type());
        $this->assertContains('title', $widget->requiredProps());

        $card = (new CardWidget)->render(['title' => 'Candidate', 'data' => ['candidate_id' => '1']]);
        $chart = (new ChartWidget)->render(['title' => 'Metrics', 'data' => ['series' => [['value' => 1]]]]);

        $node = $widget->render(['title' => 'Dashboard'], [$card, $chart]);

        $this->assertSame('layout', $node['type']);
        $this->assertCount(2, $node['children']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }

    public function test_layout_widget_requires_children(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LayoutWidget)->render(['title' => 'Dashboard'], []);
    }

    public function test_layout_widget_rejects_invalid_child(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LayoutWidget)->render(['title' => 'Dashboard'], [['type' => 'card']]);
    }

    public function test_registry_render_delegates_to_widget(): void
    {
        $node = BaseWidgetRegistry::render('card', ['title' => 'Candidate', 'data' => ['candidate_id' => '1']]);

        $this->assertSame('card', $node['type']);
        $this->assertSame([], CanonicalUiSchema::validate($node));
    }
}
