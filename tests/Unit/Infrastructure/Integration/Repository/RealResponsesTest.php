<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\Integration\Repository;

use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\EventsRepository;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\TemplatesRepository;
use Yeremi\SchemaMapper\Normalizer\ApiSchemaNormalizer;

/**
 * Responses mapped by the real schema-mapper, not a mock: what partial or error bodies become.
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

    /**
     * Known schema-mapper limitation, not a contract: nested lists are mapped all or nothing,
     * so one bad event empties a whole section. When schema-mapper skips bad nested items,
     * change this test to expect the valid ones.
     */
    public function testKnownLimitationOneUnmappableNestedEventDropsTheWholeList(): void
    {
        $list = $this->events(['items' => [['id' => '1'], 'not an object']])->fetchAllAvailable();

        self::assertNull($list);
        self::assertSame(
            ['EventsRepository::fetchAllAvailable: could not map the Ingresso API response.'],
            $this->loggedMessages()
        );
    }

    private function events(array $response): EventsRepository
    {
        /** @var EventsRepository */
        return $this->createRepository(EventsRepository::class, $response, [], null, new ApiSchemaNormalizer());
    }

    private function templates(array $response): TemplatesRepository
    {
        /** @var TemplatesRepository */
        return $this->createRepository(TemplatesRepository::class, $response, [], null, new ApiSchemaNormalizer());
    }
}
