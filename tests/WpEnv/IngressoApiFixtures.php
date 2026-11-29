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
 *
 * @throws JsonException From the constructor when index.json is broken.
 */
final class IngressoApiFixtures
{
    public const BASE = 'https://api-content.ingresso.com/v0';

    /** @var array{city: string, theater: string, partnership: string, responses: array<string, array{endpoint: string, status: int}>} */
    private array $index;

    /** @var array<string, string> Bodies read in this request, by fixture name. */
    private array $bodies = [];

    public function __construct(private readonly string $directory)
    {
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
            return (string) gzdecode((string) file_get_contents($raw));
        }

        $trimmed = $this->directory . '/' . $name . '.json';
        return is_file($trimmed) ? (string) file_get_contents($trimmed) : '';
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
