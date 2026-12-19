<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ApiResponse implements Responsable
{
    protected array $data;
    protected ?string $message = null;
    protected ?string $error = null;
    protected ?array $details = null;
    protected int $statusCode = Response::HTTP_OK;

    public function __construct(array $data = [], ?string $message = null, ?string $error = null, ?array $details = null, int $statusCode = Response::HTTP_OK)
    {
        $this->data = $data;
        $this->message = $message;
        $this->error = $error;
        $this->details = $details;
        $this->statusCode = $statusCode;
    }

    public function status(): int
    {
        return $this->statusCode;
    }

    public function json(string $key, mixed $default = null): mixed
    {
        $mappedKey = match ($key) {
            'meta', 'details' => 'details',
            default => $key,
        };

        $payload = array_merge(
            ['success' => is_null($this->error)],
            is_null($this->error) ? ['data' => $this->data] : ['error' => $this->error],
            is_null($this->message) ? [] : ['message' => $this->message],
            is_null($this->details) ? [] : ['details' => $this->details]
        );

        return $payload[$mappedKey] ?? $default;
    }

    public static function success(array $data = [], ?string $message = null): self
    {
        return new self($data, $message);
    }

    public static function error(string $error, int $statusCode = Response::HTTP_BAD_REQUEST, ?array $details = null): self
    {
        return new self([], null, $error, $details, $statusCode);
    }

    public static function paginate(array $items, int $total, int $page, int $perPage): self
    {
        $lastPage = (int)ceil($total / $perPage);

        return new self(
            data: $items,
            message: null,
            error: null,
            details: [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
            ]
        );
    }

    public function toResponse($request): JsonResponse
    {
        $payload = array_merge(
            ['success' => is_null($this->error)],
            is_null($this->error) ? ['data' => $this->data] : ['error' => $this->error],
            is_null($this->message) ? [] : ['message' => $this->message],
            is_null($this->details) ? [] : ['details' => $this->details]
        );

        return new JsonResponse($payload, $this->statusCode);
    }
}