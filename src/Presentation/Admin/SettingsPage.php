<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Admin;

use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Infrastructure\API\ApiCache;

use function Yeremi\Ingresso\getPluginDirPath;

/**
 * Settings → Ingresso. The settings are saved by WordPress's Settings API (`options.php`)
 * through {@see self::sanitize()}; the "Clear cache" button posts to `admin-post.php`.
 */
class SettingsPage
{
    public const SLUG = 'wp_ingresso_settings';

    public const GROUP = 'wp_ingresso_settings_group';

    public const CLEAR_CACHE_ACTION = 'wp_ingresso_clear_cache';

    /** Its own field name, so the page doesn't have two elements with id="_wpnonce". */
    public const CLEAR_CACHE_NONCE = 'wp-ingresso-cache-nonce';

    /**
     * IDs and codes go into API route segments: letters, digits, hyphens and underscores.
     */
    private const VALUE_PATTERN = '/\A[A-Za-z0-9_-]+\z/';

    /** The theaters go to the `theatersIds` query parameter, which may take a comma list. */
    private const THEATERS_PATTERN = '/\A[A-Za-z0-9_-]+(?:,[A-Za-z0-9_-]+)*\z/';

    /** Field => whether it is required. Only the highlights use the theater. */
    private const FIELDS = ['cityId' => true, 'theaterId' => false, 'partnership' => true];

    public function __construct(
        private readonly TemplateRendererFactory $templateRendererFactory,
        private readonly SettingsManagerInterface $settingsManager,
        private readonly ApiCache $apiCache,
    ) {
    }

    public function init(): void
    {
        add_action('admin_init', $this->registerSetting(...));
        add_action('admin_menu', $this->addAdminMenu(...));
        add_action('admin_notices', $this->renderInvalidSettingsNotice(...));
        add_action('admin_post_' . self::CLEAR_CACHE_ACTION, $this->clearCache(...));
    }

    public function registerSetting(): void
    {
        register_setting(self::GROUP, SettingsManagerManager::OPTION, [
            'type' => 'array',
            'default' => [],
            'sanitize_callback' => $this->sanitize(...),
            'show_in_rest' => false,
        ]);
    }

    /**
     * Validates the submitted settings. A missing or invalid field gets a field error and
     * keeps its stored value, so a mistake never blanks a working setting. Values are stored
     * as typed (trimmed), never HTML-encoded.
     *
     * WordPress can call this twice for one save (when the option doesn't exist yet,
     * add_option() sanitizes the first result again), so errors are added once.
     *
     * @return array{cityId: string, theaterId: string, partnership: string}
     */
    public function sanitize(mixed $input): array
    {
        /** @var array{cityId: string, theaterId: string, partnership: string} $settings */
        $settings = $this->settingsManager->getAll()->toArray();
        if (!is_array($input)) {
            $this->addError('form', __('The form data was invalid. Nothing was saved.', 'wp-ingresso'));
            return $settings;
        }

        if ($this->hasError('form')) {
            // The second pass over the stored values the first pass kept: nothing more to report.
            return $settings;
        }

        $changed = false;
        $failed = false;
        foreach (self::FIELDS as $field => $required) {
            $value = $this->validField($field, $required, $input[$field] ?? '');
            if ($value === null) {
                $failed = true;
                continue;
            }

            $changed = $changed || $settings[$field] !== $value;
            $settings[$field] = $value;
        }

        if ($failed && $changed) {
            // options.php only says "Settings saved." when there is no error at all.
            $this->addError('saved', __('The other settings were saved.', 'wp-ingresso'), 'success');
        }

        return $settings;
    }

    /**
     * The trimmed value to store, or null (with a field error) when it must not be stored.
     */
    private function validField(string $field, bool $required, mixed $value): ?string
    {
        if (!is_string($value)) {
            /* translators: %s: field label, e.g. "City ID". */
            return $this->fieldError($field, __('%s is invalid. It was not changed.', 'wp-ingresso'));
        }

        $value = trim($value);
        if ($value === '') {
            return $required
                /* translators: %s: field label, e.g. "City ID". */
                ? $this->fieldError($field, __('%s is required. It was not changed.', 'wp-ingresso'))
                : '';
        }

        $pattern = $field === 'theaterId' ? self::THEATERS_PATTERN : self::VALUE_PATTERN;
        if (preg_match($pattern, $value) !== 1) {
            return $this->fieldError(
                $field,
                /* translators: %s: field label, e.g. "City ID". */
                __('%s may only contain letters, digits, hyphens and underscores. It was not changed.', 'wp-ingresso')
            );
        }

        return $value;
    }

    /**
     * @return null So callers can `return $this->fieldError(…)`.
     */
    private function fieldError(string $field, string $format): ?string
    {
        $this->addError($field, sprintf($format, $this->label($field)));
        return null;
    }

    /**
     * Tells administrators which stored settings were ignored.
     *
     * @see SettingsEntity::loadFromOptions()
     */
    public function renderInvalidSettingsNotice(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $invalidOptions = $this->settingsManager->getAll()->getInvalidOptions();
        if ($invalidOptions === []) {
            return;
        }

        $message = in_array(SettingsEntity::WHOLE_OPTION, $invalidOptions, true)
            ? __('The saved WP Ingresso settings are corrupted.', 'wp-ingresso')
            : sprintf(
                /* translators: %s: comma-separated setting names, e.g. "cityId, partnership". */
                __('WP Ingresso ignored invalid saved settings: %s.', 'wp-ingresso'),
                implode(', ', $invalidOptions)
            );

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html($message),
            esc_url($this->pageUrl()),
            esc_html__('Review and save the settings again.', 'wp-ingresso')
        );
    }

    /**
     * `admin_post_wp_ingresso_clear_cache`. The previous copies stay readable as a fallback
     * while the API is down (see ApiCache::clear()).
     */
    public function clearCache(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Sorry, you are not allowed to clear the cache.', 'wp-ingresso'), '', ['response' => 403]);
        }

        check_admin_referer(self::CLEAR_CACHE_ACTION, self::CLEAR_CACHE_NONCE);
        $this->apiCache->clear();

        // Shown once by options-head.php, as options.php does for a save: a query arg would
        // come back with the next save (it stays in _wp_http_referer) or on a reload.
        add_settings_error(SettingsManagerManager::OPTION, 'cache-cleared', __('The cache was cleared.', 'wp-ingresso'), 'success');
        set_transient('settings_errors', get_settings_errors(), 30);
        $this->redirect(add_query_arg('settings-updated', 'true', $this->pageUrl()));
    }

    public function addAdminMenu(): void
    {
        add_options_page(
            _x('Ingresso Settings', 'Settings page title', 'wp-ingresso'),
            _x('Ingresso', 'Menu title', 'wp-ingresso'),
            'manage_options',
            self::SLUG,
            $this->renderSettingsPage(...)
        );
    }

    /**
     * Only renders: saving happens in options.php, which redirects back here with the errors
     * WordPress shows above the page (options-head.php).
     */
    public function renderSettingsPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->templateRendererFactory->getAdminRenderer()->render(
            getPluginDirPath() . 'src/Presentation/Admin/Templates/admin-settings-template.php',
            [
                'settings' => $this->settingsManager->getAll(),
                'optionName' => SettingsManagerManager::OPTION,
            ]
        );
    }

    /**
     * Redirects and ends the request. A seam for tests.
     */
    protected function redirect(string $url): void
    {
        wp_safe_redirect($url);
        exit;
    }

    private function pageUrl(): string
    {
        return admin_url('options-general.php?page=' . self::SLUG);
    }

    private function label(string $field): string
    {
        return match ($field) {
            'cityId' => __('City ID', 'wp-ingresso'),
            'theaterId' => __('Theater Code', 'wp-ingresso'),
            default => __('Partnership Code', 'wp-ingresso'),
        };
    }

    private function addError(string $code, string $message, string $type = 'error'): void
    {
        if (!$this->hasError($code)) {
            add_settings_error(SettingsManagerManager::OPTION, $code, $message, $type);
        }
    }

    private function hasError(string $code): bool
    {
        /** @var list<array{code: string}> $errors */
        $errors = get_settings_errors(SettingsManagerManager::OPTION);
        return in_array($code, array_column($errors, 'code'), true);
    }
}
