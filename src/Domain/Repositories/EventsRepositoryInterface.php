<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Domain\Repositories;

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;

interface EventsRepositoryInterface
{
    public function fetchOne(string $id): ?Event;

    /**
     * True only when the API answered that no event has this id (a 404). False when the
     * event exists or when the API couldn't be asked (timeout, 5xx…), so a failure isn't a 404.
     */
    public function isUnknownEvent(string $id): bool;

    public function fetchAllAvailable(): ?EventList;

    public function fetchAllByCity(): ?EventList;

    public function fetchComingSoon(): ?EventList;
}
