=== WP Ingresso ===
Contributors: yeremiloli
Tags: Cinemark, movies, films, Ingresso.com, theaters, premiers, showtime
Requires at least: 6.7
Tested up to: 6.7.1
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Plugin URI: https://github.com/yeremi/wp-ingresso
Author URI: https://www.linkedin.com/in/yeremiloli/

API integration with Ingresso.com for online ticket sales.

== Description ==

The WP Ingresso plugin integrates with the Ingresso.com API to fetch movie data such as titles, descriptions, ratings, and showtime. It dynamically displays the movie data on WordPress pages, offering a modular and scalable solution.

== Installation ==

The plugin uses the **Ingresso API** to fetch movie information.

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

== Frequently Asked Questions ==

= How do I customize the frontend output? =

Copy a file from the plugin's `templates/` folder (`template-ingresso-events.php` for `/cinema`, `template-ingresso-event.php` for a film page) into a `wp-ingresso/` folder in your theme, e.g. `my-theme/wp-ingresso/template-ingresso-event.php`, then customize the HTML as needed. A child theme's copy wins over the parent theme's. Keep the outer `<div class="wp-ingresso">` wrapper: the plugin's base styles only apply inside it. To use the plugin's styles on other pages, return true from the `ingresso_enqueue_styles` filter. The sections of `/cinema` (highlights, now playing, coming soon, and the empty state) and of a film page (film details, showtimes, film unavailable) are in `templates/parts/`; override one in `wp-ingresso/parts/<name>.php` to change it on the page and in its block. For the plugin's images (such as the trailer's play icon) use `Helper::getAsset('play-icon')` (`Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper`) instead of a hard-coded URL.

= Can I show the movie lists on other pages? =

Yes. Add the Now playing, Coming soon or Highlights block (Widgets category) to any post, page or template, and choose how many movies it shows. The Film details and Showtimes blocks show one film: set its Ingresso ID, or leave it empty to show the film of the current /cinema/{id} page. Each block has a Hide when empty setting; with the No movies notice block, a page built from the list blocks shows one notice when all three lists are empty, as /cinema does.

= Does it work with block themes? =

Yes. On a block theme, /cinema and /cinema/{id} use the plugin's Cinema and Cinema: film templates (Appearance → Editor → Templates), built from its blocks inside your theme's header and footer; edit them there. The PHP templates and their overrides only apply to classic themes; overrides of `templates/parts/` apply to both. The templates use your theme's `header` and `footer` template parts; if your theme names them differently, pick them when editing the template.

= Can I use this plugin on multisite installations? =

Yes, this plugin is compatible with WordPress multisite.

= Does it support caching? =

Yes. The movie lists (the endpoints built from your settings) are cached for 10 minutes (change it with the `ingresso_cache_ttl` filter, in seconds, up to 12 hours; 0 turns it off), and a cached copy is shown while the Ingresso API is unavailable. Pages for a single movie and its showtimes are always fetched live. Use Settings → Ingresso → Clear cache to fetch fresh data right away.

= Can I extend the plugin for more external APIs? =

No, the plugin works only with Ingresso.com API client.

== Screenshots ==

1. Admin Settings Page
2. Cinema page.
3. Movie page.

== Changelog ==

= Unreleased =
* First release: film listings, film pages with showtimes, and blocks for both, from Ingresso.com.
* Works with block and classic themes; templates can be edited or overridden.
* Cached lists, with a fallback while the Ingresso API is unavailable.
* Requires WordPress 6.7 or later and PHP 8.2 or later.

The full changelog is in CHANGELOG.md, in the plugin's repository: https://github.com/yeremi/wp-ingresso/blob/main/CHANGELOG.md

== Contributors ==

* yeremiloli (author)

== License ==

GPL 2.0 or later. See LICENSE file for details.
