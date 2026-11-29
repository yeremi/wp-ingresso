<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Domain\Repositories;

use Yeremi\Ingresso\Domain\ValueObject\GenericSession;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeByTheater;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeDates;

interface SessionsRepositoryInterface
{
    public function fetchOne(string $id): ?GenericSession;

    /** @return list<ShowtimeByTheater> One item per day. */
    public function fetchByCityAndTheater(): array;

    /** @return null|ShowTimeByMovie[] */
    public function fetchByCityAndEvent(string $eventId): ?array;

    /** @return null|ShowTimeByMovie[] */
    public function fetchByEventAndPartnership(string $eventId): ?array;

    /** @return list<ShowtimeDates> One item per day. */
    public function fetchDatedByEvent(string $eventId): array;

    public function fetchSessionExists(string $urlKey): bool;
}
