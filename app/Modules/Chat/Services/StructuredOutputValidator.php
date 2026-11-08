<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Layer — Structured Output Validation
 *
 * Validates LLM/tool JSON output against expected schema before yielding
 * to the client. Yields `error` SSE event on schema mismatch.
 *
 * Design pattern: Decorator — wraps the SSE stream generator and validates
 * each chunk that contains structured output data.
 */
class StructuredOutputValidator
{
    /**
     * Maximum validation attempts before giving up.
     */
    public const MAX_VALIDATION_ATTEMPTS = 3;

    /**
     * Wrap an SSE generator to validate tool output chunks.
     *
     * @param \Generator $generator
     * @param array|null $expectedSchema JSON Schema for output validation (optional)
     * @return \Generator
     */
    public function validate(\Generator $generator, ?array $expectedSchema = null): \Generator
    {
        $attempts = 0;

        foreach ($generator as $event) {
            if (isset($event['event']) && isset($event['data']['function_call'])) {
                $validationError = $this->validateFunctionCall($event['data']['function_call'] ?? null);

                if ($validationError !== null) {
                    $attempts++;

                    if ($attempts <= self::MAX_VALIDATION_ATTEMPTS) {
                        // Yield corrective event and continue
                        yield [
                            'event' => 'tool_validation_error',
                            'data' => $validationError,
                        ];
                        continue;
                    }

                    // Too many attempts - yield error stream event
                    yield $this->errorEvent('Maximum validation attempts exceeded.');
                    return;
                }
            }

            yield $event;
        }
    }

    protected function validateFunctionCall(?array $functionCall): ?array
    {
        if ($functionCall === null) {
            return null; // Not a function call, skip validation
        }

        $validator = Validator::make($functionCall, [
            'name' => ['required', 'string', 'max:64'],
            'arguments' => ['sometimes', 'array'],
        ]);

        if ($validator->fails()) {
            return [
                'error' => 'tool_calls_invalid',
                'message' => 'Tool call validation failed.',
                'errors' => $validator->errors()->all(),
            ];
        }

        return null;
    }

    protected function errorEvent(string $message): array
    {
        return [
            'event' => 'error',
            'data' => [
                'error' => 'validation_failed',
                'message' => $message,
            ],
        ];
    }
}