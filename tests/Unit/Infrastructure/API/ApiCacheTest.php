<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\API;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\API\ApiCache;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class ApiCacheTest extends TestCase
{
    private const ENTRY = ['data' => ['id' => '1'], 'status' => 200, 'fetchedAt' => 1000, 'checkedAt' => 1000];

    /** @var array<string, array{mixed, int}> */
    private array $transients = [];

    /** @var array<string, mixed> */
    private array $options = [];

    /** @var array<string, bool|null> */
    private array $autoload = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        $this->transients = [];
        $this->options = [];
        $this->autoload = [];
        when('get_transient')->alias(fn (string $key): mixed => $this->transients[$key][0] ?? false);
        when('set_transient')->alias(function (string $key, mixed $value, int $expiration): bool {
            $this->transients[$key] = [$value, $expiration];
            return true;
        });
        when('delete_transient')->alias(function (string $key): bool {
            unset($this->transients[$key]);
            return true;
        });
        when('get_option')->alias(fn (string $name, mixed $default = false): mixed => $this->options[$name] ?? $default);
        when('update_option')->alias(function (string $name, mixed $value, ?bool $autoload = null): bool {
            $this->options[$name] = $value;
            $this->autoload[$name] = $autoload;
            return true;
        });
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testStoresAndReturnsAnEntryWithTheGivenExpiration(): void
    {
        $cache = new ApiCache();
        $cache->put('/events/1', self::ENTRY, 3600);

        self::assertSame(self::ENTRY, $cache->get('/events/1'));
        self::assertSame([3600], array_column($this->transients, 1));
        self::assertNull($cache->get('/events/2'));
    }

    public function testKeysAreShortAndDoNotContainTheRoute(): void
    {
        (new ApiCache())->put('/templates/highlights/1/partnership/p?theatersIds=7,8', self::ENTRY, 60);

        $key = (string) array_key_first($this->transients);
        self::assertMatchesRegularExpression('/\\Awp_ingresso_api_1_[0-9a-f]{32}\\z/', $key);
    }

    public function testClearingMakesEntriesUnreachableExceptAsAFallback(): void
    {
        $cache = new ApiCache();
        $cache->put('/events/1', self::ENTRY, 60);

        $cache->clear();

        self::assertNull($cache->get('/events/1'));
        self::assertSame(self::ENTRY, $cache->getFallback('/events/1'));
        self::assertSame(2, $this->options['wp_ingresso_cache_version']);
        self::assertTrue($this->autoload['wp_ingresso_cache_version'], 'Read on every request.');
    }

    public function testTheFallbackLooksBackFiveVersions(): void
    {
        $cache = new ApiCache();
        $cache->put('/events/1', self::ENTRY, 60);
        for ($i = 0; $i < 4; $i++) {
            $cache->clear();
        }
        self::assertSame(self::ENTRY, $cache->getFallback('/events/1'));

        $cache->clear();
        self::assertNull($cache->getFallback('/events/1'));
    }

    public function testTheFallbackPrefersTheCurrentCopy(): void
    {
        $cache = new ApiCache();
        $cache->put('/events/1', self::ENTRY, 60);
        $cache->clear();
        $cache->put('/events/1', ['data' => ['id' => 'new']] + self::ENTRY, 60);

        self::assertSame(['id' => 'new'], $cache->getFallback('/events/1')['data'] ?? null);
    }

    public function testDeleteRemovesTheEntryFromEveryFallbackVersion(): void
    {
        $cache = new ApiCache();
        $cache->put('/events/1', self::ENTRY, 60);
        $cache->clear();
        $cache->put('/events/1', self::ENTRY, 60);

        $cache->delete('/events/1');

        self::assertNull($cache->get('/events/1'));
        self::assertNull($cache->getFallback('/events/1'));
    }

    /**
     * @dataProvider corruptEntries
     */
    public function testACorruptEntryIsAMiss(mixed $entry): void
    {
        $this->transients['wp_ingresso_api_1_' . md5('/events/1')] = [$entry, 60];

        self::assertNull((new ApiCache())->get('/events/1'));
    }

    public static function corruptEntries(): array
    {
        return [
            'string' => ['x'],
            'missing data' => [['status' => 200, 'fetchedAt' => 1, 'checkedAt' => 1]],
            'data not an array' => [['data' => 'x', 'status' => 200, 'fetchedAt' => 1, 'checkedAt' => 1]],
            'status not an int' => [['data' => [], 'status' => '200', 'fetchedAt' => 1, 'checkedAt' => 1]],
            'old format without checkedAt' => [['data' => [], 'status' => 200, 'storedAt' => 1]],
        ];
    }
}
