<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\API;

use ReflectionProperty;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\API\ApiCache;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;
use Yeremi\Ingresso\Infrastructure\API\ApiShape;
use Yeremi\Ingresso\Infrastructure\API\CachedDataHandler;
use Yeremi\Ingresso\Infrastructure\API\DataHandler;
use Yeremi\Ingresso\Tests\Doubles\RecordingLogger;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * ING-13: settings-only endpoints are served from the cache while fresh, and a stale copy is
 * served when the API fails. Everything else goes straight to the API. These tests use the
 * real ApiCache over an in-memory transient store, so what they check is what is stored.
 */
class CachedDataHandlerTest extends TestCase
{
    private const START = 1_000_000;
    private const ENDPOINT = '/events/partnership/p';

    private DataHandler&MockObject $dataHandler;
    private ApiCache $cache;
    private RecordingLogger $logger;
    private int $now = self::START;

    /** @var array<string, array{mixed, int}> value and expiry time */
    private array $transients = [];

    /** @var array<string, mixed> */
    private array $options = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        $this->now = self::START;
        $this->transients = [];
        $this->options = [];
        when('get_transient')->alias(function (string $key): mixed {
            [$value, $expiresAt] = $this->transients[$key] ?? [false, 0];
            return $expiresAt > $this->now ? $value : false;
        });
        when('set_transient')->alias(function (string $key, mixed $value, int $expiration): bool {
            $this->transients[$key] = [$value, $this->now + $expiration];
            return true;
        });
        when('delete_transient')->alias(function (string $key): bool {
            unset($this->transients[$key]);
            return true;
        });
        when('get_option')->alias(fn (string $name, mixed $default = false): mixed => $this->options[$name] ?? $default);
        when('update_option')->alias(function (string $name, mixed $value): bool {
            $this->options[$name] = $value;
            return true;
        });
        $this->dataHandler = $this->createMock(DataHandler::class);
        $this->cache = new ApiCache();
        $this->logger = new RecordingLogger();
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testEndpointsWithVisitorInputAreNeverCached(): void
    {
        $this->api(ApiResponse::success(['id' => '24521'], 200));

        $this->handler()->send('/events/24521/partnership/p');

        self::assertSame([], $this->transients);
    }

    public function testAFreshEntryIsServedWithoutRequestingTheApi(): void
    {
        $this->api(ApiResponse::success(['items' => ['a']], 200));
        $this->send();

        $this->now += 599;
        $this->dataHandler->expects(self::never())->method('send');

        self::assertSame(['items' => ['a']], $this->send()->getData());
    }

    public function testAnExpiredEntryIsRefreshed(): void
    {
        $this->responses(
            ApiResponse::success(['items' => ['old']], 200),
            ApiResponse::success(['items' => ['new']], 200),
        );
        $this->send();
        $this->now += 600;

        self::assertSame(['items' => ['new']], $this->send()->getData());
    }

    public function testAnEntryFromAServerWhoseClockRunsAheadIsNotFresh(): void
    {
        $this->now = self::START + 3600;
        $this->api(ApiResponse::success(['items' => ['future']], 200));
        $this->send();
        $this->now = self::START;

        $this->responsesAfterReset(ApiResponse::success(['items' => ['now']], 200));

        self::assertSame(['items' => ['now']], $this->send()->getData());
    }

    /**
     * @dataProvider outages
     */
    public function testAStaleCopyIsServedWhenTheApiFails(ApiResponse $failure): void
    {
        $this->responses(ApiResponse::success(['items' => ['cached']], 200), $failure);
        $this->send();
        $this->now += 3600;

        $response = $this->send();

        self::assertTrue($response->isSuccess());
        self::assertSame(['items' => ['cached']], $response->getData());
        self::assertCount(1, $this->logger->messages());
    }

    public static function outages(): array
    {
        return [
            'timeout' => [ApiResponse::failure(ApiFailure::Transport)],
            'server error' => [ApiResponse::failure(ApiFailure::ServerError, 503)],
            'rate limited' => [ApiResponse::failure(ApiFailure::RateLimited, 429)],
            'geo-blocked' => [ApiResponse::failure(ApiFailure::ClientError, 403)],
            'cut-off body' => [ApiResponse::failure(ApiFailure::InvalidBody, 200, 'Syntax error')],
        ];
    }

    public function testDuringAnOutageTheApiIsAskedAtMostOnceAMinute(): void
    {
        $this->responses(
            ApiResponse::success(['items' => ['cached']], 200),
            ApiResponse::failure(ApiFailure::ServerError, 503),
        );
        $this->send();
        $this->now += 3600;
        $this->send();

        $this->now += 59;
        self::assertSame(['items' => ['cached']], $this->send()->getData(), 'Served without a request.');
    }

    public function testTheStaleCopyExpiresADayAfterItWasFetchedEvenDuringALongOutage(): void
    {
        $this->dataHandler->method('send')->willReturnOnConsecutiveCalls(
            ApiResponse::success(['items' => ['cached']], 200),
            ...array_fill(0, 100, ApiResponse::failure(ApiFailure::ServerError, 503))
        );
        $this->send();

        // Fails every few hours for a day: the copy is re-stored each time, but keeps its age.
        foreach ([3600, 6 * 3600, 12 * 3600, 23 * 3600] as $offset) {
            $this->now = self::START + $offset;
            self::assertTrue($this->send()->isSuccess(), "Served at +{$offset}s");
        }

        $this->now = self::START + 86400;
        self::assertFalse($this->send()->isSuccess(), 'Not served once a day old.');
        self::assertStringContainsString('"ageSeconds":82800', json_encode($this->lastContext()) ?: '');
    }

    /**
     * On a list endpoint, a 2xx error object can't be data. (On an object endpoint it can't be
     * told apart from data, so it is cached like any object.)
     */
    public function testAnErrorObjectOnAListEndpointNeverReplacesTheGoodCopy(): void
    {
        $this->responses(
            ApiResponse::success([['id' => 'good']], 200),
            ApiResponse::success(['message' => 'x'], 200),
            ApiResponse::failure(ApiFailure::ServerError, 503),
        );
        $this->send(ApiShape::List);
        $this->now += 600;

        self::assertSame([['id' => 'good']], $this->send(ApiShape::List)->getData(), 'The error object is not served.');
        $this->now += 61;
        self::assertSame([['id' => 'good']], $this->send(ApiShape::List)->getData(), 'Nor stored.');
    }

    /**
     * @dataProvider noLongerTrue
     */
    public function testTheCopyIsDeletedWhenTheApiSaysItIsGoneOrEmpty(ApiResponse $response): void
    {
        $this->responses(
            ApiResponse::success(['items' => ['old']], 200),
            $response,
            ApiResponse::failure(ApiFailure::ServerError, 503),
        );
        $this->send();
        $this->now += 600;

        self::assertSame($response, $this->send());
        $this->now += 600;
        self::assertFalse($this->send()->isSuccess(), 'No stale copy left to serve.');
    }

    public static function noLongerTrue(): array
    {
        return [
            'not found' => [ApiResponse::failure(ApiFailure::NotFound, 404)],
            'no content' => [ApiResponse::failure(ApiFailure::Empty, 204)],
        ];
    }

    public function testRepeatedClearsDuringAnOutageKeepAFallback(): void
    {
        $this->responses(
            ApiResponse::success(['items' => ['cached']], 200),
            ApiResponse::failure(ApiFailure::ServerError, 503),
        );
        $this->send();
        $this->cache->clear();
        $this->cache->clear(); // e.g. a reload that re-posts the form

        self::assertSame(['items' => ['cached']], $this->send()->getData());
    }

    /**
     * @dataProvider ttls
     */
    public function testTheTtlCanBeFiltered(mixed $ttl, int $ageSeconds, bool $requested): void
    {
        expectApplied(CachedDataHandler::FILTER_TTL)->with(600, self::ENDPOINT)->andReturn($ttl);
        $this->api(ApiResponse::success(['id' => '1'], 200));
        $this->send();
        $this->now += $ageSeconds;

        $this->responsesAfterReset(ApiResponse::success(['id' => '2'], 200));
        self::assertSame($requested ? ['id' => '2'] : ['id' => '1'], $this->send()->getData());
    }

    public static function ttls(): array
    {
        return [
            'longer ttl, still fresh' => [3600, 1800, false],
            'capped at 12 hours' => [10 * 86400, 43200, true],
            'not a number uses the default' => ['soon', 599, false],
        ];
    }

    /**
     * @dataProvider cacheOff
     */
    public function testATtlOfZeroTurnsTheCacheOff(mixed $ttl): void
    {
        expectApplied(CachedDataHandler::FILTER_TTL)->andReturn($ttl);
        $this->api(ApiResponse::success(['id' => '1'], 200));

        $this->send();

        self::assertSame([], $this->transients);
    }

    public static function cacheOff(): array
    {
        return ['zero' => [0], 'negative' => [-5]];
    }

    private function send(ApiShape $shape = ApiShape::Object): ApiResponse
    {
        return $this->handler()->send(self::ENDPOINT, $shape);
    }

    private function api(ApiResponse $response): void
    {
        $this->dataHandler->method('send')->willReturn($response);
    }

    private function responses(ApiResponse ...$responses): void
    {
        $this->dataHandler->method('send')->willReturnOnConsecutiveCalls(...$responses);
    }

    /**
     * A new mock, for a test that already configured the first one.
     */
    private function responsesAfterReset(ApiResponse $response): void
    {
        $this->dataHandler = $this->createMock(DataHandler::class);
        $this->dataHandler->method('send')->willReturn($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function lastContext(): array
    {
        $errors = (new ReflectionProperty(RecordingLogger::class, 'errors'))->getValue($this->logger);
        return is_array($errors) && $errors !== [] ? (array) end($errors)[1] : [];
    }

    private function handler(): CachedDataHandler
    {
        return new CachedDataHandler($this->dataHandler, $this->cache, $this->logger, fn (): int => $this->now);
    }
}
