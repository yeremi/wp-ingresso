<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\Entity\SettingsEntity;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * @var SettingsEntity $settings
 * @var string[] $onErrors
 * @var bool $onSuccess
 * @var bool $onCacheCleared
 */

if ($onErrors) {
    foreach ($onErrors as $onError) {
        $errorMessage = $onError ?: '';
        echo wp_kses_post('<div class="error"><p>' . esc_html($errorMessage) . '</p></div>');
    }
}

if ($onSuccess) { ?>
    <div class="updated">
        <p>
            <?php echo esc_html_x(
                'Settings saved successfully!',
                'Success message',
                'wp-ingresso'
            ); ?>
        </p>
    </div>
<?php } ?>

<?php if ($onCacheCleared) { ?>
    <div class="updated">
        <p><?php echo esc_html__('The cache was cleared.', 'wp-ingresso'); ?></p>
    </div>
<?php } ?>

<div class="wrap">
    <h1><?php echo esc_html(_x('Ingresso Settings', 'Page title', 'wp-ingresso')); ?></h1>

    <form method="post"
            action="<?php echo esc_url(admin_url('options-general.php?page=wp_ingresso_settings')); ?>">
        <?php settings_fields('wp_ingresso_settings_group'); ?>
        <?php wp_nonce_field('wp_ingresso_nonce'); ?>
        <table class="form-table" role="presentation">
            <tbody>
            <tr>
                <th scope="row">
                    <label for="cityId">
                        <?php echo esc_html(__('City ID', 'wp-ingresso')); ?>
                    </label>
                </th>
                <td>
                    <input name="wp-ingresso[cityId]" type="text" id="cityId"
                            value="<?php echo esc_attr($settings->getCityId()); ?>"
                            class="regular-text code" required/>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="theaterId">
                        <?php echo esc_html(__('Theater Code', 'wp-ingresso')); ?>
                    </label>
                </th>
                <td><input name="wp-ingresso[theaterId]" type="text" id="theaterId"
                            value="<?php echo esc_attr($settings->getTheaterId()); ?>"
                            class="regular-text code" required/>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="partnership">
                        <?php echo esc_html(__('Partnership Code', 'wp-ingresso')); ?>
                    </label>
                </th>
                <td>
                    <input name="wp-ingresso[partnership]" type="text" id="partnership"
                            value="<?php echo esc_attr($settings->getPartnership()); ?>"
                            class="regular-text code" required/>
                </td>
            </tr>
            </tbody>
        </table>
        <?php submit_button(); ?>
    </form>

    <h2><?php echo esc_html__('Cache', 'wp-ingresso'); ?></h2>
    <p>
        <?php echo esc_html__(
            'The movie lists from the Ingresso API are cached for a few minutes, and a cached copy is shown while the API is unavailable. Clear the cache to fetch fresh data now; the previous copy is still used if the API is down.',
            'wp-ingresso'
        ); ?>
    </p>
    <form method="post"
            action="<?php echo esc_url(admin_url('options-general.php?page=wp_ingresso_settings')); ?>">
        <?php wp_nonce_field('wp_ingresso_clear_cache', \Yeremi\Ingresso\Presentation\Admin\SettingsPage::CLEAR_CACHE_NONCE); ?>
        <input type="hidden" name="wp-ingresso-action" value="clear-cache"/>
        <?php submit_button(__('Clear cache', 'wp-ingresso'), 'secondary', 'wp-ingresso-clear-cache'); ?>
    </form>
</div>
