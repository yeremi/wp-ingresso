<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Blocks;

use WP;
use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Domain\ValueObject\Trailer;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\FilterResult;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\TemplatesFunctions;
use Yeremi\Ingresso\Presentation\Blocks\BlocksRegistration;
use Yeremi\Ingresso\Presentation\Frontend\Sections;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * @covers \Yeremi\Ingresso\Presentation\Blocks\BlocksRegistration
 * @covers \Yeremi\Ingresso\Presentation\Frontend\Sections
 * @covers \Yeremi\Ingresso\Presentation\Frontend\TemplateParts
 */
class BlocksRegistrationTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    /** @var list<string> Handles passed to wp_enqueue_style(). */
    private array $enqueued = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        when('add_action')->justReturn(true);
        when('register_deactivation_hook')->justReturn(null);
        when('plugin_dir_path')->justReturn(realpath(self::ROOT) . '/');
        when('plugin_dir_url')->justReturn('https://site.example/wp-content/plugins/wp-ingresso/');
        when('locate_template')->justReturn('');
        when('home_url')->alias(static fn (string $path = ''): string => 'https://site.example/' . $path);
        when('user_trailingslashit')->returnArg();
        when('get_block_wrapper_attributes')->alias(
            static fn (array $extra = []): string => sprintf('class="wp-block %s"', $extra['class'] ?? '')
        );
        // Only the listing filters are hooked; posters are ''.
        when('has_filter')->alias(static fn (string $filter): bool => str_starts_with($filter, 'ingresso_templates_')
            || in_array($filter, ['ingresso_event_get_one', 'ingresso_session_get_by_event_partnership'], true));
        defined('ABSPATH') || define('ABSPATH', '/');
        // For getPluginDirPath().
        require_once self::ROOT . '/wp-ingresso.php';
        when('rest_is_integer')->alias(static fn (mixed $value): bool => is_int($value)
            || (is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1)
            || (is_float($value) && floor($value) === $value));
        $this->enqueued = [];
        when('wp_enqueue_style')->alias(function (string $handle): void {
            $this->enqueued[] = $handle;
        });
        FilterResult::reset();
        Sections::reset();
        require_once self::ROOT . '/tests/Stubs/WP.php';
        $GLOBALS['wp'] = new WP();
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        unset($GLOBALS['wp']);
        FilterResult::reset();
        Sections::reset();
        tearDown();
        parent::tearDown();
    }

    public function testRegistersEachBuiltBlockWithAPhpRenderCallback(): void
    {
        $registered = [];
        when('register_block_type')->alias(static function (string $path, array $args) use (&$registered): bool {
            $registered[basename($path)] = is_callable($args['render_callback'] ?? null);
            return true;
        });

        (new BlocksRegistration())->registerBlocks();

        self::assertSame(array_fill_keys(array_keys(BlocksRegistration::BLOCKS), true), $registered);
    }

    public function testTheCountAttributeLimitsTheMovies(): void
    {
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP, [
            new Event(id: '1', title: 'Film A', isPlaying: true),
            new Event(id: '2', title: 'Film B'),
            new Event(id: '3', title: 'Film C'),
        ]);

        $html = (new BlocksRegistration())->render('now-playing', ['count' => 2]);

        self::assertStringStartsWith('<div class="wp-block wp-ingresso">', $html);
        self::assertStringContainsString('font-bold">Film A</span>', $html);
        self::assertStringContainsString('font-bold">Film B</span>', $html);
        self::assertStringNotContainsString('Film C', $html);
        self::assertStringContainsString('https://site.example/cinema/1', $html);
    }

    public function testABlockWithoutMoviesShowsTheEmptyState(): void
    {
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_SOON, []);

        $html = (new BlocksRegistration())->render('coming-soon', ['count' => 12]);

        self::assertStringContainsString('role="status"', $html);
    }

    public function testHighlightsWithoutAnEventAreDropped(): void
    {
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP)
            ->andReturn([new Highlight(), new Highlight(new Event(id: '1', title: 'Film A'))]);

        $html = (new BlocksRegistration())->render('highlights', []);

        self::assertSame(1, substr_count($html, 'font-bold">Film A</span>'));
    }

    /**
     * @dataProvider provideEmptyBlocks
     */
    public function testHideWhenEmptyRendersNothingInsteadOfTheNotice(string $block): void
    {
        when('get_query_var')->justReturn('');
        when('apply_filters')->justReturn(null);
        when('_doing_it_wrong')->justReturn(null);

        self::assertSame('', (new BlocksRegistration())->render($block, ['hideWhenEmpty' => true, 'filmId' => '1']));
        self::assertStringContainsString('role="status"', (new BlocksRegistration())->render($block, ['filmId' => '1']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEmptyBlocks(): iterable
    {
        foreach (array_keys(BlocksRegistration::BLOCKS) as $block) {
            if ($block !== 'no-movies') {
                yield $block => [$block];
            }
        }
    }

    public function testTheNoMoviesNoticeOnlyShowsWhenAllListsAreEmpty(): void
    {
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP)->andReturn([]);
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP)->andReturn(new EventList());
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_SOON)->andReturn(new EventList([new Event(id: '1')]));

        // Now playing is empty but coming soon isn't: no "no movies" notice (ING-21 review).
        self::assertSame('', (new BlocksRegistration())->render('no-movies', []));
    }

    public function testTheNoMoviesNoticeWhenEverythingIsEmpty(): void
    {
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP)->andReturn([]);
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP)->andReturn(new EventList());
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_SOON)->andReturn(new EventList());

        self::assertStringContainsString('role="status"', (new BlocksRegistration())->render('no-movies', []));
    }

    public function testACountOfZeroShowsAllMovies(): void
    {
        $events = array_map(static fn (int $i): Event => new Event(id: (string) $i, title: 'Film ' . $i), range(1, 60));
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP, $events);

        self::assertSame(60, substr_count((new BlocksRegistration())->render('now-playing', ['count' => 0]), 'font-bold">Film '));
    }

    public function testRenderingEnqueuesTheStylesheet(): void
    {
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_SOON, []);

        (new BlocksRegistration())->render('coming-soon', []);

        self::assertSame(['wp-ingresso-styles'], $this->enqueued);
    }

    public function testRepeatedLinksNameTheFilmAfterTheVisibleLabel(): void
    {
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP, [
            new Event(id: '1', title: 'Film A', contentRating: '14', isPlaying: true),
        ]);

        $html = (string) preg_replace('/\s+/', ' ', (new BlocksRegistration())->render('now-playing', []));

        // WCAG 2.5.3: the name starts with "See Showtimes"; the badge's "14" is hidden, its meaning follows.
        self::assertStringContainsString('See Showtimes<span class="wp-ingresso-sr-only">: Film A. Age rating: not recommended for viewers under 14', $html);
        self::assertStringContainsString('<span aria-hidden="true">14</span>', $html);
    }

    public function testTheComingSoonTrailerIconNamesItsLink(): void
    {
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_SOON, [
            new Event(id: '1', title: 'Film A', trailers: [new Trailer(url: 'https://youtu.be/x')]),
        ]);

        self::assertStringContainsString(
            'alt="Watch the trailer of Film A (opens in a new tab)"',
            (new BlocksRegistration())->render('coming-soon', [])
        );
    }

    public function testOnTheFilmRouteAnAutoLevelMakesTheTitleTheH1(): void
    {
        // Film templates customized in the Site Editor before headingLevel existed (ING-24).
        $GLOBALS['wp']->matched_rule = '^cinema/([a-zA-Z0-9-]+)/?$';
        when('get_query_var')->justReturn('42');
        expectApplied('ingresso_event_get_one')->andReturn(new Event(id: '42', title: 'Film A'));

        $html = (new BlocksRegistration())->render('film-details', ['filmId' => '', 'headingLevel' => 0]);

        self::assertStringContainsString('<h1 class="wp-ingresso-m-0">Film A</h1>', $html);
    }

    public function testTheHeadingLevelIsCappedAtThree(): void
    {
        expectApplied('ingresso_event_get_one')->andReturn(new Event(id: '42', title: 'Film A'));

        $html = (new BlocksRegistration())->render('film-details', ['filmId' => '42', 'headingLevel' => 5]);

        self::assertStringContainsString('<h3 class="wp-ingresso-m-0">Film A</h3>', $html);
        self::assertStringNotContainsString('<h5', $html);
    }

    public function testACountSavedAsAStringIsStillAppliedAsANumber(): void
    {
        // The code editor or an import can save {"count":"2"}; attributes are only validated on render.
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP, [
            new Event(id: '1', title: 'Film A'),
            new Event(id: '2', title: 'Film B'),
            new Event(id: '3', title: 'Film C'),
        ]);

        self::assertSame(2, substr_count((new BlocksRegistration())->render('now-playing', ['count' => '2']), 'font-bold">Film '));
    }

    public function testTwoBlocksOfTheSameKindShareOneFetch(): void
    {
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_SOON)->once()->andReturn(new EventList([new Event(id: '1')]));
        $blocks = new BlocksRegistration();

        $blocks->render('coming-soon', []);
        $blocks->render('coming-soon', ['count' => 1]);
    }

    public function testAnInvalidCountFallsBackToTheDefault(): void
    {
        $events = array_map(static fn (int $i): Event => new Event(id: (string) $i, title: 'Film ' . $i), range(1, 40));
        $this->listing(TemplatesFunctions::FILTER_TEMPLATE_SOON, $events);

        $html = (new BlocksRegistration())->render('coming-soon', ['count' => 'lots']);

        self::assertSame(36, substr_count($html, 'font-bold">Film '));
    }

    public function testAFilmBlockShowsTheFilmOfItsAttribute(): void
    {
        expectApplied('ingresso_event_get_one')->once()->with('24521')->andReturn(new Event(id: '24521', title: 'Film A'));
        when('get_query_var')->justReturn('');

        $html = (new BlocksRegistration())->render('film-details', ['filmId' => ' 24521 ']);

        self::assertStringContainsString('Film A', $html);
        // In a block on another page the title is an h2: the page has its own h1.
        self::assertStringContainsString('<h2 class="wp-ingresso-m-0">Film A</h2>', $html);
        self::assertStringNotContainsString('role="status"', $html);
    }

    public function testWithoutAFilmIdTheBlockShowsTheFilmOfTheCurrentPage(): void
    {
        // Block templates for /cinema/{id} (ING-21) leave the id empty.
        $GLOBALS['wp']->matched_rule = '^cinema/([a-zA-Z0-9-]+)/?$';
        when('get_query_var')->justReturn('777');
        expectApplied('ingresso_event_get_one')->once()->with('777')->andReturn(new Event(id: '777'));
        expectApplied('ingresso_session_get_by_event_partnership')->once()->with('777')->andReturn([]);

        $html = (new BlocksRegistration())->render('showtimes', ['filmId' => '']);

        self::assertStringContainsString('No showtimes are available right now.', $html);
    }

    public function testWithoutAFilmIdTheQueryVarIsIgnoredOutsideTheFilmRoute(): void
    {
        // `/any-page/?film_id=24521`: $_GET sets the public query var on any URL.
        $GLOBALS['wp']->matched_rule = '(.?.+?)(?:/([0-9]+))?/?$';
        when('get_query_var')->justReturn('24521');
        expectApplied('ingresso_event_get_one')->never();

        self::assertStringContainsString(
            'This movie is not available right now.',
            (new BlocksRegistration())->render('film-details', [])
        );
    }

    public function testTheFilmTemplateMakesTheTitleTheH1(): void
    {
        expectApplied('ingresso_event_get_one')->andReturn(new Event(id: '42', title: 'Film A'));

        $html = (new BlocksRegistration())->render('film-details', ['filmId' => '42', 'headingLevel' => 1]);

        self::assertStringContainsString('<h1 class="wp-ingresso-m-0">Film A</h1>', $html);
    }

    public function testShowtimesOfAnExplicitFilm(): void
    {
        expectApplied('ingresso_event_get_one')->once()->with('42')->andReturn(new Event(id: '42'));
        expectApplied('ingresso_session_get_by_event_partnership')->once()->with('42')->andReturn([]);

        (new BlocksRegistration())->render('showtimes', ['filmId' => '42']);
    }

    /**
     * @dataProvider provideUnavailableFilms
     */
    public function testAFilmThatCantBeShownGetsTheUnavailableNotice(string $filmId, string $queryVar): void
    {
        when('get_query_var')->justReturn($queryVar);
        when('apply_filters')->justReturn(new Event());

        foreach (['film-details', 'showtimes'] as $block) {
            self::assertStringContainsString(
                'This movie is not available right now.',
                (new BlocksRegistration())->render($block, ['filmId' => $filmId])
            );
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideUnavailableFilms(): iterable
    {
        yield 'unknown film' => ['999', ''];
        yield 'invalid id' => ['../x', ''];
        yield 'no id outside /cinema' => ['', ''];
    }

    /**
     * @param list<Event> $events
     */
    private function listing(string $filter, array $events): void
    {
        expectApplied($filter)->andReturn(new EventList($events));
    }
}
