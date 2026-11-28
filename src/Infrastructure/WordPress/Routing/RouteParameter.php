<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Routing;

/**
 * Validates values that come from public query vars before they reach an API route.
 *
 * WordPress fills public query vars from `$_GET` on any URL, and `$_GET` wins over
 * the value captured by a rewrite rule, so the rule's pattern alone proves nothing.
 */
final class RouteParameter
{
    /**
     * Same character set as the film rewrite rule. It excludes `.`, `/`, `{` and `%`,
     * so a value can't become a dot segment or a placeholder in the API path.
     */
    private const ID_PATTERN = '/\A[A-Za-z0-9-]+\z/';

    /**
     * Query vars can also arrive as arrays (`?film_id[]=1`), so anything but a string is invalid.
     *
     * @psalm-assert-if-true string $value
     */
    public static function isValidId(mixed $value): bool
    {
        return is_string($value) && preg_match(self::ID_PATTERN, $value) === 1;
    }
}
