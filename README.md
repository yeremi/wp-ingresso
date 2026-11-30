![banner-1544x500.png](assets/banner-1544x500.png)

# WP Ingresso

WP Ingresso is a custom WordPress plugin designed to integrate with the Ingresso API, fetching movie data and dynamically displaying it on your WordPress site. 

---

## Installation

The plugin uses the **Ingresso API** to fetch movie information:

### Install via WordPress Dashboard

1. Download the plugin `.zip` file from the plugin repository.
2. Navigate to `Plugins > Add New > Upload Plugin`.
3. Click `Choose File`, select the `.zip` file, and click `Install Now`.
4. After installation, click `Activate` to enable the plugin.
5. Go to `Settings -> Ingresso` and fill the fields accordingly.

### Install via Composer

If you use Composer for managing dependencies:

```bash
composer require wpackagist-plugin/wp-ingresso
```

After that, make sure to activate the plugin from your WordPress dashboard.

---

## Requirements

- **WordPress Version**: 6.7 or later.
- **PHP Version**: 8.2 or higher.

---

## FAQ

1. **How do I customize the frontend output?**
   Copy a file from the plugin's `templates/` folder (`template-ingresso-events.php` for `/cinema`, `template-ingresso-event.php` for a film page) into a `wp-ingresso/` folder in your theme, e.g. `my-theme/wp-ingresso/template-ingresso-event.php`, then customize the HTML as needed. A child theme's copy wins over the parent theme's. Keep the outer `<div class="wp-ingresso">` wrapper: the plugin's base styles only apply inside it. To use the plugin's styles on other pages, return true from the `ingresso_enqueue_styles` filter. The sections of `/cinema` (highlights, now playing, coming soon, and the empty state) and of a film page (film details, showtimes, film unavailable) are in `templates/parts/`; override one in `wp-ingresso/parts/<name>.php` to change it on the page and in its block. For the plugin's images (such as the trailer's play icon) use `Helper::getAsset('play-icon')` (`Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper`) instead of a hard-coded URL.

2. **Can I show the movie lists on other pages?**  
   Yes. Add the *Now playing*, *Coming soon* or *Highlights* block (Widgets category) to any post, page or template, and choose how many movies it shows. The *Film details* and *Showtimes* blocks show one film: set its Ingresso ID, or leave it empty to show the film of the current `/cinema/{id}` page. Each block has a *Hide when empty* setting; with the *No movies notice* block, a page built from the list blocks shows one notice when all three lists are empty, as /cinema does.

3. **Does it work with block themes?**  
   Yes. On a block theme, `/cinema` and `/cinema/{id}` use the plugin's *Cinema* and *Cinema: film* templates (Appearance → Editor → Templates), built from its blocks inside your theme's header and footer; edit them there. The PHP templates and their overrides only apply to classic themes; overrides of `templates/parts/` apply to both. The templates use your theme's `header` and `footer` template parts; if your theme names them differently, pick them when editing the template.

4. **Can I use this plugin on multisite installations?**  
   Yes, this plugin is compatible with WordPress multisite.

5. **Does it support caching?**  
   Yes. The movie lists (the endpoints built from your settings) are cached for 10 minutes (change it with the `ingresso_cache_ttl` filter, in seconds, up to 12 hours; 0 turns it off), and a cached copy is shown while the Ingresso API is unavailable. Pages for a single movie and its showtimes are always fetched live. Use *Settings → Ingresso → Clear cache* to fetch fresh data right away.

6. **Can I extend the plugin for more external APIs?**  
   No, the plugin works only with Ingresso.com API client.

---

## Development

```
composer install && npm ci
composer test            # PHPUnit (unit tests, Brain Monkey)
composer cs-check        # coding standards (inpsyde/php-coding-standards)
composer psalm-check     # static analysis
composer rector-check    # Rector
npm run build:blocks     # build the blocks (resources/blocks → assets/blocks, committed)
npm run env:start        # local WordPress 6.7 on http://localhost:8890 (admin / password); env:stop to stop
npx wp-env run cli wp …  # WP-CLI in it (@wordpress/env is a dev dependency, so npx wp-env works)
```

In wp-env the plugin works with real data without a Brazilian connection: a mu-plugin that only
exists there (`tests/WpEnv/mu-plugins/`) answers the Ingresso API with the recorded fixtures below,
with their statuses (an unknown film is a 404), and fills in the settings they were recorded with
(city 1, partnership `home`, theater 413) when none are saved. Open http://localhost:8890/cinema/.
Only the recorded film (1819, Spartacus) has showtimes; other film pages show "No showtimes are
available", as the API does for a film without sessions.

Ingresso's image CDN is geo-blocked too, so the mu-plugin points every image in the responses
(films, theaters) to a placeholder it serves itself: an SVG in the image's proportions (2:3
posters, 16:9 banners) with the film's title on it. From Brazil, keep the real images with
`npx wp-env run cli wp config set WP_INGRESSO_REAL_IMAGES true --raw`.

The lists are cached for up to a day, so after switching (or after first pulling this change into
a running wp-env) clear them: `npx wp-env run cli wp transient delete --all`.

If film pages say "This movie is not available right now" and the lists show only a cached copy
(or nothing), the mu-plugin isn't loaded. Check with:

```
npx wp-env run cli ls wp-content/mu-plugins   # lists ingresso-api-fixtures.php when it works
```

An empty folder means the Docker mount went stale: checking out a commit without
`tests/WpEnv/mu-plugins/` (anything before it was added) and coming back makes git delete and
recreate the folder, and the running containers keep the deleted one. Restart wp-env; `start`
alone keeps the running containers, and the database is kept either way:

```
npx wp-env stop && npx wp-env start
```

### Real API fixtures

The repository tests also run against real responses of the Ingresso API, stored in
`tests/Fixtures/IngressoApi/` (see its README). The API only answers from Brazil, so these
responses are captured once and kept in the repository; the tests need no network.

Re-capture them when the API changes, from a Brazilian connection (or a VPN with a Brazilian exit):

```
python3 bin/capture-api-fixtures.py tests/Fixtures/IngressoApi
composer test
```

The script only replaces the fixtures when every response has the expected status, so running it
from outside Brazil (403) or with a flaky connection never overwrites the stored ones. Review the
diff before committing: a changed shape or status is exactly what the tests are there to catch.

## License

This plugin is licensed under the **GPL 2.0 or later**.
