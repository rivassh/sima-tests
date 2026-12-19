<?php

namespace App\Services\AI\DTO;

class ChatCompletionRequest
{
    public string $model;
    public array $messages;
    public float $temperature = 0.7;
    public ?int $max_tokens = null;
    public bool $stream = false;

    public function __construct(
        string $model,
        array $messages,
        float $temperature = 0.7,
        ?int $max_tokens = null,
        bool $stream = false
    ) {
        $this->model = $model;
        $this->messages = $messages;
        $this->temperature = $temperature;
        $this->max_tokens = $max_tokens;
        $this->stream = $stream;
    }
}