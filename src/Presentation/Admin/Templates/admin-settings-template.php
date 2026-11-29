<?php

declare(strict_types=1);

use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Presentation\Admin\SettingsPage;

/**
 * phpcs:disable VariableAnalysis.CodeAnalysis.VariableAnalysis.UndefinedVariable
 *
 * Save errors and "Settings saved." are printed by WordPress above the page (options-head.php).
 *
 * @var SettingsEntity $settings
 * @var string $optionName
 */

?>
<div class="wrap">
    <h1><?php echo esc_html(_x('Ingresso Settings', 'Page title', 'wp-ingresso')); ?></h1>

    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields(SettingsPage::GROUP); ?>
        <table class="form-table" role="presentation">
            <tbody>
            <tr>
                <th scope="row">
                    <label for="cityId">
                        <?php echo esc_html(__('City ID', 'wp-ingresso')); ?>
                    </label>
                </th>
                <td>
                    <input name="<?php echo esc_attr($optionName); ?>[cityId]" type="text" id="cityId"
                            value="<?php echo esc_attr($settings->getCityId()); ?>"
                            class="regular-text code"/>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="theaterId">
                        <?php echo esc_html(__('Theater Code', 'wp-ingresso')); ?>
                    </label>
                </th>
                <td>
                    <input name="<?php echo esc_attr($optionName); ?>[theaterId]" type="text" id="theaterId"
                            value="<?php echo esc_attr($settings->getTheaterId()); ?>"
                            class="regular-text code"/>
                    <p class="description">
                        <?php echo esc_html__('Optional. Used for the highlights on /cinema; several codes can be separated by commas.', 'wp-ingresso'); ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="partnership">
                        <?php echo esc_html(__('Partnership Code', 'wp-ingresso')); ?>
                    </label>
                </th>
                <td>
                    <input name="<?php echo esc_attr($optionName); ?>[partnership]" type="text" id="partnership"
                            value="<?php echo esc_attr($settings->getPartnership()); ?>"
                            class="regular-text code"/>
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
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(SettingsPage::CLEAR_CACHE_ACTION); ?>"/>
        <?php wp_nonce_field(SettingsPage::CLEAR_CACHE_ACTION, SettingsPage::CLEAR_CACHE_NONCE); ?>
        <?php submit_button(__('Clear cache', 'wp-ingresso'), 'secondary', 'wp-ingresso-clear-cache'); ?>
    </form>
</div>
