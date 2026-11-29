<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Functions;

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\ImageType;
use Yeremi\Ingresso\Domain\ValueObject\Trailer;
use Yeremi\Ingresso\Infrastructure\WordPress\FilterName;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RouteParameter;

class EventFunctions
{
    use FilterName;

    public static function getAllMovies(): EventList
    {
        if (!has_filter(self::FILTER_EVENT_ALL_AVAILABLE)) {
            return new EventList();
        }

        return FilterResult::instance(
            apply_filters(self::FILTER_EVENT_ALL_AVAILABLE, false),
            EventList::class,
            self::FILTER_EVENT_ALL_AVAILABLE
        ) ?? new EventList();
    }

    public static function getPoster(Event $event, ImageType $imageType = ImageType::POSTER_PORTRAIT): string
    {
        if (!has_filter(self::FILTER_EVENT_POSTER)) {
            return '';
        }

        return FilterResult::string(
            apply_filters(self::FILTER_EVENT_POSTER, $event, $imageType),
            self::FILTER_EVENT_POSTER
        );
    }

    /**
     * @return list<Trailer>
     */
    public static function getTrailers(Event $event): array
    {
        if (!has_filter(self::FILTER_EVENT_TRAILER)) {
            return [];
        }

        return FilterResult::listOf(
            apply_filters(self::FILTER_EVENT_TRAILER, $event),
            Trailer::class,
            self::FILTER_EVENT_TRAILER
        );
    }

    public static function getOne(): Event
    {
        if (!has_filter(self::FILTER_EVENT_GET_ONE)) {
            return new Event();
        }

        $eventId = get_query_var('film_id');
        if (!RouteParameter::isValidId($eventId)) {
            return new Event();
        }

        return FilterResult::instance(
            apply_filters(self::FILTER_EVENT_GET_ONE, $eventId),
            Event::class,
            self::FILTER_EVENT_GET_ONE
        ) ?? new Event();
    }
}
