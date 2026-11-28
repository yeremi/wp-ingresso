# Changelog

## Unreleased

- Fix: a boot failure (an exception or error while building the plugin, a missing `vendor/` folder, or a broken one that throws while autoloading) no longer takes the site down. It is logged and shown as an admin notice to users who can activate plugins (ING-11).
- Fix: a stored setting that isn't a string or an integer (e.g. set with `wp option update --format=json`) no longer throws a TypeError on every request, including wp-admin. It falls back to the default and administrators see a notice (ING-39).
- Fix: `/cinema` and `/cinema/{id}` no longer 404 after activation or an update until permalinks are re-saved. On each request the plugin checks that WordPress's stored rewrite rules contain its own and flushes when they don't; on deactivation it removes them (ING-8).
- Fix: rewrite rules no longer depend on the order controllers register them, and their hooks and query vars are added once (ING-9).

## 0.1.0

- Initial release.
