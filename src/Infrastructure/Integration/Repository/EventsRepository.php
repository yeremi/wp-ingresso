<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\Integration\Repository;

use Yeremi\Ingresso\Domain\Repositories\EventsRepositoryInterface;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\RouteMapper\Attribute\ApiRoute;

class EventsRepository extends AbstractRepository implements EventsRepositoryInterface
{
    /**
     * Single-event lookups of this request, by id: the controller asks whether the event
     * exists before the template renders it, and both must cost one API request.
     *
     * @var array<string, array{event: Event|null, failure: ApiFailure|null}>
     */
    private array $lookups = [];

    #[ApiRoute('/events/partnership/{partnership}')]
    public function fetchAllAvailable(): ?EventList
    {
        $parameters = [
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchObject(__FUNCTION__, $parameters, EventList::class);
    }

    #[ApiRoute('/events/city/{cityId}/partnership/{partnership}')]
    public function fetchAllByCity(): ?EventList
    {
        $parameters = [
            'cityId' => $this->settingsEntity->getCityId(),
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchObject(__FUNCTION__, $parameters, EventList::class);
    }

    #[ApiRoute('/events/{id}/partnership/{partnership}')]
    public function fetchOne(string $id): ?Event
    {
        return $this->lookUp($id)['event'];
    }

    public function isUnknownEvent(string $id): bool
    {
        // Only a 404: an empty 2xx (e.g. from a proxy) isn't proof that the film doesn't exist.
        return $this->lookUp($id)['failure'] === ApiFailure::NotFound;
    }

    /**
     * @return array{event: Event|null, failure: ApiFailure|null}
     */
    private function lookUp(string $id): array
    {
        if (!isset($this->lookups[$id])) {
            $parameters = [
                'id' => $id,
                'partnership' => $this->settingsEntity->getPartnership(),
            ];
            $failure = null;
            $event = $this->fetchObject('fetchOne', $parameters, Event::class, false, $failure);
            $this->lookups[$id] = ['event' => $event, 'failure' => $failure];
        }

        return $this->lookups[$id];
    }

    #[ApiRoute('/events/coming-soon/partnership/{partnership}')]
    public function fetchComingSoon(): ?EventList
    {
        $parameters = [
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchObject(__FUNCTION__, $parameters, EventList::class);
    }
}
