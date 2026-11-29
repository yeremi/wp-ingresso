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

- **WordPress Version**: ^6.5.2.
- **PHP Version**: 8.2 or higher.

---

## FAQ

1. **How do I customize the frontend output?**
   Copy a file from the plugin's `templates/` folder (`template-ingresso-events.php` for `/cinema`, `template-ingresso-event.php` for a film page) into a `wp-ingresso/` folder in your theme, e.g. `my-theme/wp-ingresso/template-ingresso-event.php`, then customize the HTML as needed. A child theme's copy wins over the parent theme's. Keep the outer `<div class="wp-ingresso">` wrapper: the plugin's base styles only apply inside it. To use the plugin's styles on other pages, return true from the `ingresso_enqueue_styles` filter.

2. **Can I use this plugin on multisite installations?**  
   Yes, this plugin is compatible with WordPress multisite.

3. **Does it support caching?**  
   Yes. The movie lists (the endpoints built from your settings) are cached for 10 minutes (change it with the `ingresso_cache_ttl` filter, in seconds, up to 12 hours; 0 turns it off), and a cached copy is shown while the Ingresso API is unavailable. Pages for a single movie and its showtimes are always fetched live. Use *Settings → Ingresso → Clear cache* to fetch fresh data right away.

4. **Can I extend the plugin for more external APIs?**  
   No, the plugin works only with Ingresso.com API client.

---

## License

This plugin is licensed under the **GPL 2.0 or later**.
