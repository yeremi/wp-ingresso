<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Functions;

use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Domain\ValueObject\EventList;
use Yeremi\Ingresso\Domain\ValueObject\Highlight;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Domain\ValueObject\Trailer;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\FilterResult;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\SessionFunctions;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\TemplatesFunctions;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The template functions get their data from public filters that any callback can hook:
 * a wrong type is reported once with _doing_it_wrong() and becomes an empty value (ING-35).
 *
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Functions\FilterResult
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Functions\SessionFunctions
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Functions\TemplatesFunctions
 */
class FilterResultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        when('has_filter')->justReturn(true);
        when('get_query_var')->justReturn('24521');
        FilterResult::reset();
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        // The reported filters are static: don't let them hide a report in another test class.
        FilterResult::reset();
        tearDown();
        parent::tearDown();
    }

    /**
     * @dataProvider provideWrongResults
     */
    public function testAWrongTypeIsReportedAndBecomesEmpty(string $filter, mixed $returned, callable $call, mixed $empty): void
    {
        expectApplied($filter)->andReturn($returned);
        expect('_doing_it_wrong')->once()->with($filter, Mockery::type('string'), FilterResult::SINCE);

        self::assertEquals($empty, $call());
    }

    /**
     * @return iterable<string, array{string, mixed, callable, mixed}>
     */
    public static function provideWrongResults(): iterable
    {
        yield 'all movies: null' => [EventFunctions::FILTER_EVENT_ALL_AVAILABLE, null, EventFunctions::getAllMovies(...), new EventList()];
        yield 'one event: array' => [EventFunctions::FILTER_EVENT_GET_ONE, ['id' => '1'], EventFunctions::getOne(...), new Event()];
        yield 'poster: int' => [EventFunctions::FILTER_EVENT_POSTER, 42, static fn (): string => EventFunctions::getPoster(new Event()), ''];
        yield 'trailers: string' => [EventFunctions::FILTER_EVENT_TRAILER, 'x', static fn (): array => EventFunctions::getTrailers(new Event()), []];
        yield 'sessions: false' => [SessionFunctions::FILTER_SESSION_BY_EVENT_PARTNERSHIP, false, SessionFunctions::getSessionEventPartnership(...), []];
        yield 'session exists: string' => [SessionFunctions::FILTER_SESSION_EXISTS, 'yes', static fn (): bool => SessionFunctions::sessionExists('k'), false];
        yield 'soon: array' => [TemplatesFunctions::FILTER_TEMPLATE_SOON, [], TemplatesFunctions::getSoon(...), []];
        yield 'now playing: null' => [TemplatesFunctions::FILTER_TEMPLATE_NOWPLAYING_CITY_PARTNERSHIP, null, TemplatesFunctions::getNowPlayingByCityAndPartnership(...), []];
        yield 'highlights: one Highlight' => [TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP, new Highlight(), TemplatesFunctions::getHighlightsByCityAndPartnership(...), []];
    }

    public function testWrongItemsAreDroppedAndTheRestKept(): void
    {
        $highlight = new Highlight();
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_HIGHLIGHTS_CITY_PARTNERSHIP)->andReturn([$highlight, 'oops', null, $highlight]);
        expect('_doing_it_wrong')->once();

        self::assertSame([$highlight, $highlight], TemplatesFunctions::getHighlightsByCityAndPartnership());
    }

    public function testEachFilterIsReportedOncePerRequest(): void
    {
        expectApplied(EventFunctions::FILTER_EVENT_POSTER)->twice()->andReturn(null);
        expect('_doing_it_wrong')->once();

        EventFunctions::getPoster(new Event());
        EventFunctions::getPoster(new Event());
    }

    public function testRightTypesPassThroughUnreported(): void
    {
        $sessions = [new ShowTimeByMovie()];
        $trailers = [new Trailer()];
        $list = new EventList([new Event('1')]);
        expectApplied(SessionFunctions::FILTER_SESSION_BY_EVENT_PARTNERSHIP)->andReturn($sessions);
        expectApplied(EventFunctions::FILTER_EVENT_TRAILER)->andReturn($trailers);
        expectApplied(TemplatesFunctions::FILTER_TEMPLATE_SOON)->andReturn($list);
        expect('_doing_it_wrong')->never();

        self::assertSame($sessions, SessionFunctions::getSessionEventPartnership());
        self::assertSame($trailers, EventFunctions::getTrailers(new Event()));
        self::assertSame($list->getItems(), TemplatesFunctions::getSoon());
    }

    public function testGetTrailersPassesTheEventToTheFilter(): void
    {
        // ING-19: it took a string, which the plugin's own callback rejects with a TypeError.
        $event = new Event('1');
        expectApplied(EventFunctions::FILTER_EVENT_TRAILER)->once()->with($event)->andReturn([]);

        self::assertSame([], EventFunctions::getTrailers($event));
    }

    public function testWithoutFiltersTheFunctionsReturnEmptyValues(): void
    {
        when('has_filter')->justReturn(false);
        expect('_doing_it_wrong')->never();

        self::assertEquals(new EventList(), EventFunctions::getAllMovies());
        self::assertSame([], TemplatesFunctions::getSoon());
        self::assertSame([], TemplatesFunctions::getHighlightsByCityAndPartnership());
        self::assertFalse(SessionFunctions::sessionExists('k'));
    }
}
