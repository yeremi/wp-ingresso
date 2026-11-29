<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\WpEnv;

use ReflectionMethod;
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

    public function testWithoutAPlaceholderUrlTheRealImagesAreKept(): void
    {
        self::assertStringContainsString('akamaihd.net', $this->respond('/templates/nowplaying/1/partnership/home')['body']);
    }

    public function testImagesPointToPlaceholdersWithTheirTypeAndTitle(): void
    {
        $api = new IngressoApiFixtures(dirname(__DIR__, 2) . '/Fixtures/IngressoApi', 'http://localhost:8890/');
        $answer = $api->respond(IngressoApiFixtures::BASE . '/templates/nowplaying/1/partnership/home');
        self::assertIsArray($answer);

        /** @var array{items: list<array{title: string, images: list<array{url: string, type: string}>}>} $data */
        $data = json_decode($answer['body'], true);
        $film = $data['items'][0];
        $expected = 'http://localhost:8890/?' . http_build_query(
            [IngressoApiFixtures::PLACEHOLDER_ARG => $film['images'][0]['type'], 'title' => $film['title']]
        );

        self::assertSame($expected, $film['images'][0]['url']);
        self::assertDoesNotMatchRegularExpression('#https?://(?!localhost)[^"]+\.(jpe?g|png|webp)#i', $answer['body']);
    }

    public function testPlaceholdersKeepEmptyObjectsAndDecimals(): void
    {
        $api = new IngressoApiFixtures(dirname(__DIR__, 2) . '/Fixtures/IngressoApi', 'http://localhost:8890/');
        // session.json has empty objects; the lists have ratings such as 0.0.
        foreach (['/sessions/87797440/partnership/home' => '{}', '/templates/nowplaying/1/partnership/home' => '.0,'] as $path => $needle) {
            $real = $this->respond($path)['body'];
            $answer = $api->respond(IngressoApiFixtures::BASE . $path);
            self::assertIsArray($answer);
            self::assertGreaterThan(0, substr_count(str_replace(' ', '', $real), $needle), $path);
            self::assertSame(
                substr_count(str_replace(' ', '', $real), $needle),
                substr_count($answer['body'], $needle),
                $path
            );
        }
    }

    public function testAPlaceholderRequestReadsItsArgumentsAsGiven(): void
    {
        $arg = IngressoApiFixtures::PLACEHOLDER_ARG;

        self::assertNull(IngressoApiFixtures::placeholderResponse(['p' => '1']));
        // Not slashed yet (mu-plugins run before wp_magic_quotes()); escaped once, by the SVG.
        $svg = (string) IngressoApiFixtures::placeholderResponse([$arg => 'PosterPortrait', 'title' => 'AC\\DC <3']);
        self::assertStringContainsString('>AC\\DC &lt;3</text>', $svg);
        // Arrays and invalid UTF-8 are ignored, never a warning in the SVG.
        $badTitle = (string) IngressoApiFixtures::placeholderResponse([$arg => 'PosterPortrait', 'title' => "\xff"]);
        self::assertStringContainsString('>Untitled</text>', $badTitle);
        $badType = (string) IngressoApiFixtures::placeholderResponse([$arg => ['x'], 'title' => ['y']]);
        self::assertStringStartsWith('<svg', $badType);
        self::assertNotFalse(simplexml_load_string($badType));
    }

    public function testAnEmptyImageUrlStaysEmpty(): void
    {
        $method = new ReflectionMethod(IngressoApiFixtures::class, 'replaceImages');
        $api = new IngressoApiFixtures(dirname(__DIR__, 2) . '/Fixtures/IngressoApi', 'http://localhost:8890/');
        $film = (object) ['title' => 'A', 'imageFeatured' => '', 'images' => [(object) ['url' => '', 'type' => 'PosterPortrait']]];

        /** @var object{imageFeatured: string, images: list<object{url: string}>} $result */
        $result = $method->invoke($api, $film, '');

        self::assertSame('', $result->imageFeatured);
        self::assertSame('', $result->images[0]->url);
    }

    public function testThePlaceholderSvgHasTheTypesShapeAndAnEscapedTitle(): void
    {
        $portrait = IngressoApiFixtures::placeholderSvg('PosterPortrait', 'Tom & Jerry <3');
        $banner = IngressoApiFixtures::placeholderSvg('PosterHorizontal', 'Tom & Jerry <3');

        self::assertStringContainsString('viewBox="0 0 400 600"', $portrait);
        self::assertStringContainsString('Tom &amp; Jerry &lt;3', $portrait);
        self::assertNotFalse(simplexml_load_string($portrait));
        // A banner sits behind other text: no words on it.
        self::assertStringContainsString('viewBox="0 0 1280 720"', $banner);
        self::assertStringNotContainsString('<text', $banner);
        self::assertNotFalse(simplexml_load_string($banner));
    }

    public function testPlaceholderTitlesBreakBetweenWholeWords(): void
    {
        // 14 letters but 15 bytes: wordwrap() would leave ")" alone on the next line.
        $svg = IngressoApiFixtures::placeholderSvg('PosterPortrait', 'A Paixão De Cristo (Relançamento)');

        self::assertStringContainsString('>(Relançamento)</text>', $svg);
        self::assertStringContainsString('>A Paixão De</text>', $svg);
    }
}
