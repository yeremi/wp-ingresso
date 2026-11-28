<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\Integration\Repository;

use TypeError;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;
use Yeremi\Ingresso\Infrastructure\API\ApiShape;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\EventsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\SessionsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\TemplatesRepository;
use Yeremi\SchemaMapper\Exceptions\InvalidMappingException;

/**
 * Repositories never throw: failures are logged and reported as no data (ING-15).
 *
 * @covers \Yeremi\Ingresso\Infrastructure\Integration\Repository\AbstractRepository
 */
class RepositoryFailuresTest extends RepositoryTestCase
{
    public function testNoDataIsNullWithoutLogging(): void
    {
        $repository = $this->sessions([]);

        self::assertNull($repository->fetchOne('1'));
        self::assertSame([], $repository->fetchByEventAndPartnership('1'));
        self::assertSame([], $this->loggedMessages());
    }

    public function testAnErrorObjectOnAListEndpointIsEmptyAndLogged(): void
    {
        // Used to reach `fn (array $data)` with "Forbidden" and throw a TypeError.
        $this->normalizer->expects(self::never())->method('normalize');

        $result = $this->sessions(['message' => 'Forbidden', 'status' => 403])->fetchByEventAndPartnership('1');

        self::assertSame([], $result);
        self::assertSame(['SessionsRepository::fetchByEventAndPartnership: the Ingresso API returned an object where a list was expected.'], $this->loggedMessages());
    }

    public function testItemsThatAreNotObjectsAreSkipped(): void
    {
        $item = new ShowTimeByMovie();
        $this->normalizer->expects(self::once())->method('normalize')->with(['date' => 'd'])->willReturn($item);

        $result = $this->sessions([null, 'x', 1, ['date' => 'd']])->fetchByEventAndPartnership('1');

        self::assertSame([$item], $result);
        self::assertSame(
            ['SessionsRepository::fetchByEventAndPartnership: skipped list items that could not be mapped.'],
            $this->loggedMessages(),
            'One line per response, not per item.'
        );
    }

    public function testItemsThatCannotBeMappedAreSkippedAndLogged(): void
    {
        $item = new ShowTimeByMovie();
        $this->normalizer->method('normalize')->willReturnCallback(
            static fn (array $data): object => $data === ['date' => 'bad']
                ? throw new InvalidMappingException('Invalid type for parameter \'date\'.')
                : $item
        );

        $result = $this->sessions([['date' => 'bad'], ['date' => 'd']])->fetchByEventAndPartnership('1');

        self::assertSame([$item], $result);
        self::assertSame(
            ['SessionsRepository::fetchByEventAndPartnership: skipped list items that could not be mapped.'],
            $this->loggedMessages()
        );
    }

    public function testAnObjectThatCannotBeMappedIsNullAndLogged(): void
    {
        $this->normalizer->method('normalize')->willThrowException(new TypeError('Cannot assign string'));

        self::assertNull($this->sessions(['id' => '1'])->fetchOne('1'));
        self::assertSame(['SessionsRepository::fetchOne: could not map the Ingresso API response.'], $this->loggedMessages());
    }

    public function testAListOnAnObjectEndpointIsNullAndLogged(): void
    {
        $this->normalizer->expects(self::never())->method('normalize');

        self::assertNull($this->sessions([['id' => '1']])->fetchOne('1'));
        self::assertSame(['SessionsRepository::fetchOne: the Ingresso API returned a list where an object was expected.'], $this->loggedMessages());
    }

    public function testARouteThatCannotBeBuiltIsNotRequestedAndIsLogged(): void
    {
        // route-mapper rejects values that become a dot segment.
        $repository = $this->createRepository(SessionsRepository::class, ['id' => '1'], [
            'partnership' => '..',
        ]);

        self::assertNull($repository->fetchOne('1'));
        self::assertSame([], $this->requestedEndpoints);
        self::assertSame(['SessionsRepository::fetchOne: could not build the Ingresso API route.'], $this->loggedMessages());
    }

    public function testA404OnASettingsOnlyEndpointIsLogged(): void
    {
        // e.g. a wrong partnership: every list is empty, and the log says why.
        $repository = $this->createRepository(EventsRepository::class, [], [], ApiResponse::failure(ApiFailure::NotFound, 404));

        self::assertNull($repository->fetchAllAvailable());
        self::assertSame(['EventsRepository::fetchAllAvailable: Ingresso API request failed: not found.'], $this->loggedMessages());
    }

    /**
     * @dataProvider lookupsByVisitorInput
     */
    public function testA404OnALookupByVisitorInputIsNotLogged(string $method): void
    {
        $repository = $this->createRepository(SessionsRepository::class, [], [], ApiResponse::failure(ApiFailure::NotFound, 404));

        $repository->{$method}('24521');

        self::assertSame([], $this->loggedMessages());
    }

    public static function lookupsByVisitorInput(): array
    {
        return [
            ['fetchOne'],
            ['fetchByCityAndEvent'],
            ['fetchByEventAndPartnership'],
            ['fetchDatedByEvent'],
        ];
    }

    public function testOtherFailuresAreLoggedUnderTheMethodName(): void
    {
        $repository = $this->createRepository(SessionsRepository::class, [], [], ApiResponse::failure(ApiFailure::ClientError, 403, '{"title":"Forbidden"}'));

        self::assertSame([], $repository->fetchByEventAndPartnership('1'));
        self::assertSame(
            ['SessionsRepository::fetchByEventAndPartnership: Ingresso API request failed: client error.'],
            $this->loggedMessages()
        );
    }

    /**
     * Visitor input must never reach the cache: random ids would fill it (ING-13).
     *
     * @dataProvider cacheability
     */
    public function testOnlySettingsOnlyEndpointsMayBeCached(string $class, string $method, array $arguments, ?ApiShape $cacheAs): void
    {
        $repository = $this->createRepository($class, []);

        $repository->{$method}(...$arguments);

        self::assertSame([$cacheAs], $this->cacheableRequests);
    }

    public static function cacheability(): array
    {
        return [
            'all events' => [EventsRepository::class, 'fetchAllAvailable', [], ApiShape::Object],
            'events by city' => [EventsRepository::class, 'fetchAllByCity', [], ApiShape::Object],
            'coming soon' => [EventsRepository::class, 'fetchComingSoon', [], ApiShape::Object],
            'now playing' => [TemplatesRepository::class, 'getNowPlayingByCityAndPartnership', [], ApiShape::Object],
            'soon' => [TemplatesRepository::class, 'getSoon', [], ApiShape::Object],
            'highlights' => [TemplatesRepository::class, 'getHighlightsByCityAndPartnership', [], ApiShape::List],
            'sessions by theater' => [SessionsRepository::class, 'fetchByCityAndTheater', [], ApiShape::Object],
            'one event' => [EventsRepository::class, 'fetchOne', ['24521'], null],
            'one session' => [SessionsRepository::class, 'fetchOne', ['1'], null],
            'sessions by event' => [SessionsRepository::class, 'fetchByEventAndPartnership', ['24521'], null],
            'sessions by city and event' => [SessionsRepository::class, 'fetchByCityAndEvent', ['24521'], null],
            'session dates' => [SessionsRepository::class, 'fetchDatedByEvent', ['24521'], null],
            'session exists' => [SessionsRepository::class, 'fetchSessionExists', ['url-key'], null],
        ];
    }

    public function testNoContentIsAnEmptyAnswerAndNotLogged(): void
    {
        $repository = $this->createRepository(EventsRepository::class, [], [], ApiResponse::failure(ApiFailure::Empty, 204));

        self::assertNull($repository->fetchAllAvailable());
        self::assertSame([], $this->loggedMessages());
    }

    private function sessions(array $response): SessionsRepository
    {
        /** @var SessionsRepository */
        return $this->createRepository(SessionsRepository::class, $response);
    }
}
