<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Admin;

use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Exception\InvalidArgumentException;

use function Yeremi\Ingresso\getPluginDirPath;

class SettingsPage
{
    public function __construct(
        private readonly TemplateRendererFactory $templateRendererFactory,
        private readonly SettingsManagerInterface $settingsManager,
        private readonly SettingsEntity $settingsEntity
    ) {
    }

    public function init(): void
    {
        add_action('admin_menu', $this->addAdminMenu(...));
        add_action('admin_notices', $this->renderInvalidSettingsNotice(...));
    }

    /**
     * Tells administrators which stored settings were ignored.
     *
     * @see SettingsEntity::loadFromOptions()
     */
    public function renderInvalidSettingsNotice(): void
    {
        if (!current_user_can('manage_options') || $this->isSavingSettings()) {
            return;
        }

        $invalidOptions = $this->settingsManager->getAll()->getInvalidOptions();
        if ($invalidOptions === []) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html(sprintf(
                /* translators: %s: comma-separated setting names, e.g. "cityId, partnership". */
                __('WP Ingresso ignored invalid saved settings: %s.', 'wp-ingresso'),
                implode(', ', $invalidOptions)
            )),
            esc_url(admin_url('options-general.php?page=wp_ingresso_settings')),
            esc_html__('Review and save the settings again.', 'wp-ingresso')
        );
    }

    /**
     * `admin_notices` runs before the page callback saves, so the notice would still
     * describe the settings that this request is replacing.
     */
    private function isSavingSettings(): bool
    {
        return $this->requestString(INPUT_SERVER, 'REQUEST_METHOD') === 'POST'
            && $this->requestString(INPUT_GET, 'page') === 'wp_ingresso_settings';
    }

    /**
     * A request value as a sanitized string. A seam for tests, like {@see self::requestArray()}:
     * filter_input() ignores changes to the superglobals.
     *
     * @param 0|1|5 $type INPUT_POST, INPUT_GET or INPUT_SERVER.
     */
    protected function requestString(int $type, string $name): ?string
    {
        /** @var string|false|null $value What filter_input() returns for this filter. */
        $value = filter_input($type, $name, FILTER_SANITIZE_SPECIAL_CHARS);

        return is_string($value) ? $value : null;
    }

    /**
     * A request value that must be an array, unfiltered.
     *
     * @param 0|1 $type INPUT_POST or INPUT_GET.
     */
    protected function requestArray(int $type, string $name): ?array
    {
        /** @var array|false|null $value What filter_input() returns with FILTER_REQUIRE_ARRAY. */
        $value = filter_input($type, $name, FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);

        return is_array($value) ? $value : null;
    }

    /**
     * The posted settings fields, or null when the form data is malformed (e.g. a field
     * posted as an array, `wp-ingresso[cityId][]=1`), so nothing is saved.
     *
     * @return array{cityId: string, theaterId: string, partnership: string}|null
     */
    private function postedSettings(): ?array
    {
        $data = $this->requestArray(INPUT_POST, 'wp-ingresso');
        if ($data === null) {
            return null;
        }

        $fields = [];
        foreach (['cityId', 'theaterId', 'partnership'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key])) {
                return null;
            }

            $fields[$key] = filter_var($data[$key], FILTER_SANITIZE_SPECIAL_CHARS);
        }

        return $fields;
    }

    public function addAdminMenu(): void
    {
        add_options_page(
            _x('Ingresso Settings', 'Settings page title', 'wp-ingresso'),
            _x('Ingresso', 'Menu title', 'wp-ingresso'),
            'manage_options',
            'wp_ingresso_settings',
            $this->renderSettingsPage(...)
        );
    }

    public function renderSettingsPage(): void
    {
        $requestMethod = $this->requestString(INPUT_SERVER, 'REQUEST_METHOD');

        $nonce = $this->requestString(INPUT_POST, '_wpnonce');

        $errors = [];
        $success = false;

        if ($requestMethod === 'POST') {
            if (!is_string($nonce) || empty($nonce) || !wp_verify_nonce($nonce, 'wp_ingresso_nonce')) {
                wp_die('Security failure. Invalid nonce.');
            }

            $fields = $this->postedSettings();
            if ($fields === null) {
                $errors[] = __('The form data was invalid. Nothing was saved.', 'wp-ingresso');
            }

            if ($fields !== null) {
                try {
                    $this->settingsEntity->setCityId($fields['cityId']);
                    $this->settingsEntity->setTheaterId($fields['theaterId']);
                    $this->settingsEntity->setPartnership($fields['partnership']);

                    $this->settingsManager->save($this->settingsEntity);
                    $success = true;
                } catch (InvalidArgumentException $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
        }

        $this->templateRendererFactory->getAdminRenderer()->render(
            getPluginDirPath() . 'src/Presentation/Admin/Templates/admin-settings-template.php',
            [
                'onErrors' => $errors,
                'onSuccess' => $success,
                'settings' => $this->settingsManager->getAll(),
            ]
        );
    }
}
