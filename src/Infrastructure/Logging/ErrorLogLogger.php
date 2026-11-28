<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\Logging;

/**
 * Writes to the PHP error log, at most once per message every 10 minutes,
 * so an API outage doesn't write a line for every page view.
 */
class ErrorLogLogger implements LoggerInterface
{
    private const THROTTLE_SECONDS = 600;

    public function error(string $message, array $context = []): void
    {
        $throttleKey = 'wp_ingresso_log_' . md5(PHP_SAPI . $message);
        if (get_transient($throttleKey) !== false) {
            return;
        }

        set_transient($throttleKey, 1, self::THROTTLE_SECONDS);
        $line = '[wp-ingresso] ' . $message;
        if ($context !== []) {
            $line .= ' ' . (string) wp_json_encode($context, JSON_UNESCAPED_SLASHES);
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log((string) preg_replace('/\s+/', ' ', $line));
    }
}
