<?php

namespace App\Http\Controllers\UI;

use App\Http\Controllers\Controller;
use App\Services\AI\Contracts\LLMClientInterface;
use App\Services\AI\DTO\ChatCompletionRequest;
use App\Services\UI\Schema\UiSchemaFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SchemaController extends Controller
{
    protected LLMClientInterface $llmClient;

    public function __construct(LLMClientInterface $llmClient)
    {
        $this->llmClient = $llmClient;
    }

    public function generate(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'prompt' => 'required|string',
            'context' => 'sometimes|array',
            'render_mode' => 'sometimes|in:html,json,schema',
        ]);

        $prompt = $validated['prompt'];
        $context = $validated['context'] ?? [];

        $messages = array_merge([
            [
                'role' => 'system',
                'content' => 'You are a UI schema generator. Output valid JSON schemas for dynamic UI components. Use schema format: {"type": "container|card|grid|form", "props": {...}, "children": [], "events": {}}'
            ]
        ], [
            'role' => 'user',
            'content' => $prompt
        ]);

        try {
            $chatRequest = new ChatCompletionRequest(
                model: 'default',
                messages: $messages,
                temperature: 0.3,
                stream: false
            );

            $response = $this->llmClient->chat($chatRequest);

            $content = '';
            foreach ($response->choices as $choice) {
                $content .= $choice['message']['content'] ?? '';
            }

            $schema = UiSchemaFactory::createFromData([
                'type' => 'container',
                'title' => $validated['context']['title'] ?? 'Generated UI',
                'description' => $validated['context']['description'] ?? '',
                'children' => $this->parseSchemaFromResponse($content),
            ]);

            return response()->json([
                'status' => 'success',
                'schema' => $schema,
                'raw_response' => $content,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    protected function parseSchemaFromResponse(string $content): array
    {
        $jsonStart = strpos($content, '{');
        $jsonEnd = strrpos($content, '}');

        if ($jsonStart !== false && $jsonEnd !== false && $jsonEnd > $jsonStart) {
            $jsonStr = substr($content, $jsonStart, $jsonEnd - $jsonStart + 1);
            $data = json_decode($jsonStr, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                return $data['children'] ?? [];
            }
        }

        return [];
    }
}