<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Frontend;

use function Yeremi\Ingresso\getPluginDirUrl;
use function Yeremi\Ingresso\getPluginVersion;

class StylesRegistration
{
    public const FILTER_ENQUEUE = 'ingresso_enqueue_styles';
    public const HANDLE = 'wp-ingresso-styles';

    public function __construct()
    {
        // Registered on init: the blocks enqueue it when they render, and their block.json
        // "editorStyle" loads it in the editor.
        add_action('init', $this->registerStyles(...));
        add_action('wp_enqueue_scripts', $this->loadWPIngressoStyles(...));
    }

    public function registerStyles(): void
    {
        $suffix = wp_get_environment_type() === 'production' ? '.min' : '';
        wp_register_style(
            self::HANDLE,
            getPluginDirUrl() . 'assets/css/wp-ingresso-styles' . $suffix . '.css',
            [],
            getPluginVersion()
        );
    }

    /**
     * Enqueues the registered stylesheet on the pages that ask for it. Blocks enqueue it
     * themselves when they render.
     */
    public function loadWPIngressoStyles(): void
    {
        /**
         * Whether this page needs the plugin's styles. The plugin's pages turn it on at
         * priority 10 (`__return_true`); a theme that renders plugin markup elsewhere can
         * turn it on, and one that wants it off on the plugin's pages needs a later priority.
         *
         * @param bool $enqueue
         */
        if ((bool) apply_filters(self::FILTER_ENQUEUE, false)) {
            wp_enqueue_style(self::HANDLE);
        }
    }
}
