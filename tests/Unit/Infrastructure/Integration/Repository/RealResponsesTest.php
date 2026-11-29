<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\Integration\Repository;

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeByTheater;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeByTheaterEvent;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\EventsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\SessionsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\TemplatesRepository;
use Yeremi\SchemaMapper\Normalizer\ApiSchemaNormalizer;

/**
 * Responses mapped by the real schema-mapper (in skip mode, as config.php builds it), not a mock:
 * what partial or error bodies become.
 *
 * @covers \Yeremi\Ingresso\Infrastructure\Integration\Repository\AbstractRepository
 */
class RealResponsesTest extends RepositoryTestCase
{
    public function testAHighlightWithoutAnEventMapsToANullEvent(): void
    {
        // The events template skips these instead of passing null to getPoster().
        $highlights = $this->templates([[], ['event' => null]])->getHighlightsByCityAndPartnership();

        self::assertCount(2, $highlights);
        self::assertContainsOnlyInstancesOf(Highlight::class, $highlights);
        self::assertNull($highlights[0]->getEvent());
        self::assertNull($highlights[1]->getEvent());
    }

    public function testAnErrorObjectOnAnObjectEndpointMapsToDefaults(): void
    {
        // A 2xx with an error body can't be told apart from data here; it maps to an empty list.
        $list = $this->events(['message' => 'Forbidden'])->fetchAllAvailable();

        self::assertInstanceOf(EventList::class, $list);
        self::assertSame([], $list->getItems());
        self::assertSame([], $this->loggedMessages());
    }

    public function testAnInvalidNestedEventIsDroppedAndTheOthersAreKept(): void
    {
        $list = $this->events([
            'count' => 3,
            'items' => [['id' => '1'], 'not an object', ['id' => '3', 'title' => ['not', 'a', 'string']], ['id' => '4']],
        ])->fetchAllAvailable();

        self::assertInstanceOf(EventList::class, $list);
        self::assertSame(['1', '4'], array_map(static fn (Event $event): string => $event->getId(), $list->getItems()));
        self::assertSame(3, $list->getCount());
        self::assertSame(
            [[
                'EventsRepository::fetchAllAvailable: skipped nested list items that could not be mapped.',
                ['skipped' => 2, 'first' => "items[1]: Invalid item at index 1 for property 'items'. Expected array, got 'string'."],
            ],],
            $this->logger->entries()
        );
    }

    public function testAnInvalidItemTwoLevelsDownDropsOnlyThatItem(): void
    {
        $list = $this->events([
            'items' => [['id' => '1', 'images' => [['url' => 'a.jpg'], 'oops']]],
        ])->fetchAllAvailable();

        self::assertInstanceOf(EventList::class, $list);
        self::assertCount(1, $list->getItems());
        self::assertCount(1, $list->getItems()[0]->getImages());
        self::assertSame(
            ['EventsRepository::fetchAllAvailable: skipped nested list items that could not be mapped.'],
            $this->loggedMessages()
        );
        self::assertStringStartsWith('items[0].images[1]: ', (string) $this->logger->entries()[0][1]['first']);
    }

    public function testNestedSkipsInATopLevelListArePrefixedWithTheItemIndex(): void
    {
        $highlights = $this->templates([
            ['event' => ['id' => '1']],
            ['event' => ['id' => '2'], 'showtimes' => ['not an object']],
        ])->getHighlightsByCityAndPartnership();

        self::assertCount(2, $highlights);
        self::assertSame([], $highlights[1]->getShowtimes());
        self::assertSame(
            ['TemplatesRepository::getHighlightsByCityAndPartnership: skipped nested list items that could not be mapped.'],
            $this->loggedMessages()
        );
        self::assertStringStartsWith('[1].showtimes[0]: ', (string) $this->logger->entries()[0][1]['first']);
    }

    public function testAnInvalidFieldOfTheResponseObjectStillDropsTheResponse(): void
    {
        $list = $this->events(['items' => [['id' => '1']], 'count' => 'many'])->fetchAllAvailable();

        self::assertNull($list);
        self::assertSame(
            ['EventsRepository::fetchAllAvailable: could not map the Ingresso API response.'],
            $this->loggedMessages()
        );
    }

    public function testSkipsAreNotCarriedOverToTheNextResponse(): void
    {
        $repository = $this->events(['items' => [['id' => '1'], 'oops']]);
        $repository->fetchAllAvailable();
        $repository->fetchAllAvailable();

        // One line per response; the second call doesn't repeat the first one's skips twice.
        self::assertSame([1, 1], array_map(
            static fn (array $entry): mixed => $entry[1]['skipped'],
            $this->logger->entries()
        ));
    }

    public function testTheLoggedPathIsCutTo300Bytes(): void
    {
        // A nested list sent as an object: its keys, from the API, end up in the path.
        $this->events(['items' => [str_repeat('k', 1000) => 'oops']])->fetchAllAvailable();

        self::assertSame(300, strlen((string) $this->logger->entries()[0][1]['first']));
    }

    /**
     * The value object's nested lists. The body is one day as an object; whether this endpoint
     * returns one day or a list of days isn't verified (the API is geo-blocked, see ING-42).
     */
    public function testSessionsByTheaterMapTheirNestedLists(): void
    {
        /** @var SessionsRepository $repository */
        $repository = $this->createRepository(
            SessionsRepository::class,
            [
                'date' => '2026-11-29',
                'movies' => [[
                    'id' => '1',
                    'images' => [['url' => 'a.jpg']],
                    'trailers' => [['url' => 'a.mp4']],
                    'accessibilityHubs' => [[]],
                    'completeTags' => [[]],
                    'rooms' => [['name' => 'Room 1', 'sessions' => [['id' => 's1']]]],
                    'sessionTypes' => [['type' => '2D', 'sessions' => [['id' => 's1']]]],
                ],],
            ],
            [],
            null,
            new ApiSchemaNormalizer(skipInvalidListItems: true)
        );

        $day = $repository->fetchByCityAndTheater();

        self::assertInstanceOf(ShowtimeByTheater::class, $day);
        self::assertContainsOnlyInstancesOf(ShowtimeByTheaterEvent::class, $day->getMovies());
        $movie = $day->getMovies()[0];
        self::assertCount(1, $movie->getImages());
        self::assertCount(1, $movie->getTrailers());
        self::assertCount(1, $movie->getAccessibilityHubs());
        self::assertCount(1, $movie->getCompleteTags());
        self::assertCount(1, $movie->getRooms()[0]->getSessions());
        self::assertCount(1, $movie->getSessionTypes()[0]->getGenericSession());
        self::assertSame([], $this->loggedMessages());
    }

    private function events(array $response): EventsRepository
    {
        /** @var EventsRepository */
        return $this->createRepository(EventsRepository::class, $response, [], null, new ApiSchemaNormalizer(skipInvalidListItems: true));
    }

    private function templates(array $response): TemplatesRepository
    {
        /** @var TemplatesRepository */
        return $this->createRepository(TemplatesRepository::class, $response, [], null, new ApiSchemaNormalizer(skipInvalidListItems: true));
    }
}
