<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

use Closure;
use Yeremi\Ingresso\Infrastructure\Logging\LoggerInterface;

/**
 * Serves cacheable API responses from {@see ApiCache} while they are fresh, and a stale copy
 * (at most {@see ApiCache::KEEP_SECONDS} old) when the API fails, so the plugin's pages stay
 * fast and keep their content during an outage.
 *
 * Only endpoints built from the plugin's settings are cacheable (a handful: the /cinema lists).
 * Endpoints with visitor input, such as an event id from the URL, or the session check,
 * always go to the API.
 *
 * @psalm-import-type Entry from ApiCache
 */
class CachedDataHandler implements DataHandlerInterface
{
    public const FILTER_TTL = 'ingresso_cache_ttl';
    private const DEFAULT_TTL = 600;

    /** At most half the keep window, so there is always time to serve a fallback. */
    private const MAX_TTL = ApiCache::KEEP_SECONDS / 2;

    /**
     * After a failure, the stale copy is served without asking the API for this long,
     * so every page view during an outage doesn't wait for a timeout.
     */
    private const RETRY_SECONDS = 60;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param (Closure(): int)|null $clock Returns the current Unix time; for tests.
     */
    public function __construct(
        private readonly DataHandler $dataHandler,
        private readonly ApiCache $cache,
        private readonly LoggerInterface $logger,
        ?Closure $clock = null,
    ) {

        $this->clock = $clock ?? static fn (): int => time();
    }

    public function send(string $endpoint, ?ApiShape $cacheAs = null): ApiResponse
    {
        $ttl = $cacheAs === null ? 0 : $this->ttl($endpoint);
        if ($cacheAs === null || $ttl === 0) {
            return $this->dataHandler->send($endpoint);
        }

        $now = ($this->clock)();
        $cached = $this->cache->get($endpoint);
        if ($cached !== null && $this->isFresh($cached, $now, $ttl)) {
            return ApiResponse::success($cached['data'], $cached['status']);
        }

        $response = $this->dataHandler->send($endpoint);
        if ($response->isSuccess() && $cacheAs->matches($response->getData())) {
            $this->cache->put(
                $endpoint,
                [
                    'data' => $response->getData(),
                    'status' => $response->getStatus(),
                    'fetchedAt' => $now,
                    'checkedAt' => $now,
                ],
                ApiCache::KEEP_SECONDS
            );
            return $response;
        }

        $failure = $response->getFailure();
        if ($failure === ApiFailure::NotFound || $failure === ApiFailure::Empty) {
            // Gone, or no content: the old copy is no longer true.
            $this->cache->delete($endpoint);
            return $response;
        }

        // An outage, an invalid or cut-off body, or a 2xx of the wrong shape (an error object).
        return $this->fallback($endpoint, $response, $now, $ttl);
    }

    private function fallback(string $endpoint, ApiResponse $response, int $now, int $ttl): ApiResponse
    {
        $fallback = $this->cache->getFallback($endpoint);
        $age = $fallback === null ? 0 : $now - $fallback['fetchedAt'];
        if ($fallback === null || $age < 0 || $age >= ApiCache::KEEP_SECONDS) {
            return $response;
        }

        $failure = $response->getFailure();
        $this->logger->error(
            sprintf(
                'Ingresso API request failed (%s); serving a cached copy.',
                $failure === null ? 'unexpected shape' : $failure->value
            ),
            [
                'endpoint' => $endpoint,
                'status' => $response->getStatus(),
                'detail' => $response->getDetail(),
                'ageSeconds' => $age,
            ]
        );

        // Serve it without asking the API again for a minute; keep the true fetch time, so the
        // copy still expires KEEP_SECONDS after it was fetched.
        $this->cache->put(
            $endpoint,
            ['checkedAt' => $now - $ttl + self::RETRY_SECONDS] + $fallback,
            ApiCache::KEEP_SECONDS - $age
        );

        return ApiResponse::success($fallback['data'], $fallback['status']);
    }

    /**
     * @param Entry $entry
     */
    private function isFresh(array $entry, int $now, int $ttl): bool
    {
        $age = $now - $entry['checkedAt'];
        // A negative age is an entry from a server whose clock runs ahead: not fresh.
        return $age >= 0 && $age < $ttl;
    }

    private function ttl(string $endpoint): int
    {
        /**
         * Seconds a response of a settings-only endpoint is served from the cache before it
         * is requested again, at most 12 hours. 0 turns the cache off.
         *
         * @param int $ttl
         * @param string $endpoint
         */
        /** @var mixed $ttl Filters can return anything. */
        $ttl = apply_filters(self::FILTER_TTL, self::DEFAULT_TTL, $endpoint);

        return is_numeric($ttl) ? min(self::MAX_TTL, max(0, (int) $ttl)) : self::DEFAULT_TTL;
    }
}
