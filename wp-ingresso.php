<?php

/**
 * Plugin Name: WP Ingresso
 * Plugin URI:  https://github.com/yeremi/wp-ingresso
 * Description: API integration with Ingresso.com for online ticket sales.
 * Version:     0.1.0
 * Author:      Yeremi Loli <yeremiloli@yahoo.com>
 * Author URI:  https://www.linkedin.com/in/yeremiloli/
 * Text Domain: wp-ingresso
 * Domain Path: /languages
 * License:     GPL v2 or later
 * Requires at least: 6.7
 * Requires PHP: 8.2
 */

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects

namespace Yeremi\Ingresso;

use Throwable;
use Yeremi\Ingresso\Infrastructure\DependencyInjection\ContainerManager;
use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventsPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Filters\EventsHookHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Filters\PassportPromotionHookHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Filters\SessionsHookHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Filters\TemplatesHookHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Filters\TheatersHookHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRulesLifecycle;
use Yeremi\Ingresso\Presentation\Admin\SettingsPage;
use Yeremi\Ingresso\Presentation\Blocks\BlocksRegistration;
use Yeremi\Ingresso\Presentation\Blocks\BlockTemplates;
use Yeremi\Ingresso\Presentation\Frontend\ScriptsRegistration;
use Yeremi\Ingresso\Presentation\Frontend\StylesRegistration;

if (!defined('ABSPATH')) {
    exit;
}

function getPluginDirPath(): string
{
    return plugin_dir_path(__FILE__);
}

function getPluginDirUrl(): string
{
    return plugin_dir_url(__FILE__);
}

function getPluginVersion(): string
{
    $pluginData = get_file_data(
        __FILE__,
        ['Version' => 'Version'],
        'plugin'
    );

    return $pluginData['Version'] ?? '0.1.0';
}

/**
 * Hooked to `plugins_loaded`. Takes no parameters: `do_action()` passes `''` to a
 * callback when the action itself has no arguments.
 */
function init(): void
{
    boot(__DIR__ . '/vendor/autoload.php', [ContainerManager::class, \DI\ContainerBuilder::class]);
}

/**
 * Boots the plugin. A failure here must never take the site down: it is logged and
 * shown to administrators. Whatever was registered before the failure stays registered
 * for this request (e.g. the settings page, or some of the filters).
 *
 * @param string $autoloadFile The plugin's own Composer autoloader.
 * @param list<string> $probeClasses A plugin class and a dependency; when both already autoload
 *                                   (the plugin was installed with the site's Composer, without
 *                                   its own vendor/), the missing autoloader is fine.
 */
function boot(string $autoloadFile, array $probeClasses): void
{
    load_plugin_textdomain('wp-ingresso', false, dirname(plugin_basename(__FILE__)) . '/languages');

    try {
        if (is_readable($autoloadFile)) {
            // Inside the try: a broken vendor/ (partial deploy) throws while autoloading.
            /** @psalm-suppress UnresolvableInclude The path is a parameter so tests can point it elsewhere. */
            include_once $autoloadFile;
        } elseif (array_filter($probeClasses, static fn (string $class): bool => !class_exists($class)) !== []) {
            reportBootFailure(static fn (): string => __(
                'Its dependencies are missing. Run "composer install" in the plugin folder or reinstall the plugin.',
                'wp-ingresso'
            ));
            return;
        }

        /**
         * Defining the environment type
         */
        ContainerManager::setEnvironment(wp_get_environment_type());

        /**
         * Init application
         */
        $container = ContainerManager::getInstance();
        /**
         * Backend
         */
        $container->get(SettingsPage::class);

        /**
         * WordPress Hooks
         */
        $container->get(EventsHookHandler::class);
        $container->get(SessionsHookHandler::class);
        $container->get(TheatersHookHandler::class);
        $container->get(PassportPromotionHookHandler::class);
        $container->get(TemplatesHookHandler::class);
        /**
         * Frontend Assets
         */
        $container->get(StylesRegistration::class);
        $container->get(ScriptsRegistration::class);
        $container->get(BlocksRegistration::class);
        $container->get(BlockTemplates::class);
        /**
         * Frontend Controllers
         */
        $container->get(EventPageController::class);
        $container->get(EventsPageController::class);
    } catch (Throwable $error) {
        logBootFailure($error);
        reportBootFailure(static fn (): string => sprintf(
            /* translators: %s: PHP class of the error, e.g. "TypeError". */
            __('An error occurred (%s). The details are in the PHP error log, written at most once an hour.', 'wp-ingresso'),
            $error::class
        ));
    }
}

/**
 * Logs the error and every previous one (PHP-DI wraps the real cause), once per hour
 * for the same failure and PHP SAPI, so a broken boot doesn't write to the log on every request.
 */
function logBootFailure(Throwable $error): void
{
    $lines = [];
    // Messages can hold changing values (timestamps, ids), so the throttle keys on where it failed.
    $where = [PHP_SAPI];
    for ($current = $error; $current instanceof Throwable; $current = $current->getPrevious()) {
        $lines[] = sprintf(
            '%s: %s in %s:%d',
            $current::class,
            (string) preg_replace('/\s+/', ' ', $current->getMessage()),
            $current->getFile(),
            $current->getLine()
        );
        $where[] = sprintf('%s@%s:%d', $current::class, $current->getFile(), $current->getLine());
    }

    $message = '[wp-ingresso] Boot failed: ' . implode(' | caused by ', $lines);
    // Per PHP SAPI: WP-CLI and cron may log elsewhere than the web server.
    $throttleKey = 'wp_ingresso_boot_failure_' . md5(implode('|', $where));
    if (get_transient($throttleKey) !== false) {
        return;
    }

    set_transient($throttleKey, 1, 3600);
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    error_log($message);
}

/**
 * Shows a boot failure to users who can deactivate the plugin, in the site and network admin.
 * The reason is translated when the notice renders, after the textdomain is loaded.
 *
 * @param callable(): string $reason
 */
function reportBootFailure(callable $reason): void
{
    $render = static function () use ($reason): void {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
            esc_html__('WP Ingresso could not start.', 'wp-ingresso'),
            esc_html($reason())
        );
    };

    add_action('admin_notices', $render);
    add_action('network_admin_notices', $render);
}

function registerHooks(): void
{
    add_action('plugins_loaded', __NAMESPACE__ . '\init', 11);
    // Activation needs no hook: the rules are checked and flushed on init (see RewriteRulesLifecycle).
    register_deactivation_hook(__FILE__, [RewriteRulesLifecycle::class, 'deactivate']);
}

// Required directly: Composer's autoloader is only registered in init(), on plugins_loaded.
require_once __DIR__ . '/src/Infrastructure/WordPress/Routing/RewriteRulesLifecycle.php';
registerHooks();
