# Changelog

## Unreleased

- Internal: eight lists of `ShowtimeByTheater`, `ShowtimeByTheaterEvent` and `GenericTheaterSessionType` were declared without `isArray: true`, so these value objects couldn't be mapped when the lists had items. Nothing in the plugin uses them yet. A test now checks the `#[ApiSchema]` declarations of every value object. Requires `yeremi/schema-mapper` 2.1.1, which reports such declarations clearly (ING-42).
- Fix: one malformed movie (or image, showtime, …) inside a list from the Ingresso API no longer empties the whole section, such as "now playing" or "coming soon". It is dropped and logged with its position in the response, and the other items are shown. Requires `yeremi/schema-mapper` 2.1 (ING-35).
- Feature: the movie lists from the Ingresso API (endpoints built from the settings only) are cached in transients, or the object cache when the site has one. They are fresh for 10 minutes (filter `ingresso_cache_ttl`, up to 12 hours, 0 = off). While the API fails, a cached copy up to a day old is shown instead of an empty page, and the API is retried at most once a minute per list. A single movie and its showtimes are always fetched live. *Settings → Ingresso* has a "Clear cache" button; the previous copy stays available as a fallback (ING-13).
- Fix: the plugin's stylesheet no longer resets the theme on every page. Tailwind's preflight (which set every `h1`–`h6` to `font-size: inherit` and reset images and lists site-wide) is off; the few resets the templates need are scoped to a `.wp-ingresso` wrapper. The stylesheet is only enqueued on the plugin's pages; themes can request it with the `ingresso_enqueue_styles` filter. **Theme overrides** copied from an earlier version must wrap their markup in `<div class="wp-ingresso">` to keep the base styles (ING-36).
- Fix: API errors are no longer printed to visitors (before the page's `<!doctype html>`, with internal error text). They are logged, at most once every 10 minutes per kind, and pages show a translated empty state (ING-14).
- Fix: only 2xx responses with a JSON object or array are treated as data. 403 (geo-blocked), 429, 5xx, timeouts and invalid bodies no longer reach the normalizer, which crashed list pages with a TypeError and made `sessionExists()` return true. Requests have a 5 s timeout and a 5 MB response limit, and `sslverify` is a request option again, not a header. Route and mapping errors are logged instead of fataling the page. `sessionExists()` is decided by the HTTP status (ING-15).
- Fix: a boot failure (an exception or error while building the plugin, a missing `vendor/` folder, or a broken one that throws while autoloading) no longer takes the site down. It is logged and shown as an admin notice to users who can activate plugins (ING-11).
- Fix: a stored setting that isn't a string or an integer (e.g. set with `wp option update --format=json`) no longer throws a TypeError on every request, including wp-admin. It falls back to the default and administrators see a notice (ING-39).
- Fix: `/cinema` and `/cinema/{id}` no longer 404 after activation or an update until permalinks are re-saved. On each request the plugin checks that WordPress's stored rewrite rules contain its own and flushes when they don't; on deactivation it removes them (ING-8).
- Fix: rewrite rules no longer depend on the order controllers register them, and their hooks and query vars are added once (ING-9).

## 0.1.0

- Initial release.
