<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

/**
 * Successful API responses, stored in transients (the object cache when the site has one).
 *
 * An entry remembers when its data was fetched from the API (`fetchedAt`) and when the API
 * was last asked (`checkedAt`); the caller decides freshness from those. Clearing bumps a
 * version that is part of every key, which works with and without a persistent object
 * cache. The last {@see self::FALLBACK_VERSIONS} versions stay readable as a fallback, so
 * clearing (even repeatedly) during an outage doesn't blank pages.
 *
 * @psalm-type Entry = array{data: array<array-key, mixed>, status: int, fetchedAt: int, checkedAt: int}
 */
class ApiCache
{
    /** The oldest data, by fetch time, that may still be shown. */
    public const KEEP_SECONDS = 86400;

    private const FALLBACK_VERSIONS = 5;
    private const KEY_PREFIX = 'wp_ingresso_api_';
    private const VERSION_OPTION = 'wp_ingresso_cache_version';

    /**
     * The entry stored since the last clear.
     *
     * @return Entry|null
     */
    public function get(string $endpoint): ?array
    {
        return $this->read($this->key($endpoint, $this->version()));
    }

    /**
     * The newest entry from the current or one of the previous versions, for a fallback.
     *
     * @return Entry|null
     */
    public function getFallback(string $endpoint): ?array
    {
        foreach ($this->versions() as $version) {
            $entry = $this->read($this->key($endpoint, $version));
            if ($entry !== null) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @param Entry $entry
     * @param int $expiration Seconds until the transient expires.
     */
    public function put(string $endpoint, array $entry, int $expiration): void
    {
        set_transient($this->key($endpoint, $this->version()), $entry, max(1, $expiration));
    }

    public function delete(string $endpoint): void
    {
        foreach ($this->versions() as $version) {
            delete_transient($this->key($endpoint, $version));
        }
    }

    public function clear(): void
    {
        // Autoloaded: it is read on every request that uses the API.
        update_option(self::VERSION_OPTION, $this->version() + 1, true);
    }

    /**
     * @return Entry|null
     */
    private function read(string $key): ?array
    {
        $entry = get_transient($key);
        if (
            !is_array($entry)
            || !isset($entry['data'], $entry['status'], $entry['fetchedAt'], $entry['checkedAt'])
            || !is_array($entry['data'])
            || !is_int($entry['status'])
            || !is_int($entry['fetchedAt'])
            || !is_int($entry['checkedAt'])
        ) {
            return null;
        }

        return [
            'data' => $entry['data'],
            'status' => $entry['status'],
            'fetchedAt' => $entry['fetchedAt'],
            'checkedAt' => $entry['checkedAt'],
        ];
    }

    /**
     * The current version first, then the previous ones.
     *
     * @return list<int>
     */
    private function versions(): array
    {
        $current = $this->version();

        return range($current, max(1, $current - self::FALLBACK_VERSIONS + 1));
    }

    private function key(string $endpoint, int $version): string
    {
        // md5 keeps the transient name short and free of characters from the route.
        return self::KEY_PREFIX . $version . '_' . md5($endpoint);
    }

    private function version(): int
    {
        /** @var mixed $version Anything can be stored in an option. */
        $version = get_option(self::VERSION_OPTION, 1);

        return is_numeric($version) ? max(1, (int) $version) : 1;
    }
}
