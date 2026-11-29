<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Presentation\Frontend;

use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplateLocator;
use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplatePathResolver;

/**
 * Renders a section of the plugin's markup (`templates/parts/<name>.php`), shared by the page
 * templates and the blocks. A theme can override a part in `wp-ingresso/parts/<name>.php`.
 */
final class TemplateParts
{
    public const NAMES = [
        'highlights',
        'now-playing',
        'coming-soon',
        'empty',
        'film-details',
        'showtimes',
        'film-unavailable',
    ];

    /**
     * Prints a part; it escapes its own output.
     *
     * @param array<string, mixed> $variables Available to the part as variables, e.g. `$items`.
     */
    public static function display(string $name, array $variables = []): void
    {
        $path = self::locate($name);
        if ($path !== null) {
            self::includePart($path, $variables);
        }
    }

    /**
     * A part's markup, e.g. for a block's render callback.
     *
     * @param array<string, mixed> $variables
     */
    public static function render(string $name, array $variables = []): string
    {
        ob_start();
        self::display($name, $variables);
        return (string) ob_get_clean();
    }

    private static function locate(string $name): ?string
    {
        if (!in_array($name, self::NAMES, true)) {
            return null;
        }

        return (new TemplateLocator(new TemplatePathResolver()))->locate('parts/' . $name . '.php');
    }

    /**
     * Includes the part in its own scope.
     *
     * @param array<string, mixed> $variables
     * @psalm-suppress UnresolvableInclude
     */
    private static function includePart(string $path, array $variables): void
    {
        // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- the part's documented variables.
        extract($variables, EXTR_SKIP);
        include $path;
    }
}
