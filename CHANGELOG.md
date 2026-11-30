# Changelog

All notable changes to this plugin are documented here, in the format of
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Versions follow
[Semantic Versioning](https://semver.org/).

## Unreleased

What the first release will contain. It gets a version and a date only when the plugin is ready to be published on WordPress.org. Requires WordPress 6.7 or later and PHP 8.2 or later.

### Added

- Film listings from Ingresso.com on `/cinema`: highlights, now playing and coming soon, for the city and partnership set in *Settings → Ingresso* (the highlights also for its theaters).
- A page per film at `/cinema/{id}` with its details, trailers and showtimes by day and theater, and a "Buy" link to Ingresso.com for each session. A film Ingresso doesn't know returns the theme's 404 page.
- Blocks for any post, page or template: *Now playing*, *Coming soon* and *Highlights* (with a number of movies), *Film details* and *Showtimes* (a chosen film, or the film of the current page), each with *Hide when empty*, and a *No movies notice* shown when all three lists are empty.
- Block themes: `/cinema` and film pages use the editable *Cinema* and *Cinema: film* templates (Appearance → Editor → Templates) inside the theme's header and footer. Classic themes use the PHP templates.
- Theme overrides: copy a page template from `templates/` into the theme's `wp-ingresso/` folder (classic themes), or a section from `templates/parts/` into `wp-ingresso/parts/` (all themes); see the README.
- Caching: the lists are cached for 10 minutes (`ingresso_cache_ttl` filter), a cached copy up to a day old is shown while the Ingresso API is unavailable, and *Settings → Ingresso* has a "Clear cache" button.
- Accessible markup: one h1 per page, alt texts, age ratings in words, and links that say when they open a new tab.
- Errors never reach visitors: API failures show an empty state and are logged, and a broken install or invalid setting shows an admin notice instead of taking the site down.
