# Changelog

## Unreleased

- Fix: `/cinema` and `/cinema/{id}` no longer 404 after activation or an update until permalinks are re-saved. On each request the plugin checks that WordPress's stored rewrite rules contain its own and flushes when they don't; on deactivation it removes them (ING-8).
- Fix: rewrite rules no longer depend on the order controllers register them, and their hooks and query vars are added once (ING-9).

## 0.1.0

- Initial release.
