<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Blocks;

/**
 * The block templates of /cinema and /cinema/{id} for block themes: the theme's header and
 * footer around the plugin's blocks. Site owners can edit them in the Site Editor (Templates).
 * The controllers put them first in the template hierarchy on their routes.
 */
class BlockTemplates
{
    public const PLUGIN = 'wp-ingresso';

    public const CINEMA = 'wp-ingresso-cinema';

    public const FILM = 'wp-ingresso-film';

    public function register(): void
    {
        add_action('init', $this->registerTemplates(...));
    }

    public function registerTemplates(): void
    {
        // WordPress 6.7 (the plugin's minimum); a copy deployed on an older site must not fatal on init.
        if (!function_exists('register_block_template')) {
            return;
        }

        register_block_template(self::PLUGIN . '//' . self::CINEMA, [
            'title' => __('Cinema', 'wp-ingresso'),
            'description' => __('The movie listing at /cinema: highlights, now playing and coming soon.', 'wp-ingresso'),
            'content' => $this->page(
                // The page's h1, for screen readers.
                '<!-- wp:heading {"level":1,"className":"screen-reader-text"} -->'
                . '<h1 class="wp-block-heading screen-reader-text">' . esc_html__('Movies', 'wp-ingresso') . '</h1>'
                . '<!-- /wp:heading -->'
                // One notice, only when all three lists are empty (as on classic themes); count 0 is all.
                . '<!-- wp:ingresso/highlights {"hideWhenEmpty":true,"align":"full"} /-->'
                . '<!-- wp:ingresso/now-playing {"count":0,"hideWhenEmpty":true,"align":"full"} /-->'
                . '<!-- wp:ingresso/coming-soon {"hideWhenEmpty":true,"align":"full"} /-->'
                . '<!-- wp:ingresso/no-movies {"align":"full"} /-->'
            ),
        ]);

        register_block_template(self::PLUGIN . '//' . self::FILM, [
            'title' => __('Cinema: film', 'wp-ingresso'),
            'description' => __('A film page at /cinema/{id}: details, trailers and showtimes.', 'wp-ingresso'),
            'content' => $this->page(
                // The film title is the page's h1.
                '<!-- wp:ingresso/film-details {"headingLevel":1,"align":"full"} /-->'
                . '<!-- wp:ingresso/showtimes {"hideWhenEmpty":true,"align":"full"} /-->'
            ),
        ]);
    }

    /**
     * The theme's "header" and "footer" template parts, which the default themes and most block
     * themes have; a theme with other slugs chooses its parts when editing the template.
     */
    private function page(string $blocks): string
    {
        return '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->'
            . '<!-- wp:group {"tagName":"main","layout":{"type":"default"}} -->'
            . '<main class="wp-block-group">' . $blocks . '</main>'
            . '<!-- /wp:group -->'
            . '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->';
    }
}
