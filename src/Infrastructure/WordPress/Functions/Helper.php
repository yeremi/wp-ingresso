<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Functions;

use DateTimeImmutable;
use Exception;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\GenericSession;
use Yeremi\Ingresso\Domain\ValueObject\GenericSessionSessionType;
use Yeremi\Ingresso\Domain\ValueObject\ImageType;
use Yeremi\Ingresso\Presentation\Frontend\PosterTypeHelper;

use function Yeremi\Ingresso\getPluginDirUrl;

final class Helper
{
    /**
     * Runtime assets the templates use, relative to the plugin folder. They must live in a
     * folder the package ships (package.json "files"); PackagedAssetsTest checks it.
     *
     * @var array<string, non-empty-string>
     */
    public const ASSETS = [
        'play-icon' => 'assets/img/play-icon.svg',
    ];

    public static function getPosterPortrait(): ImageType
    {
        return PosterTypeHelper::portrait();
    }

    public static function getPosterLandscape(): ImageType
    {
        return PosterTypeHelper::horizontal();
    }

    public static function ratingColor(float $rating): string
    {
        $className = 'transparent';
        $className = match (true) {
            $rating >= 0 && $rating < 10 => 'green',
            $rating >= 10 && $rating < 12 => 'blue',
            $rating >= 12 && $rating < 14 => 'yellow',
            $rating >= 14 && $rating < 16 => 'orange',
            $rating >= 16 && $rating < 18 => 'red',
            $rating >= 18 => 'black',
            default => $className,
        };

        return $className;
    }

    /**
     * A `background-image` declaration for a style attribute, or '' when `esc_url_raw()` rejects
     * the URL (e.g. `javascript:`). The URL is quoted: `esc_url_raw()` removes `"`, `\`, whitespace
     * and control characters, the only characters that can end a quoted CSS string, so a URL with
     * `)` or `;` can't add declarations. Relative and protocol-relative URLs pass, as in `esc_url()`.
     * The result still needs `esc_attr()` in the template.
     */
    public static function backgroundImageStyle(string $url): string
    {
        $url = esc_url_raw($url, ['http', 'https']);
        if ($url === '') {
            return '';
        }

        return sprintf('background-image: url("%s")', $url);
    }

    /**
     * The URL of a runtime asset by name, or '' for an unknown name.
     */
    public static function getAsset(string $assetName): string
    {
        $path = self::ASSETS[$assetName] ?? null;
        // plugin_dir_url() already ends with a slash.
        return $path === null ? '' : getPluginDirUrl() . $path;
    }

    /**
     * The API's age rating as a number: 0 for "L"/"Livre" (all ages), the minimum age for "14",
     * "14 anos" or "A12" (self-rated), null for anything else (missing, "Verifique a Classificação"),
     * so no badge is shown for it.
     */
    public static function rating(string $contentRating): ?int
    {
        $value = trim($contentRating);
        if (preg_match('/\A(?:L|Livre)\z/i', $value) === 1) {
            return 0;
        }

        return preg_match('/\AA?(\d{1,2})(?:\s*anos)?\z/i', $value, $match) === 1 ? (int) $match[1] : null;
    }

    /**
     * What the badge shows: "L" or the minimum age.
     */
    public static function ratingText(int $rating): string
    {
        return $rating === 0 ? 'L' : (string) $rating;
    }

    /**
     * What the age-rating badge means, for screen readers: the badge itself only shows "L" or a
     * number, and its colour.
     */
    public static function ratingLabel(int $rating): string
    {
        return $rating === 0
            ? __('Age rating: suitable for all ages', 'wp-ingresso')
            /* translators: %d: minimum age, e.g. 14. */
            : sprintf(__('Age rating: not recommended for viewers under %d', 'wp-ingresso'), $rating);
    }

    /**
     * Visually hidden text for links that open a new tab.
     */
    public static function newTabNotice(): string
    {
        return __('(opens in a new tab)', 'wp-ingresso');
    }

    /**
     * An API date in the site's date format, or '' when it can't be read. The calendar date is
     * the one written in the value: `2026-11-29T22:00:00-03:00` stays 29 November whatever the
     * site's timezone, and a value without an offset is read in the site's timezone.
     */
    public static function getReadableDate(string $dateString = ''): string
    {
        $date = self::parseApiDate($dateString);
        if ($date === null) {
            return '';
        }

        $formatted = wp_date((string) get_option('date_format'), $date->getTimestamp(), $date->getTimezone());
        return is_string($formatted) ? $formatted : '';
    }

    /**
     * Only ISO 8601 dates (RFC 3339 allows a lowercase t/z), with an optional time and offset; no
     * trailing newline (`\z`, not `$`). DateTimeImmutable also accepts
     * "now" or "+1 week", and rolls invalid dates such as 2026-02-30 over to March, so warnings
     * reject the value too.
     */
    private static function parseApiDate(string $value): ?DateTimeImmutable
    {
        $iso = '/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?\z/i';
        if (preg_match($iso, $value) !== 1) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($value, wp_timezone());
        } catch (Exception) {
            return null;
        }

        $errors = DateTimeImmutable::getLastErrors();
        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return null;
        }

        return $date;
    }

    public static function getTypesLabels(GenericSession $session): array
    {
        return array_filter($session->getTypes(), static fn (GenericSessionSessionType $type): bool => $type->getAlias() !== '2D');
    }

    public static function getYouTubeThumbnailUrl(string $url): string
    {
        $defaultThumbnail = "https://i.ytimg.com/vi/default/hqdefault.jpg";

        if (empty($url)) {
            return $defaultThumbnail;
        }

        $decodedUrl = urldecode(rawurldecode($url));
        $videoId = '';

        $pattern = "/^(?:https?:)?\/\/(?:www\.)?youtube\.com\/embed\/([^\?&\"'>]+)/";

        if (preg_match($pattern, $decodedUrl, $matches)) {
            $videoId = $matches[1] ?? '';
        }

        if (empty($videoId)) {
            return $defaultThumbnail;
        }

        return "https://i.ytimg.com/vi/{$videoId}/mqdefault.jpg";
    }

    public static function getGenres(Event $event): string
    {
        /** @var string[] $genres */
        $genres = $event->getGenres();
        return implode(', ', $genres);
    }

    public static function getRatingDescriptors(Event $event): string
    {
        /** @var string[] $descriptors */
        $descriptors = $event->getRatingDescriptors();
        return implode(', ', $descriptors);
    }
}
