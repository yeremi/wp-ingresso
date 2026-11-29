<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Functions;

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Infrastructure\WordPress\FilterName;

class TemplatesFunctions
{
    use FilterName;

    /**
     * @return list<Event>
     */
    public static function getSoon(): array
    {
        return self::events(self::FILTER_TEMPLATE_SOON);
    }

    /**
     * @return list<Event>
     */
    public static function getNowPlayingByCityAndPartnership(): array
    {
        return self::events(self::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP);
    }

    /**
     * @return list<Highlight>
     */
    public static function getHighlightsByCityAndPartnership(): array
    {
        $filter = self::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP;
        if (!has_filter($filter)) {
            return [];
        }

        return FilterResult::listOf(apply_filters($filter, false), Highlight::class, $filter);
    }

    /**
     * The items of the EventList a filter returns.
     *
     * @return list<Event>
     */
    private static function events(string $filter): array
    {
        if (!has_filter($filter)) {
            return [];
        }

        $list = FilterResult::instance(apply_filters($filter, false), EventList::class, $filter);
        return $list === null ? [] : FilterResult::listOf($list->getItems(), Event::class, $filter);
    }
}
