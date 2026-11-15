<?php

namespace App\Modules\Chat\Tools;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

/**
 * Strict JSON-Schema validator for tool-call arguments.
 *
 * Uses the existing Opis JSON-Schema library (already a project dependency)
 * so the orchestrator can reject malformed or unexpected arguments before
 * a tool is ever dispatched. Validation failures must NOT trigger provider
 * fallback — they are application-level rejections.
 */
class ToolSchemaValidator
{
    protected Validator $validator;

    public function __construct(?Validator $validator = null)
    {
        $this->validator = $validator ?? new Validator;
    }

    /**
     * Validate decoded arguments against a tool's strict JSON Schema.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $arguments
     * @return array<int, string> Empty array means valid.
     */
    public function validate(array $schema, array $arguments): array
    {
        $schemaObj = $this->toObject($schema);
        $argsObj = $arguments === [] ? new \stdClass : $this->toObject($arguments);

        if (! $schemaObj instanceof \stdClass) {
            return ['Tool schema is not a valid JSON object.'];
        }

        $result = $this->validator->validate($argsObj, $schemaObj);

        if ($result->isValid()) {
            return [];
        }

        $error = $result->error();

        if (! $error instanceof ValidationError) {
            return ['Unknown validation error'];
        }

        return $this->flatten($error);
    }

    /**
     * Reject unexpected top-level keys that are not declared in the schema.
     *
     * This is a second, stricter pass: even if the JSON Schema itself does
     * not enforce `additionalProperties: false`, the orchestrator refuses
     * any argument the tool did not explicitly declare.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $arguments
     * @return array<int, string>
     */
    public function rejectUnexpectedKeys(array $schema, array $arguments): array
    {
        $allowed = array_keys((array) ($schema['properties'] ?? []));
        $errors = [];

        foreach (array_keys($arguments) as $key) {
            if (! in_array((string) $key, $allowed, true)) {
                $errors[] = "Unexpected argument '{$key}' is not declared in the tool schema.";
            }
        }

        return $errors;
    }

    protected function flatten(ValidationError $error): array
    {
        $messages = [$error->message()];

        foreach ($error->subErrors() as $subError) {
            $messages = array_merge($messages, $this->flatten($subError));
        }

        return $messages;
    }

    protected function toObject(mixed $value): mixed
    {
        if (is_array($value)) {
            $isList = array_is_list($value);
            $converted = array_map(fn ($item) => $this->toObject($item), $value);

            return $isList ? $converted : (object) $converted;
        }

        return $value;
    }
}
