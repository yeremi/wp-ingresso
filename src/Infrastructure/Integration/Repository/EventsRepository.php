<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\Integration\Repository;

use Yeremi\Ingresso\Domain\Repositories\EventsRepositoryInterface;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\RouteMapper\Attribute\ApiRoute;

class EventsRepository extends AbstractRepository implements EventsRepositoryInterface
{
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
        $parameters = [
            'id' => $id,
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchObject(__FUNCTION__, $parameters, Event::class, settingsOnly: false);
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
