<?php

namespace App\Http\Controllers\GenerativeUI;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GenerativeUISchemaController extends Controller
{
    public const ALLOWED_WIDGET_TYPES = ['chart', 'table', 'card', 'form'];

    public function dashboardSchema(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'widgets' => 'required|array',
            'widgets.*' => 'string|in:'.implode(',', self::ALLOWED_WIDGET_TYPES),
            'layout' => 'sometimes|string',
            'filters' => 'sometimes|array',
        ]);

        $widgetsInput = $validated['widgets'];
        $layout = $validated['layout'] ?? 'grid';
        $filters = $validated['filters'] ?? [];

        $widgets = [];
        foreach ($widgetsInput as $index => $widgetType) {
            $widgets[] = $this->createWidgetSchema($widgetType, $index, $filters);
        }

        return response()->json([
            'success' => true,
            'schema' => [
                'version' => '1.0',
                'widgets' => $widgets,
                'layout' => $layout,
            ],
        ]);
    }

    protected function createWidgetSchema(string $type, int $index, array $filters): array
    {
        $config = $this->getWidgetConfig($type, $filters);

        return [
            'type' => $type,
            'id' => Str::uuid()->toString(),
            'title' => ucfirst($type) . ' Widget',
            'config' => $config,
        ];
    }

    protected function getWidgetConfig(string $type, array $filters): array
    {
        switch ($type) {
            case 'chart':
                return [
                    'chart_type' => 'bar',
                    'metric_key' => 'pipeline_by_stage',
                    'filters' => $filters,
                    'height' => 300,
                ];
            case 'table':
                return [
                    'columns' => ['name', 'position', 'status', 'applied_at'],
                    'resource' => 'candidates.recent',
                    'filters' => $filters,
                ];
            case 'card':
                return [
                    'metric_key' => 'total_candidates',
                    'format' => 'number',
                    'filters' => $filters,
                ];
            case 'form':
                return [
                    'fields' => ['name', 'email', 'skills'],
                    'action' => '/api/v1/candidates',
                    'method' => 'POST',
                    'filters' => $filters,
                ];
            default:
                return [
                    'type' => $type,
                    'filters' => $filters,
                ];
        }
    }
}