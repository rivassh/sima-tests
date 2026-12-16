<?php

declare(strict_types=1);

namespace App\Modules\Chat\Contracts;

interface CollectionRegistryInterface
{
    public function register(string $name, array $config): void;

    public function get(string $name): ?array;

    public function all(): array;

    public function names(): array;

    public function has(string $name): bool;
}
