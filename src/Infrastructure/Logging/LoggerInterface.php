<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\Logging;

/**
 * Where the plugin reports problems that visitors must not see.
 */
interface LoggerInterface
{
    /**
     * @param string $message A stable description: no ids or timestamps, so repeated
     *                        failures can be grouped and throttled.
     * @param array<string, scalar|null> $context Details that change between occurrences.
     */
    public function error(string $message, array $context = []): void;
}
