<?php

namespace App\Services\AI\DTO;

class ChatCompletionResponse
{
    public string $id;
    public string $object = 'chat.completion';
    public int $created;
    public string $model;
    public array $choices;
    public ?string $finish_reason = null;

    public function __construct(
        string $id,
        string $model,
        array $choices,
        int $created = null,
        ?string $finish_reason = null
    ) {
        $this->id = $id;
        $this->model = $model;
        $this->choices = $choices;
        $this->created = $created ?: time();
        $this->finish_reason = $finish_reason;
    }
}