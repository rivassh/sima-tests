<?php

namespace App\Http\Controllers\GenerativeUI;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Generative UI",
 *     description="Generative UI dashboard schema"
 * )
 */
class GenerativeUISchemaController extends Controller
{
    public const ALLOWED_WIDGET_TYPES = ['chart', 'table', 'card', 'form', 'chat_card', 'chat_table', 'chat_form'];

    /**
     * @OA\Post(
     *     path="/api/v1/generative-ui/dashboard-schema",
     *     tags={"Generative UI"},
     *     summary="Dashboard schema",
     *     description="Generate generative UI dashboard schema.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"widgets"},
     *             @OA\Property(property="widgets", type="array", @OA\Items(type="string")),
     *             @OA\Property(property="layout", type="string", example="grid"),
     *             @OA\Property(property="filters", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Dashboard schema",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="schema", type="object")
     *         )
     *     ),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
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
            'title' => ucfirst($type).' Widget',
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
            case 'chat_card':
                return [
                    'template' => 'candidate_summary',
                    'fields' => ['name', 'skills', 'experience', 'relevance_score'],
                    'action' => '/api/v1/chat/candidate-detail',
                    'method' => 'POST',
                    'filters' => $filters,
                ];
            case 'chat_table':
                return [
                    'columns' => ['name', 'skills', 'experience_years', 'education', 'relevance_score'],
                    'resource' => 'candidates.search',
                    'filters' => $filters,
                    'sortable' => true,
                ];
            case 'chat_form':
                return [
                    'fields' => ['job_requirements', 'screening_notes'],
                    'action' => '/api/v1/chat/screen-candidate',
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
