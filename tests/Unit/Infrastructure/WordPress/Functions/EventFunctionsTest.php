<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Functions;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\ValueObject\Event;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\EventFunctions;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class EventFunctionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        when('has_filter')->justReturn(true);
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testGetOnePassesAValidIdToTheFilter(): void
    {
        $event = new Event();
        expect('get_query_var')->with('film_id')->andReturn('24521');
        expectApplied(EventFunctions::FILTER_EVENT_GET_ONE)
            ->once()
            ->with('24521')
            ->andReturn($event);

        self::assertSame($event, EventFunctions::getOne());
    }

    public function testGetOneDoesNotQueryTheApiForAnInvalidId(): void
    {
        expect('get_query_var')->with('film_id')->andReturn('..');
        expectApplied(EventFunctions::FILTER_EVENT_GET_ONE)->never();

        self::assertSame('', EventFunctions::getOne()->getId());
    }
}
