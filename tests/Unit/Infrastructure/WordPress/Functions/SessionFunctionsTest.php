<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Functions;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\ValueObject\ShowTimeByMovie;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\SessionFunctions;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class SessionFunctionsTest extends TestCase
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

    public function testSessionsArePassedAValidId(): void
    {
        $sessions = [new ShowTimeByMovie()];
        expect('get_query_var')->with('film_id')->andReturn('24521');
        expectApplied(SessionFunctions::FILTER_SESSION_BY_EVENT_PARTNERSHIP)
            ->once()
            ->with('24521')
            ->andReturn($sessions);

        self::assertSame($sessions, SessionFunctions::getSessionEventPartnership());
    }

    /**
     * @dataProvider invalidValues
     */
    public function testSessionsAreNotQueriedForAnInvalidId(mixed $value): void
    {
        expect('get_query_var')->with('film_id')->andReturn($value);
        expectApplied(SessionFunctions::FILTER_SESSION_BY_EVENT_PARTNERSHIP)->never();

        self::assertSame([], SessionFunctions::getSessionEventPartnership());
    }

    public static function invalidValues(): array
    {
        return [
            'placeholder' => ['{partnership}'],
            'parent segment' => ['..'],
            'array' => [['1']],
        ];
    }

    public function testAnExplicitIdIsUsedInsteadOfTheQueryVar(): void
    {
        expect('get_query_var')->never();
        expectApplied(SessionFunctions::FILTER_SESSION_BY_EVENT_PARTNERSHIP)->once()->with('42')->andReturn([]);

        self::assertSame([], SessionFunctions::getSessionEventPartnership('42'));
    }
}
