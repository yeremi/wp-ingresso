<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Templates;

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
            new Event(id: '24521', title: 'Film A', trailers: [new Trailer(url: 'https://youtu.be/x')])
        );
        $session = new GenericSession(id: 's1', time: '20:00', siteUrl: 'https://ingresso.example/s1');
        expectApplied('ingresso_session_get_by_event_partnership')->once()->with('24521')->andReturn([
            new ShowTimeByMovie(theaters: [new SimplifiedTheater(name: 'Cine A & B', rooms: [
                new GenericTheaterRoom(genericSession: [$session]),
            ]),]),
        ]);

        $html = $this->render();

        self::assertStringContainsString('alt="Film A"', $html);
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

        self::assertStringContainsString('This movie is not available right now.', $this->render());
    }

    private function render(): string
    {
        ob_start();
        include dirname(__DIR__, 3) . '/templates/template-ingresso-event.php';
        return (string) ob_get_clean();
    }
}
