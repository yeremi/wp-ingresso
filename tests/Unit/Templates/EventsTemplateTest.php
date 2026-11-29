<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\FilterResult;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\TemplatesFunctions;
use Yeremi\Ingresso\Presentation\Frontend\Sections;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Renders templates/template-ingresso-events.php with stubbed filters.
 *
 * @coversNothing
 */
class EventsTemplateTest extends TestCase
{
    private const TEMPLATE_FILTERS = [
        TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP,
        TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP,
        TemplatesFunctions::FILTER_TEMPLATE_SOON,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        when('add_action')->justReturn(true);
        when('register_deactivation_hook')->justReturn(null);
        when('plugin_dir_path')->justReturn(dirname(__DIR__, 3) . '/');
        // No theme override: the parts come from the plugin's templates/parts/.
        when('locate_template')->justReturn('');
        defined('ABSPATH') || define('ABSPATH', '/');
        // For getPluginDirPath().
        require_once dirname(__DIR__, 3) . '/wp-ingresso.php';
        when('get_header')->justReturn(null);
        when('get_footer')->justReturn(null);
        when('home_url')->alias(static fn (string $path = ''): string => 'https://site.example/' . $path);
        when('user_trailingslashit')->returnArg();
        // Only the three listing filters are hooked; the poster filter isn't, so posters are ''.
        when('has_filter')->alias(static fn (string $filter): bool => in_array($filter, self::TEMPLATE_FILTERS, true));
        FilterResult::reset();
        Sections::reset();
    }

    protected function tearDown(): void
    {
        FilterResult::reset();
        Sections::reset();
        tearDown();
        parent::tearDown();
    }

    public function testWithNoMoviesOnlyTheEmptyStateIsRendered(): void
    {
        $html = $this->render([], new EventList(), new EventList());

        self::assertStringContainsString('role="status"', $html);
        self::assertStringNotContainsString('Highlights', $html);
    }

    public function testAHighlightWithoutAnEventIsDropped(): void
    {
        $html = $this->render(
            [new Highlight(), new Highlight(new Event(id: '1', title: 'Film A'))],
            new EventList(),
            new EventList()
        );

        self::assertStringContainsString('Highlights', $html);
        self::assertSame(1, substr_count($html, 'font-bold">Film A</span>'));
        // ING-24: one h1 for the page; the sections are h2.
        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringContainsString('<h2', $html);
        self::assertStringNotContainsString('role="status"', $html);
    }

    public function testHighlightsWithoutEventsGiveTheEmptyState(): void
    {
        $html = $this->render([new Highlight(), new Highlight()], new EventList(), new EventList());

        self::assertStringNotContainsString('Highlights', $html);
        self::assertStringContainsString('role="status"', $html);
    }

    public function testWrongFilterResultsGiveTheEmptyStateNotAnError(): void
    {
        when('_doing_it_wrong')->justReturn(null);

        $html = $this->render(null, ['not', 'a', 'list'], 'oops');

        self::assertStringContainsString('role="status"', $html);
    }

    private function render(mixed $highlights, mixed $nowPlaying, mixed $soon): string
    {
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP)->andReturn($highlights);
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP)->andReturn($nowPlaying);
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_SOON)->andReturn($soon);

        ob_start();
        include dirname(__DIR__, 3) . '/templates/template-ingresso-events.php';
        return (string) ob_get_clean();
    }
}
