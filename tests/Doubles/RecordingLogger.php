<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Doubles;

use Yeremi\Ingresso\Infrastructure\Logging\LoggerInterface;

/**
 * Keeps what was logged, for assertions.
 */
final class RecordingLogger implements LoggerInterface
{
    /** @var list<array{string, array<string, scalar|null>}> */
    private array $errors = [];

    public function error(string $message, array $context = []): void
    {
        $this->errors[] = [$message, $context];
    }

    /**
     * @return list<array{string, array<string, scalar|null>}> Each message with its context.
     */
    public function entries(): array
    {
        return $this->errors;
    }

    /**
     * @return list<string>
     */
    public function messages(): array
    {
        return array_column($this->errors, 0);
    }
}
