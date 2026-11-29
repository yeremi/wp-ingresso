<?php

/**
 * Plugin Name: Ingresso API fixtures (wp-env only)
 * Description: Answers Ingresso API requests with the plugin's recorded responses
 * (tests/Fixtures/IngressoApi), so it works locally without a Brazilian connection.
 * Mapped by .wp-env.json; never shipped; only active when WP_ENVIRONMENT_TYPE is "local".
 */

declare(strict_types=1);

use Yeremi\Ingresso\Tests\WpEnv\IngressoApiFixtures;

// The development environment only (local); wp-env's tests environment runs as "production".
if (wp_get_environment_type() !== 'local') {
    return;
}

// The plugin's folder, whatever the checkout is called (wp-env mounts "." under its own name).
$wpIngressoFixtureIndex = glob(WP_PLUGIN_DIR . '/*/tests/Fixtures/IngressoApi/index.json')[0] ?? null;
if ($wpIngressoFixtureIndex === null) {
    error_log('[wp-ingresso] Ingresso API fixtures not found under ' . WP_PLUGIN_DIR . ': the real API is used.');
    return;
}

$wpIngressoFixturesDir = dirname($wpIngressoFixtureIndex);
require_once dirname($wpIngressoFixturesDir, 3) . '/tests/WpEnv/IngressoApiFixtures.php';

try {
    $wpIngressoFixtures = new IngressoApiFixtures($wpIngressoFixturesDir);
} catch (JsonException $error) {
    error_log('[wp-ingresso] Ingresso API fixtures: broken index.json (' . $error->getMessage() . '): the real API is used.');
    return;
}

// The settings of the capture, unless settings are saved. The explicit default bypasses the one
// register_setting() may declare; nothing runs while WordPress installs.
add_action('init', static function () use ($wpIngressoFixtures): void {
    $option = 'wp_ingresso_settings';
    if (wp_installing() || get_option($option, false) !== false) {
        return;
    }

    add_option($option, $wpIngressoFixtures->settings());
});

add_filter(
    'pre_http_request',
    static function (mixed $preempt, array $args, string $url) use ($wpIngressoFixtures): mixed {
        $answer = $wpIngressoFixtures->respond($url);
        if ($answer === null) {
            return $preempt;
        }

        return [
            'headers' => ['content-type' => 'application/json', 'x-ingresso-fixture' => $answer['fixture']],
            'body' => $answer['body'],
            'response' => ['code' => $answer['status'], 'message' => get_status_header_desc($answer['status'])],
            'cookies' => [],
            'filename' => null,
        ];
    },
    10,
    3
);
