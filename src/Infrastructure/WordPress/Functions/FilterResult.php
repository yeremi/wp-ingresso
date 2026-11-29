<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Functions;

/**
 * Checks what the plugin's public filters return. Any callback can hook them and return
 * anything, so a wrong type is reported once per filter with `_doing_it_wrong()` and replaced
 * by an empty value: templates then show their empty state instead of a TypeError.
 *
 * @internal
 */
final class FilterResult
{
    /** The version that added these checks, as `_doing_it_wrong()` reports it: the next release. */
    public const SINCE = '0.2.0';

    /** @var array<string, true> Filters already reported in this request. */
    private static array $reported = [];

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T|null
     */
    public static function instance(mixed $value, string $class, string $filter): ?object
    {
        if ($value instanceof $class) {
            return $value;
        }

        self::report($filter, $class, $value);
        return null;
    }

    /**
     * The items of `$value` that are `$class` instances; anything else is reported and dropped.
     *
     * @template T of object
     * @param class-string<T> $class
     * @return list<T>
     */
    public static function listOf(mixed $value, string $class, string $filter): array
    {
        if (!is_array($value)) {
            self::report($filter, sprintf('an array of %s', $class), $value);
            return [];
        }

        $items = [];
        /** @var mixed $item */
        foreach ($value as $item) {
            if ($item instanceof $class) {
                $items[] = $item;
                continue;
            }

            self::report($filter, sprintf('an array of %s', $class), $item);
        }

        return $items;
    }

    public static function string(mixed $value, string $filter): string
    {
        if (is_string($value)) {
            return $value;
        }

        self::report($filter, 'a string', $value);
        return '';
    }

    public static function bool(mixed $value, string $filter): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        self::report($filter, 'a boolean', $value);
        return false;
    }

    /**
     * Forgets the reported filters; for tests.
     */
    public static function reset(): void
    {
        self::$reported = [];
    }

    private static function report(string $filter, string $expected, mixed $value): void
    {
        if (isset(self::$reported[$filter])) {
            return;
        }

        self::$reported[$filter] = true;
        // A message for developers, like PHP's own type errors: not translated.
        _doing_it_wrong(
            esc_html($filter),
            esc_html(sprintf(
                'The %1$s filter must return %2$s, %3$s returned.',
                $filter,
                $expected,
                get_debug_type($value)
            )),
            esc_html(self::SINCE)
        );
    }
}
