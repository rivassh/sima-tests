<?php

namespace App\Http\Controllers\GenerativeUI;

use App\Http\Controllers\Controller;
use App\Services\UI\Schema\UiSchemaFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GenerativeUISchemaController extends Controller
{
    public function dashboardSchema(Request $request): JsonResponse
    {
        $widgets = [
            $this->createMetricCard('Total Candidates', 'candidates'),
            $this->createMetricCard('Active Jobs', 'jobs'),
            $this->createBarChart('Hiring Pipeline'),
            $this->createDataTable('Recent Candidates'),
        ];

        $schema = UiSchemaFactory::createFromData([
            'type' => 'container',
            'title' => 'Talent Acquisition Dashboard',
            'props' => [
                'class' => 'dashboard-grid',
                'tag' => 'section',
                'direction' => 'ltr',
                'gap' => 16,
                'padding' => 24,
                'margin' => 8,
            ],
            'children' => $widgets,
        ]);

        $data = [
            'schema' => $schema,
            'version' => UiSchemaFactory::SCHEMA_VERSION,
            'timestamp' => now()->toISOString(),
        ];

        return new JsonResponse($data, 200);
    }

    protected function createMetricCard(string $title, string $metricKey): array
    {
        return UiSchemaFactory::createFromData([
            'type' => 'card',
            'title' => $title,
            'props' => [
                'metricKey' => $metricKey,
                'value' => null,
                'trend' => null,
                'format' => 'number',
                'elevation' => true,
                'bordered' => false,
            ],
        ]);
    }

    protected function createBarChart(string $title): array
    {
        return UiSchemaFactory::createFromData([
            'type' => 'chart',
            'title' => $title,
            'props' => [
                'chart_type' => 'bar',
                'metricKey' => 'pipeline_by_stage',
                'data' => [],
                'options' => [
                    'responsive' => true,
                    'scales' => ['y' => ['beginAtZero' => true]],
                ],
                'height' => 300,
            ],
        ]);
    }

    protected function createDataTable(string $title): array
    {
        return UiSchemaFactory::createFromData([
            'type' => 'grid',
            'title' => $title,
            'props' => [
                'columns' => 1,
                'gap' => 8,
                'responsive' => true,
                'resource' => 'candidates.recent',
                'fields' => ['name', 'position', 'status', 'applied_at'],
            ],
        ]);
    }
}