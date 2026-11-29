<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Routing;

use WP;
use WP_Rewrite;

/**
 * The plugin's public URLs, built from the site's home URL so the current request (its
 * trailing slash, query string or path) never leaks into a link.
 */
final class PluginUrls
{
    /** Path of the listing; the rewrite rules are built from it (see config.php). */
    public const BASE = 'cinema';

    /** The film route: `/cinema/{id}`, which sets the `film_id` query var. */
    public const FILM_PATTERN = self::BASE . '/([a-zA-Z0-9-]+)';

    /**
     * Whether this request is the film route. `film_id` is a public query var, so `$_GET` sets it
     * on any URL: only trust it on the route.
     */
    public static function isFilmRequest(): bool
    {
        return isset($GLOBALS['wp'])
            && $GLOBALS['wp'] instanceof WP
            && $GLOBALS['wp']->matched_rule === (new RewriteRule(self::FILM_PATTERN, 'film_id'))->getRegex();
    }

    public static function listing(): string
    {
        return self::url(self::BASE);
    }

    public static function film(string $eventId): string
    {
        return self::url(self::BASE . '/' . rawurlencode($eventId));
    }

    /**
     * With PATHINFO permalinks (`/index.php/%postname%/`) the rules match after `index.php/`,
     * which WordPress keeps in WP_Rewrite::$root.
     */
    private static function url(string $path): string
    {
        $root = isset($GLOBALS['wp_rewrite']) && $GLOBALS['wp_rewrite'] instanceof WP_Rewrite
            ? $GLOBALS['wp_rewrite']->root
            : '';

        return home_url(user_trailingslashit($root . $path));
    }
}
