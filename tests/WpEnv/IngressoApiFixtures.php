<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\WpEnv;

use JsonException;

/**
 * Answers Ingresso API requests with the recorded responses in tests/Fixtures/IngressoApi, as
 * the real API would: same status, same body. Used by the wp-env mu-plugin
 * (tests/WpEnv/mu-plugins/ingresso-api-fixtures.php) so /cinema works locally without a
 * Brazilian connection. Never shipped (tests/ isn't packaged).
 *
 * - A recorded endpoint gets its recorded status and body (the untrimmed raw/ copy if any).
 * - A film that wasn't recorded on its own is looked up in the recorded lists, which hold full
 *   film objects.
 * - Anything else gets what the API answers for something unknown: 404 for a single film or
 *   session, 204 (no content) for a list, including a film's sessions.
 * - With a placeholder URL, every image URL in a body (images[].url, imageFeatured, image of
 *   films, theaters and promotions) points to it instead, with the image type and the film's
 *   title (a theater's or promotion's name): Ingresso's image CDN doesn't answer outside Brazil
 *   either, and a title on each poster keeps the layout readable.
 *
 * @throws JsonException From the constructor when index.json is broken.
 */
final class IngressoApiFixtures
{
    public const BASE = 'https://api-content.ingresso.com/v0';

    /** The query argument a placeholder URL carries the image type in. */
    public const PLACEHOLDER_ARG = 'wp-ingresso-placeholder';

    /** @var array{city: string, theater: string, partnership: string, responses: array<string, array{endpoint: string, status: int}>} */
    private array $index;

    /** @var array<string, string> Bodies read in this request, by fixture name. */
    private array $bodies = [];

    /**
     * @param string|null $placeholderUrl Where placeholder images are served (null keeps the real URLs).
     */
    public function __construct(
        private readonly string $directory,
        private readonly ?string $placeholderUrl = null
    ) {
        /** @var array{city: string, theater: string, partnership: string, responses: array<string, array{endpoint: string, status: int}>} $index */
        $index = json_decode((string) file_get_contents($directory . '/index.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->index = $index;
    }

    /**
     * The settings the responses were recorded with.
     *
     * @return array{cityId: string, theaterId: string, partnership: string}
     */
    public function settings(): array
    {
        return [
            'cityId' => $this->index['city'],
            'theaterId' => $this->index['theater'],
            'partnership' => $this->index['partnership'],
        ];
    }

    /**
     * @return array{status: int, body: string, fixture: string}|null Null for a URL that isn't the API.
     */
    public function respond(string $url): ?array
    {
        if (!str_starts_with($url, self::BASE . '/')) {
            return null;
        }

        $path = substr($url, strlen(self::BASE));
        foreach ($this->index['responses'] as $name => $response) {
            if ($response['endpoint'] === $path) {
                return ['status' => $response['status'], 'body' => $this->body($name), 'fixture' => $name];
            }
        }

        // A film by id or by url key (not /events/coming-soon/… or /events/city/…, which are lists).
        if (preg_match('#\A/events/(?:(\d+)|url-key/([^/]+))/partnership/[^/]+\z#', $path, $match) === 1) {
            $match[1] = $match[1] !== '' ? $match[1] : $match[2];
            $event = $this->findEvent($match[1]);
            return $event === null
                ? ['status' => 404, 'body' => '{"message":"Event not found"}', 'fixture' => 'not recorded']
                : ['status' => 200, 'body' => (string) json_encode($event), 'fixture' => 'film from a list'];
        }

        if (preg_match('#\A/sessions/\d+/partnership/#', $path) === 1) {
            return ['status' => 404, 'body' => '{"message":"Session not found"}', 'fixture' => 'not recorded'];
        }

        // Lists and sessions the API has nothing for: 204 No Content, as for an unknown city or film.
        return ['status' => 204, 'body' => '', 'fixture' => 'not recorded'];
    }

    private function body(string $name): string
    {
        return $this->bodies[$name] ??= $this->read($name);
    }

    private function read(string $name): string
    {
        $raw = $this->directory . '/raw/' . $name . '.json.gz';
        if (is_file($raw)) {
            return $this->withPlaceholders((string) gzdecode((string) file_get_contents($raw)));
        }

        $trimmed = $this->directory . '/' . $name . '.json';
        $body = is_file($trimmed) ? (string) file_get_contents($trimmed) : '';

        return $this->withPlaceholders($body);
    }

    /**
     * The placeholder SVG a request asks for, from its query arguments (`$_GET` as WordPress
     * gets it: mu-plugins run before wp_magic_quotes(), so nothing is slashed yet). Null when
     * the request isn't for a placeholder. Values that aren't strings or valid UTF-8 are
     * ignored; placeholderSvg() escapes the rest.
     *
     * @param array<array-key, mixed> $query
     */
    public static function placeholderResponse(array $query): ?string
    {
        if (!array_key_exists(self::PLACEHOLDER_ARG, $query)) {
            return null;
        }

        $read = (static fn(mixed $value): string => is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr($value, 0, 200) : '');

        return self::placeholderSvg($read($query[self::PLACEHOLDER_ARG]), $read($query['title'] ?? ''));
    }

    /**
     * A placeholder in the type's proportions, in a colour of the title's own. A portrait poster
     * carries the title, like a real one; landscape images are banners behind other text, so
     * they carry none.
     */
    public static function placeholderSvg(string $type, string $title): string
    {
        $hue = crc32($title) % 360;
        $background = sprintf(
            '<defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0" stop-color="hsl(%1$d, 40%%, 38%%)"/><stop offset="1" stop-color="hsl(%1$d, 45%%, 18%%)"/>'
            . '</linearGradient></defs><rect width="100%%" height="100%%" fill="url(#g)"/>',
            $hue
        );

        if ($type !== 'PosterPortrait') {
            return '<svg xmlns="http://www.w3.org/2000/svg" width="1280" height="720" viewBox="0 0 1280 720">'
                . $background . '</svg>';
        }

        $lines = array_slice(self::wrap($title !== '' ? $title : 'Untitled', 14), 0, 5);
        $top = (int) (300 - (count($lines) - 1) * 23);
        $text = '';
        foreach ($lines as $index => $line) {
            $text .= sprintf(
                '<text x="200" y="%d" text-anchor="middle" font-size="40" font-weight="700">%s</text>',
                $top + $index * 46,
                htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            );
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="600" viewBox="0 0 400 600">'
            . $background
            . '<rect x="16" y="16" width="368" height="568" rx="6" fill="none" stroke="#fff" stroke-opacity="0.25"/>'
            . '<g fill="#fff" font-family="system-ui, -apple-system, Segoe UI, Roboto, sans-serif">' . $text . '</g></svg>';
    }

    /**
     * Whole words in lines of up to $width letters (wordwrap() counts bytes, so "ç" or "ã" break
     * lines early); a longer word gets a line of its own.
     *
     * @return list<string>
     */
    private static function wrap(string $text, int $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $next = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && mb_strlen($next) > $width) {
                $lines[] = $line;
                $next = $word;
            }
            $line = $next;
        }

        return [...$lines, $line];
    }

    /**
     * The body with every image URL pointing to the placeholder (unchanged without one).
     * Decoded as objects, so empty objects stay objects.
     */
    private function withPlaceholders(string $body): string
    {
        if ($this->placeholderUrl === null || $body === '') {
            return $body;
        }

        /** @var mixed $data */
        $data = json_decode($body);
        if (!is_array($data) && !is_object($data)) {
            return $body;
        }

        return (string) json_encode($this->replaceImages($data, ''), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function replaceImages(mixed $value, string $title): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->replaceImages($item, $title), $value);
        }

        if (!is_object($value)) {
            return $value;
        }

        // A film has a title, a theater a name: whichever names the images below.
        $own = $value->title ?? $value->name ?? null;
        $title = is_string($own) ? $own : $title;
        foreach (get_object_vars($value) as $key => $item) {
            $value->{$key} = match (true) {
                in_array($key, ['imageFeatured', 'image'], true) && is_string($item) && $item !== ''
                    => $this->placeholder('Featured', $title),
                $key === 'images' && is_array($item) => array_map(fn (mixed $image): mixed => $this->replaceImage($image, $title), $item),
                default => $this->replaceImages($item, $title),
            };
        }

        return $value;
    }

    private function replaceImage(mixed $image, string $title): mixed
    {
        // An empty URL stays empty, as for imageFeatured: the templates show the title instead.
        if (is_object($image) && isset($image->url) && is_string($image->url) && $image->url !== '') {
            $type = isset($image->type) && is_string($image->type) ? $image->type : '';
            $image->url = $this->placeholder($type, $title);
        }

        return $image;
    }

    private function placeholder(string $type, string $title): string
    {
        $url = (string) $this->placeholderUrl;
        $query = http_build_query([self::PLACEHOLDER_ARG => $type !== '' ? $type : 'Image', 'title' => $title]);

        return $url . (str_contains($url, '?') ? '&' : '?') . $query;
    }

    /**
     * A film by id or url key, from the recorded single films and lists.
     *
     * @return array<string, mixed>|null
     */
    private function findEvent(string $idOrKey): ?array
    {
        $names = ['event', 'event-with-trailers', 'nowplaying', 'coming-soon', 'events-city', 'events-coming-soon'];
        foreach ($names as $name) {
            /** @var mixed $data */
            $data = json_decode($this->body($name), true);
            $items = is_array($data) && isset($data['items']) && is_array($data['items']) ? $data['items'] : [$data];
            foreach ($items as $item) {
                if (is_array($item) && (($item['id'] ?? null) === $idOrKey || ($item['urlKey'] ?? null) === $idOrKey)) {
                    /** @var array<string, mixed> $item */
                    return $item;
                }
            }
        }

        return null;
    }
}
