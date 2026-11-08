<?php

namespace App\Services\AI\DTO;

class StreamChunk
{
    public string $id;
    public string $object = 'chat.completion.chunk';
    public int $created;
    public string $model;
    public array $choices;

    public function __construct(string $id, string $model, array $choices, int $created = null)
    {
        $this->id = $id;
        $this->model = $model;
        $this->choices = $choices;
        $this->created = $created ?: time();
    }
}