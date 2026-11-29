<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Templates;

use DateTimeZone;
use DateTimeImmutable;
use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\GenericSession;
use Yeremi\Ingresso\Domain\ValueObject\GenericTheaterRoom;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Domain\ValueObject\SimplifiedTheater;
use Yeremi\Ingresso\Domain\ValueObject\Trailer;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\FilterResult;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Renders templates/template-ingresso-event.php (the /cinema/{id} page) with stubbed filters.
 *
 * @coversNothing
 */
class EventTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        when('add_action')->justReturn(true);
        when('register_deactivation_hook')->justReturn(null);
        when('plugin_dir_path')->justReturn(dirname(__DIR__, 3) . '/');
        when('plugin_dir_url')->justReturn('https://site.example/wp-content/plugins/wp-ingresso/');
        when('locate_template')->justReturn('');
        defined('ABSPATH') || define('ABSPATH', '/');
        // For getPluginDirPath().
        require_once dirname(__DIR__, 3) . '/wp-ingresso.php';
        when('get_header')->justReturn(null);
        when('get_footer')->justReturn(null);
        when('wp_sprintf')->alias('sprintf');
        when('get_option')->justReturn('Y-m-d');
        when('wp_timezone')->justReturn(new DateTimeZone('UTC'));
        when('wp_date')->alias(static fn (string $format, int $time, DateTimeZone $zone): string => (new DateTimeImmutable())->setTimestamp($time)->setTimezone($zone)->format($format));
        when('get_query_var')->justReturn('24521');
        when('has_filter')->alias(static fn (string $filter): bool => in_array(
            $filter,
            ['ingresso_event_get_one', 'ingresso_session_get_by_event_partnership'],
            true
        ));
        FilterResult::reset();
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        FilterResult::reset();
        tearDown();
        parent::tearDown();
    }

    public function testAFilmPageRendersItsDetailsAndShowtimes(): void
    {
        expectApplied('ingresso_event_get_one')->once()->with('24521')->andReturn(
            new Event(id: '24521', title: 'Film A', contentRating: 'L', trailers: [new Trailer(url: 'https://youtu.be/x')])
        );
        $session = new GenericSession(id: 's1', time: '20:00', siteUrl: 'https://ingresso.example/s1');
        expectApplied('ingresso_session_get_by_event_partnership')->once()->with('24521')->andReturn([
            new ShowTimeByMovie(date: '2026-12-04', theaters: [new SimplifiedTheater(name: 'Cine A & B', rooms: [
                new GenericTheaterRoom(genericSession: [$session]),
            ]),]),
        ]);

        $html = $this->render();

        // The poster is decorative: the title is the h1 right after it.
        self::assertStringNotContainsString('alt="Film A"', $html);
        // ING-24: the film title is the page's only h1, the synopsis an h2.
        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringContainsString('<h1 class="wp-ingresso-m-0">Film A</h1>', $html);
        self::assertMatchesRegularExpression('#<h2[^>]*>Synopsis</h2>#', $html);
        // ING-48/49: decorative images have an empty alt; links that open a new tab say so, and the
        // Buy links name their session (the same time repeats on other days).
        self::assertMatchesRegularExpression('#<img src="[^"]*play-icon\.svg" alt=""#', $html);
        self::assertStringContainsString('Film A, trailer 1 (opens in a new tab)', $html);
        self::assertStringContainsString('tickets for 20:00 on 2026-12-04 at Cine A &amp; B (opens in a new tab)', $html);
        // ING-24: trailers and showtimes have their own headings, the days one level below.
        self::assertMatchesRegularExpression('#<h2 class="wp-ingresso-sr-only">Trailers</h2>#', $html);
        self::assertMatchesRegularExpression('#<h2 class="wp-ingresso-sr-only">Showtimes</h2>#', $html);
        self::assertMatchesRegularExpression('#<h3[^>]*>2026-12-04</h3>#', $html);
        // ING-50: the badge's meaning is in text, not only in its colour.
        self::assertStringContainsString('Age rating: suitable for all ages', $html);
        self::assertStringContainsString('20:00', $html);
        // The theater name is escaped once: "&" is "&amp;", not "&amp;amp;".
        self::assertStringContainsString('Theater: Cine A &amp; B', $html);
        // Trailers keep the old spacing to the showtimes: no bottom padding of their own.
        self::assertStringContainsString('<div class="wp-ingresso-px-20 wp-ingresso-pt-20">', $html);
        self::assertStringNotContainsString('role="status"', $html);
    }

    public function testAFilmWithoutShowtimesSaysSo(): void
    {
        expectApplied('ingresso_event_get_one')->andReturn(new Event(id: '24521'));
        expectApplied('ingresso_session_get_by_event_partnership')->andReturn([]);

        self::assertStringContainsString('No showtimes are available right now.', $this->render());
    }

    public function testAFilmTheApiCantReturnShowsTheUnavailableNotice(): void
    {
        expectApplied('ingresso_event_get_one')->andReturn(new Event());
        expectApplied('ingresso_session_get_by_event_partnership')->never();

        $html = $this->render();

        // The notice is the page's h1 (ING-24).
        self::assertStringContainsString('<h1 class="wp-ingresso-m-0">This movie is not available right now.</h1>', $html);
    }

    public function testAnUnknownRatingShowsNoBadge(): void
    {
        expectApplied('ingresso_event_get_one')->andReturn(new Event(id: '24521', contentRating: 'Verifique'));
        expectApplied('ingresso_session_get_by_event_partnership')->andReturn([]);

        self::assertStringNotContainsString('Age rating', $this->render());
    }

    private function render(): string
    {
        ob_start();
        include dirname(__DIR__, 3) . '/templates/template-ingresso-event.php';
        return (string) ob_get_clean();
    }
}
