<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Chat\Adapters\FallbackChatProvider;
use App\Modules\Chat\Adapters\MimoAdapterChatProvider;
use App\Modules\Chat\Adapters\OllamaChatProvider;
use App\Modules\Chat\Contracts\ChatProviderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionParameter;

class ChatProviderContractTest extends TestCase
{
    /**
     * PHP fatals at class-load time when an implementation drifts from the
     * interface. This asserts every adapter exposes the interface parameters
     * so such drift is caught before deployment.
     */
    public function test_implementations_match_interface_signatures(): void
    {
        $interface = new ReflectionClass(ChatProviderInterface::class);

        $implementations = [
            MimoAdapterChatProvider::class,
            OllamaChatProvider::class,
            FallbackChatProvider::class,
        ];

        foreach ($implementations as $class) {
            $reflection = new ReflectionClass($class);

            foreach (['complete', 'completeWithTools'] as $method) {
                $expected = $this->parameterNames($interface->getMethod($method)->getParameters());
                $actual = $this->parameterNames($reflection->getMethod($method)->getParameters());

                $this->assertSame(
                    $expected,
                    $actual,
                    "{$class}::{$method}() must stay compatible with ChatProviderInterface::{$method}()"
                );
            }
        }
    }

    /**
     * @param  ReflectionParameter[]  $parameters
     * @return string[]
     */
    private function parameterNames(array $parameters): array
    {
        return array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            $parameters
        );
    }
}
