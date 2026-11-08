<?php

declare(strict_types=1);

namespace App\Services\Validation\Artifact;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;

/**
 * Validates ســـیــمـا handshake artifacts against their JSON Schema.
 *
 * The schemas live in the `sima-nlp-worker` submodule, so the contract is
 * defined once and shared by the server and the workstation worker.
 */
class ArtifactSchemaValidator
{
    /** @var Validator */
    protected Validator $validator;

    public function __construct(?Validator $validator = null)
    {
        $this->validator = $validator ?? new Validator();
    }

    /**
     * Validate a decoded artifact against a named schema in the worker submodule.
     *
     * @param array $artifact Decoded artifact payload
     * @param string $schemaName Schema base name (e.g. 'eval_input')
     * @return array<int, string> Validation errors; empty when the artifact is valid
     */
    public function validate(array $artifact, string $schemaName): array
    {
        $schemaPath = $this->schemaPath($schemaName);

        if (! is_file($schemaPath)) {
            return ["Schema file not found: {$schemaPath}"];
        }

        $schema = json_decode(file_get_contents($schemaPath));

        if (! $schema instanceof \stdClass) {
            return ["Schema file is not a valid JSON object: {$schemaPath}"];
        }

        $result = $this->validator->validate($this->toObject($artifact), $schema);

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
     * Flatten a validation error and its sub-errors into readable messages.
     *
     * @return array<int, string>
     */
    protected function flatten(ValidationError $error): array
    {
        $messages = [$error->message()];

        foreach ($error->subErrors() as $subError) {
            $messages = array_merge($messages, $this->flatten($subError));
        }

        return $messages;
    }

    /**
     * Resolve the absolute path of a schema bundled with the nlp-worker submodule.
     */
    public function schemaPath(string $schemaName): string
    {
        return base_path("modules/nlp-worker/schema/{$schemaName}.schema.json");
    }

    /**
     * Convert nested associative arrays into stdClass so the validator sees a
     * JSON-shaped document rather than PHP arrays.
     */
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
