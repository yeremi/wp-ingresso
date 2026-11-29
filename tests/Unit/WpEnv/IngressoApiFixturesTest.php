<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\WpEnv;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Tests\WpEnv\IngressoApiFixtures;

/**
 * @covers \Yeremi\Ingresso\Tests\WpEnv\IngressoApiFixtures
 */
class IngressoApiFixturesTest extends TestCase
{
    private IngressoApiFixtures $api;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new IngressoApiFixtures(dirname(__DIR__, 2) . '/Fixtures/IngressoApi');
    }

    public function testOtherUrlsAreLeftToWordPress(): void
    {
        self::assertNull($this->api->respond('https://example.com/v0/states'));
    }

    public function testARecordedEndpointGetsItsUntrimmedBody(): void
    {
        $answer = $this->respond('/templates/soon/1/partnership/home');

        self::assertSame(200, $answer['status']);
        // raw/coming-soon.json.gz, not the 5-item trimmed copy.
        self::assertGreaterThan(5, count(json_decode($answer['body'], true)['items']));
    }

    public function testRecordedErrorsKeepTheirStatus(): void
    {
        self::assertSame(404, $this->respond('/events/99999999/partnership/home')['status']);
        self::assertSame(204, $this->respond('/templates/nowplaying/999999/partnership/home')['status']);
    }

    public function testAFilmOnlyFoundInAListIsServedAsTheApiWould(): void
    {
        // A coming-soon film that isn't one of the films recorded on their own.
        $fixtures = dirname(__DIR__, 2) . '/Fixtures/IngressoApi/';
        /** @var array{items: list<array{id: string, urlKey: string}>} $soon */
        $soon = json_decode((string) gzdecode((string) file_get_contents($fixtures . 'raw/coming-soon.json.gz')), true);
        $recorded = [
            json_decode((string) file_get_contents($fixtures . 'event.json'), true)['id'],
            json_decode((string) file_get_contents($fixtures . 'event-with-trailers.json'), true)['id'],
        ];
        $film = array_values(array_filter($soon['items'], static fn (array $item): bool => !in_array($item['id'], $recorded, true)))[0];

        $byId = $this->respond('/events/' . $film['id'] . '/partnership/home');
        $byKey = $this->respond('/events/url-key/' . $film['urlKey'] . '/partnership/home');

        self::assertSame(200, $byId['status']);
        self::assertSame('film from a list', $byId['fixture']);
        self::assertSame('film from a list', $byKey['fixture']);
        self::assertSame($film['id'], json_decode($byId['body'], true)['id']);
        self::assertSame($film['id'], json_decode($byKey['body'], true)['id']);
    }

    public function testListsUnderEventsAreNotMistakenForFilms(): void
    {
        // Another partnership than the capture's: a list, not "film not found".
        self::assertSame(204, $this->respond('/events/coming-soon/partnership/other')['status']);
    }

    public function testTheSettingsAreTheCaptures(): void
    {
        self::assertSame(['cityId' => '1', 'theaterId' => '413', 'partnership' => 'home'], $this->api->settings());
    }

    public function testWhatWasntRecordedGetsTheApisAnswerForUnknown(): void
    {
        self::assertSame(404, $this->respond('/events/123/partnership/home')['status']);
        self::assertSame(404, $this->respond('/sessions/123/partnership/home')['status']);
        self::assertSame(204, $this->respond('/sessions/city/1/event/123/partnership/home')['status']);
    }

    /**
     * @return array{status: int, body: string, fixture: string}
     */
    private function respond(string $path): array
    {
        $answer = $this->api->respond(IngressoApiFixtures::BASE . $path);
        self::assertNotNull($answer);
        return $answer;
    }
}
