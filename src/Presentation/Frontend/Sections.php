<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Frontend;

use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\TemplatesFunctions;

/**
 * What each listing section shows: the /cinema page and the blocks use the same data.
 * The lists come from the cached, filter-checked template functions.
 */
final class Sections
{
    public const HIGHLIGHTS_LIMIT = 3;

    public const COMING_SOON_LIMIT = 36;

    /**
     * The lists of this request: the page and several blocks each ask, and each call would
     * read the cache and map the JSON again (or request the API when the cache is off or empty).
     *
     * @var array<string, list<Event|Highlight>>
     */
    private static array $lists = [];

    /**
     * Highlights with an event (partial API data has none to show), shuffled.
     *
     * @return list<Highlight>
     */
    public static function highlights(int $limit = self::HIGHLIGHTS_LIMIT): array
    {
        /** @var list<Highlight> $all */
        $all = self::$lists['highlights'] ??= array_values(array_filter(
            TemplatesFunctions::getHighlightsByCityAndPartnership(),
            static fn (Highlight $highlight): bool => $highlight->getEvent() instanceof Event
        ));
        $highlights = $all;
        shuffle($highlights);

        return self::limit($highlights, $limit);
    }

    /**
     * @param int $limit 0 for all.
     * @return list<Event>
     */
    public static function nowPlaying(int $limit = 0): array
    {
        /** @var list<Event> $all */
        $all = self::$lists['now-playing'] ??= TemplatesFunctions::getNowPlayingByCityAndPartnership();
        return self::limit($all, $limit);
    }

    /**
     * @return list<Event>
     */
    public static function comingSoon(int $limit = self::COMING_SOON_LIMIT): array
    {
        /** @var list<Event> $all */
        $all = self::$lists['coming-soon'] ??= TemplatesFunctions::getSoon();
        return self::limit($all, $limit);
    }

    /**
     * Forgets the lists of this request; for tests.
     */
    public static function reset(): void
    {
        self::$lists = [];
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    private static function limit(array $items, int $limit): array
    {
        return $limit > 0 ? array_slice($items, 0, $limit) : $items;
    }
}
