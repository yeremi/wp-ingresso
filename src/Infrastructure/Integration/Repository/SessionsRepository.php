<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\Integration\Repository;

use Yeremi\Ingresso\Domain\Repositories\SessionsRepositoryInterface;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Domain\ValueObject\GenericSession;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeByTheater;
use Yeremi\Ingresso\Domain\ValueObject\ShowtimeDates;
use Yeremi\RouteMapper\Attribute\ApiRoute;

class SessionsRepository extends AbstractRepository implements SessionsRepositoryInterface
{
    #[ApiRoute('/sessions/{id}/partnership/{partnership}')]
    public function fetchOne(string $id): ?GenericSession
    {
        $parameters = [
            'id' => $id,
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchObject(__FUNCTION__, $parameters, GenericSession::class, settingsOnly: false);
    }

    /**
     * One item per day: the API returns a JSON array (checked against real responses, ING-60).
     *
     * @return list<ShowtimeByTheater>
     */
    #[ApiRoute('/sessions/city/{cityId}/theater/{theaterId}/partnership/{partnership}')]
    public function fetchByCityAndTheater(): array
    {
        $parameters = [
            'cityId' => $this->settingsEntity->getCityId(),
            'theaterId' => $this->settingsEntity->getTheaterId(),
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchList(__FUNCTION__, $parameters, ShowtimeByTheater::class);
    }

    #[ApiRoute('/sessions/city/{cityId}/event/{eventId}/partnership/{partnership}')]
    public function fetchByCityAndEvent(string $eventId): array
    {
        $parameters = [
            'cityId' => $this->settingsEntity->getCityId(),
            'eventId' => $eventId,
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchList(__FUNCTION__, $parameters, ShowTimeByMovie::class, settingsOnly: false);
    }

    #[ApiRoute('/sessions/event/{eventId}/partnership/{partnership}')]
    public function fetchByEventAndPartnership(string $eventId): array
    {
        $parameters = [
            'eventId' => $eventId,
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchList(__FUNCTION__, $parameters, ShowTimeByMovie::class, settingsOnly: false);
    }

    /**
     * One item per day: the API returns a JSON array (checked against real responses, ING-60).
     *
     * @return list<ShowtimeDates>
     */
    #[ApiRoute('/sessions/city/{cityId}/event/{eventId}/dates/partnership/{partnership}')]
    public function fetchDatedByEvent(string $eventId): array
    {
        $parameters = [
            'cityId' => $this->settingsEntity->getCityId(),
            'eventId' => $eventId,
            'partnership' => $this->settingsEntity->getPartnership(),
        ];

        return $this->fetchList(__FUNCTION__, $parameters, ShowtimeDates::class, settingsOnly: false);
    }

    /**
     * Decided by the status alone: 2xx means it exists (whatever the body), 404 means it
     * doesn't. Any other failure (geo-block, rate limit, timeout) is logged and also returns
     * false, so false means "not confirmed", not "known not to exist".
     */
    #[ApiRoute('/sessions/url-key/{urlKey}/exists')]
    public function fetchSessionExists(string $urlKey): bool
    {
        $route = $this->route(__FUNCTION__, ['urlKey' => $urlKey]);
        if ($route === null) {
            return false;
        }

        $response = $this->dataHandler->send($route);
        $status = $response->getStatus();
        if ($status >= 200 && $status <= 299) {
            return true;
        }

        if ($response->getFailure() !== ApiFailure::NotFound) {
            $this->logRequestFailure(__FUNCTION__, $route, $response);
        }

        return false;
    }
}
