<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Functions;

use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Infrastructure\WordPress\FilterName;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RouteParameter;

class SessionFunctions
{
    use FilterName;

    /**
     * @return list<ShowTimeByMovie>
     */
    public static function getSessionEventPartnership(): array
    {
        if (!has_filter(self::FILTER_SESSION_BY_EVENT_PARTNERSHIP)) {
            return [];
        }

        $eventId = get_query_var('film_id');
        if (!RouteParameter::isValidId($eventId)) {
            return [];
        }

        return FilterResult::listOf(
            apply_filters(self::FILTER_SESSION_BY_EVENT_PARTNERSHIP, $eventId),
            ShowTimeByMovie::class,
            self::FILTER_SESSION_BY_EVENT_PARTNERSHIP
        );
    }

    public static function sessionExists(string $urlKey): bool
    {
        if (!has_filter(self::FILTER_SESSION_EXISTS)) {
            return false;
        }

        return FilterResult::bool(
            apply_filters(self::FILTER_SESSION_EXISTS, $urlKey),
            self::FILTER_SESSION_EXISTS
        );
    }
}
