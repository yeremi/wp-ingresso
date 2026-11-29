<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\Integration\Repository;

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\GenericSession;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Domain\ValueObject\ImageType;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeByTheater;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeDates;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\AbstractRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\EventsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\SessionsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\TemplatesRepository;
use Yeremi\SchemaMapper\Normalizer\ApiSchemaNormalizer;

/**
 * Real Ingresso API responses (tests/Fixtures/IngressoApi, captured from Brazil, see its README)
 * through the repositories and the real schema-mapper. Each case uses the settings of the capture
 * and checks the repository requests exactly the endpoint that answered it (index.json), so the
 * fixtures are also the routes' contract. Re-capture with bin/capture-api-fixtures.py (ING-59).
 *
 * @covers \Yeremi\Ingresso\Infrastructure\Integration\Repository\AbstractRepository
 */
class RealApiFixturesTest extends RepositoryTestCase
{
    private const FIXTURES = __DIR__ . '/../../../../Fixtures/IngressoApi/';

    /**
     * @dataProvider provideEventLists
     * @param class-string<AbstractRepository> $class
     */
    public function testEventListsMapFully(string $class, string $method, string $fixture): void
    {
        $list = $this->repository($class, $fixture)->{$method}();

        self::assertInstanceOf(EventList::class, $list);
        self::assertNotEmpty($list->getItems());
        self::assertContainsOnlyInstancesOf(Event::class, $list->getItems());
        self::assertNotSame('', $list->getItems()[0]->getTitle());
        $this->assertRequested($fixture);
    }

    /**
     * @return iterable<string, array{class-string<AbstractRepository>, string, string}>
     */
    public static function provideEventLists(): iterable
    {
        yield 'now playing' => [TemplatesRepository::class, 'getNowPlayingByCityAndPartnership', 'nowplaying'];
        yield 'coming soon (template)' => [TemplatesRepository::class, 'getSoon', 'coming-soon'];
        yield 'all events' => [EventsRepository::class, 'fetchAllAvailable', 'events-partnership'];
        yield 'events by city' => [EventsRepository::class, 'fetchAllByCity', 'events-city'];
        yield 'coming soon' => [EventsRepository::class, 'fetchComingSoon', 'events-coming-soon'];
    }

    public function testNowPlayingFilmsHaveThePostersTheTemplatesShow(): void
    {
        /** @var EventList $list */
        $list = $this->repository(TemplatesRepository::class, 'nowplaying')->getNowPlayingByCityAndPartnership();
        $types = array_map(static fn ($image): string => $image->getType(), $list->getItems()[0]->getImages());

        self::assertContains(ImageType::POSTER_PORTRAIT->value, $types);
    }

    public function testComingSoonPremiereDatesAreReadable(): void
    {
        /** @var EventList $list */
        $list = $this->repository(TemplatesRepository::class, 'coming-soon')->getSoon();
        $localDate = $list->getItems()[0]->getPremierDate()?->getLocalDate() ?? '';

        // ISO 8601 as Helper::getReadableDate() expects (ING-25).
        self::assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T/', $localDate);
    }

    public function testHighlightsMapFully(): void
    {
        $highlights = $this->repository(TemplatesRepository::class, 'highlights')->getHighlightsByCityAndPartnership();

        self::assertNotEmpty($highlights);
        self::assertContainsOnlyInstancesOf(Highlight::class, $highlights);
        $this->assertRequested('highlights');
    }

    /**
     * @dataProvider provideHighlightTheaters
     */
    public function testHighlightsAcceptSeveralOrNoTheaters(string $fixture, string $theaters): void
    {
        // ING-27 allows a comma list of theaters; ING-66: highlights without a theater.
        $highlights = $this->repository(TemplatesRepository::class, $fixture, ['theaterId' => $theaters])
            ->getHighlightsByCityAndPartnership();

        self::assertNotEmpty($highlights);
        $this->assertRequested($fixture);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHighlightTheaters(): iterable
    {
        yield 'two theaters' => ['highlights-two-theaters', '413,1692'];
        yield 'no theater' => ['highlights-no-theater', ''];
    }

    public function testAFilmMapsWithItsImages(): void
    {
        $event = $this->repository(EventsRepository::class, 'event')->fetchOne('1819');

        self::assertInstanceOf(Event::class, $event);
        self::assertSame('1819', $event->getId());
        self::assertNotEmpty($event->getImages());
        $this->assertRequested('event');
    }

    public function testAFilmWithTrailersHasYouTubeEmbedUrls(): void
    {
        $event = $this->repository(EventsRepository::class, 'event-with-trailers')->fetchOne('31051');

        self::assertInstanceOf(Event::class, $event);
        self::assertNotEmpty($event->getTrailers());
        // The form Helper::getYouTubeThumbnailUrl() reads.
        self::assertStringContainsString('youtube.com/embed/', $event->getTrailers()[0]->getEmbeddedUrl());
        $this->assertRequested('event-with-trailers');
    }

    /**
     * @dataProvider provideFilmShowtimes
     */
    public function testAFilmsShowtimesMapToDaysWithTheatersAndSessions(string $method, string $fixture): void
    {
        $days = $this->repository(SessionsRepository::class, $fixture)->{$method}('1819');

        self::assertNotEmpty($days);
        self::assertContainsOnlyInstancesOf(ShowTimeByMovie::class, $days);
        $session = $days[0]->getTheaters()[0]->getRooms()[0]->getSessions()[0];
        self::assertMatchesRegularExpression('/\A\d{2}:\d{2}\z/', $session->getTime());
        self::assertStringStartsWith('https://', $session->getSiteUrl());
        $this->assertRequested($fixture);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideFilmShowtimes(): iterable
    {
        yield 'by city and event' => ['fetchByCityAndEvent', 'sessions-city-event'];
        yield 'by event' => ['fetchByEventAndPartnership', 'sessions-event'];
    }

    public function testSessionDatesAreAListOfDays(): void
    {
        // ING-60: was mapped as one object, so it returned null for every real response.
        $days = $this->repository(SessionsRepository::class, 'sessions-dates')->fetchDatedByEvent('1819');

        self::assertNotEmpty($days);
        self::assertContainsOnlyInstancesOf(ShowtimeDates::class, $days);
        $this->assertRequested('sessions-dates');
    }

    public function testSessionsByTheaterAreAListOfDays(): void
    {
        // ING-60: was mapped as one object, so it returned null for every real response.
        $days = $this->repository(SessionsRepository::class, 'sessions-theater')->fetchByCityAndTheater();

        self::assertNotEmpty($days);
        self::assertContainsOnlyInstancesOf(ShowtimeByTheater::class, $days);
        self::assertNotEmpty($days[0]->getMovies());
        $this->assertRequested('sessions-theater');
    }

    public function testASessionMapsWithItsTheaterAndFilm(): void
    {
        // theater and event are objects here; they were declared as strings and failed.
        $session = $this->repository(SessionsRepository::class, 'session')->fetchOne('87797440');

        self::assertInstanceOf(GenericSession::class, $session);
        self::assertNotSame('', $session->getTheater()?->getName() ?? '');
        self::assertSame('1819', $session->getEvent()?->getId());
        $this->assertRequested('session');
    }

    public function testAnUnknownFilmIsUnknownAndNotLogged(): void
    {
        // The API answers 404 (ING-43 relies on it).
        /** @var EventsRepository $repository */
        $repository = $this->failing(EventsRepository::class, 'error-unknown-event');

        self::assertNull($repository->fetchOne('99999999'));
        self::assertTrue($repository->isUnknownEvent('99999999'));
        $this->assertRequested('error-unknown-event');
    }

    public function testSessionExistsFollowsTheRealStatuses(): void
    {
        /** @var SessionsRepository $known */
        $known = $this->failing(SessionsRepository::class, 'session-exists-event-url-key');
        self::assertTrue($known->fetchSessionExists('spartacus'));

        /** @var SessionsRepository $unknown */
        $unknown = $this->failing(SessionsRepository::class, 'error-session-exists-unknown');
        self::assertFalse($unknown->fetchSessionExists('no-such-session-xyz'));
        $this->assertNothingLogged();
    }

    /**
     * @dataProvider provideNoContent
     * @param class-string<AbstractRepository> $class
     */
    public function testAnUnknownCityOrTheaterIsAnEmptyAnswer(string $class, string $method, array $settings, string $fixture): void
    {
        // The API answers 204: the page shows its empty state.
        $repository = $this->failing($class, $fixture, $settings);

        self::assertEmpty($repository->{$method}('99999999'));
        $this->assertRequested($fixture);
    }

    /**
     * @return iterable<string, array{class-string<AbstractRepository>, string, array<string, string>, string}>
     */
    public static function provideNoContent(): iterable
    {
        yield 'city' => [TemplatesRepository::class, 'getNowPlayingByCityAndPartnership', ['cityId' => '999999'], 'error-unknown-city'];
        yield 'theater' => [SessionsRepository::class, 'fetchByCityAndTheater', ['theaterId' => '99999999'], 'error-unknown-theater-sessions'];
        yield 'film without sessions' => [SessionsRepository::class, 'fetchByCityAndEvent', [], 'error-unknown-event-sessions'];
    }

    /**
     * @param class-string<AbstractRepository> $class
     * @param array<string, string> $settings Overrides of the capture's settings.
     */
    private function repository(string $class, string $fixture, array $settings = []): object
    {
        /** @var array<array-key, mixed> $body */
        $body = json_decode((string) file_get_contents(self::FIXTURES . $fixture . '.json'), true, 512, JSON_THROW_ON_ERROR);

        return $this->createRepository($class, $body, $settings + $this->captureSettings(), null, new ApiSchemaNormalizer(skipInvalidListItems: true));
    }

    /**
     * A repository whose API answers with the status the fixture recorded (404, 204, an empty 200).
     *
     * @param class-string<AbstractRepository> $class
     * @param array<string, string> $settings
     */
    private function failing(string $class, string $fixture, array $settings = []): object
    {
        $status = $this->index()['responses'][$fixture]['status'];
        $response = $status === 204 || ($status === 200 && !is_file(self::FIXTURES . $fixture . '.json'))
            ? ApiResponse::failure(ApiFailure::Empty, $status)
            : ApiResponse::failure(ApiFailure::fromStatus($status), $status);

        return $this->createRepository($class, [], $settings + $this->captureSettings(), $response, new ApiSchemaNormalizer(skipInvalidListItems: true));
    }

    /**
     * @return array<string, string>
     */
    private function captureSettings(): array
    {
        $index = $this->index();
        return ['cityId' => $index['city'], 'theaterId' => $index['theater'], 'partnership' => $index['partnership']];
    }

    /**
     * @return array{city: string, theater: string, partnership: string, responses: array<string, array{endpoint: string, status: int}>}
     */
    private function index(): array
    {
        /** @var array{city: string, theater: string, partnership: string, responses: array<string, array{endpoint: string, status: int}>} */
        return json_decode((string) file_get_contents(self::FIXTURES . 'index.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The repository asked for the endpoint that produced the fixture, and logged nothing
     * (no mapping error, no skipped item).
     */
    private function assertRequested(string $fixture): void
    {
        self::assertSame([$this->index()['responses'][$fixture]['endpoint']], $this->requestedEndpoints);
        $this->assertNothingLogged();
    }

    private function assertNothingLogged(): void
    {
        self::assertSame([], $this->loggedMessages(), 'A real response failed to map or lost items.');
    }
}
