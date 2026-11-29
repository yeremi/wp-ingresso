<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Blocks;

use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\SessionFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\PluginUrls;
use Yeremi\Ingresso\Presentation\Frontend\Sections;
use Yeremi\Ingresso\Presentation\Frontend\StylesRegistration;
use Yeremi\Ingresso\Presentation\Frontend\TemplateParts;

use function Yeremi\Ingresso\getPluginDirPath;

/**
 * The plugin's blocks. Their metadata and editor script are built from `resources/blocks` into
 * `assets/blocks` (`npm run build:blocks`); they render in PHP with the same parts as /cinema.
 */
class BlocksRegistration
{
    /** Block folder => what it renders. */
    public const BLOCKS = [
        'now-playing' => 'now-playing',
        'coming-soon' => 'coming-soon',
        'highlights' => 'highlights',
        'film-details' => 'film-details',
        'showtimes' => 'showtimes',
        'no-movies' => 'no-movies',
    ];

    /** The "count" default of each block, as in its block.json (BlockMetadataTest checks it). */
    public const DEFAULT_COUNTS = [
        'now-playing' => 12,
        'coming-soon' => Sections::COMING_SOON_LIMIT,
        'highlights' => Sections::HIGHLIGHTS_LIMIT,
    ];

    public function register(): void
    {
        add_action('init', $this->registerBlocks(...));
    }

    public function registerBlocks(): void
    {
        foreach (self::BLOCKS as $folder => $part) {
            $metadata = getPluginDirPath() . 'assets/blocks/' . $folder;
            if (!file_exists($metadata . '/block.json')) {
                // Not built: nothing to register rather than a _doing_it_wrong() on every request.
                continue;
            }

            register_block_type($metadata, [
                'render_callback' => fn (array $attributes): string => $this->render($part, $attributes),
            ]);
        }
    }

    /**
     * @param array<array-key, mixed> $attributes The block's attributes (block.json defaults applied).
     */
    public function render(string $part, array $attributes): string
    {
        // Not block.json "style": core would enqueue it on every page, ignoring the
        // ingresso_enqueue_styles filter. Printed in the footer when the head is already out.
        wp_enqueue_style(StylesRegistration::HANDLE);

        $html = match (true) {
            in_array($part, ['film-details', 'showtimes'], true) => $this->renderFilm($part, $attributes),
            $part === 'no-movies' => $this->renderNoMovies(),
            default => $this->renderListing($part, $attributes),
        };
        if ($html === '') {
            // The "no movies" notice while there are movies.
            return '';
        }

        if ($html === null) {
            // Nothing to show. "hideWhenEmpty" (e.g. in the block templates) keeps one notice
            // for the page instead of one per block.
            if (($attributes['hideWhenEmpty'] ?? false) === true) {
                return '';
            }

            $html = in_array($part, ['film-details', 'showtimes'], true)
                ? TemplateParts::render('film-unavailable', ['headingLevel' => $this->filmHeadingLevel($attributes)])
                : TemplateParts::render('empty');
        }

        return sprintf('<div %s>%s</div>', get_block_wrapper_attributes(['class' => 'wp-ingresso']), $html);
    }

    /**
     * A film's details or showtimes: the film of the "filmId" attribute, or of the current
     * /cinema/{id} page (block templates). The lookup is shared with the controller's 404 check.
     * Null when the film can't be shown.
     *
     * @param array<array-key, mixed> $attributes
     */
    private function renderFilm(string $part, array $attributes): ?string
    {
        $filmId = isset($attributes['filmId']) && is_string($attributes['filmId']) ? trim($attributes['filmId']) : '';
        if ($filmId === '' && !PluginUrls::isFilmRequest()) {
            // `?film_id=` on another page must not pick the film.
            return null;
        }

        $event = EventFunctions::getOne($filmId !== '' ? $filmId : null);
        if ($event->getId() === '') {
            return null;
        }

        if ($part === 'film-details') {
            return TemplateParts::render('film-details', [
                'event' => $event,
                'headingLevel' => $this->filmHeadingLevel($attributes),
            ]);
        }

        $sessions = SessionFunctions::getSessionEventPartnership($event->getId());
        return TemplateParts::render('showtimes', ['sessions' => $sessions]);
    }

    /**
     * The "no movies" notice when all three lists are empty, as /cinema shows it; '' otherwise
     * (render() then prints nothing). It is the notice itself, so "hideWhenEmpty" doesn't hide it.
     */
    private function renderNoMovies(): string
    {
        $hasMovies = Sections::highlights() !== [] || Sections::nowPlaying() !== [] || Sections::comingSoon() !== [];
        return $hasMovies ? '' : TemplateParts::render('empty');
    }

    /**
     * The film title's level: the "headingLevel" attribute (1 to 3), or, when it is 0 (auto, the
     * default), 1 for the film of the current /cinema/{id} page, whose main content the block is
     * (including film templates customized before the attribute existed), and 2 elsewhere.
     *
     * @param array<array-key, mixed> $attributes
     */
    private function filmHeadingLevel(array $attributes): int
    {
        $level = isset($attributes['headingLevel']) && rest_is_integer($attributes['headingLevel'])
            ? (int) $attributes['headingLevel']
            : 0;
        if ($level >= 1) {
            return min(3, $level);
        }

        $filmId = isset($attributes['filmId']) && is_string($attributes['filmId']) ? trim($attributes['filmId']) : '';
        return $filmId === '' && PluginUrls::isFilmRequest() ? 1 : 2;
    }

    /**
     * The listing, or null without movies.
     *
     * @param array<array-key, mixed> $attributes
     */
    private function renderListing(string $part, array $attributes): ?string
    {
        // Attributes are only validated on render: "12" (code editor, import) passes as a string.
        // 0 means all (the block templates; the editor's minimum is 1).
        $count = isset($attributes['count']) && rest_is_integer($attributes['count'])
            ? max(0, (int) $attributes['count'])
            : (self::DEFAULT_COUNTS[$part] ?? 0);
        $items = match ($part) {
            'highlights' => Sections::highlights($count),
            'coming-soon' => Sections::comingSoon($count),
            default => Sections::nowPlaying($count),
        };

        return $items === [] ? null : TemplateParts::render($part, ['items' => $items]);
    }
}
