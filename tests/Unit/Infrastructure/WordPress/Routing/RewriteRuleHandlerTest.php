<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Routing;

use Closure;
use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

use function Brain\Monkey\Actions\expectAdded;
use function Brain\Monkey\Filters\expectAdded as expectFilterAdded;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class RewriteRuleHandlerTest extends TestCase
{
    private const CINEMA = ['^cinema/?$', 'index.php?cinema_page=true', 'top'];
    private const FILM = ['^cinema/([a-zA-Z0-9-]+)/?$', 'index.php?film_id=$matches[1]', 'top'];
    private const OUR_STORED_RULES = [
        '^cinema/?$' => 'index.php?cinema_page=true',
        '^cinema/([a-zA-Z0-9-]+)/?$' => 'index.php?film_id=$matches[1]',
    ];
    private const OTHER_STORED_RULES = ['^shop/?$' => 'index.php?shop=1'];

    /** @var list<array{string, string, string}> */
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        $this->added = [];
        when('add_rewrite_rule')->alias(function (string $regex, string $query, string $after): void {
            $this->added[] = [$regex, $query, $after];
        });
    }

    protected function tearDown(): void
    {
        // Count the Brain Monkey (Mockery) expectations as assertions.
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    /**
     * @dataProvider registrationOrders
     */
    public function testAddsEveryRuleWhicheverIsRegisteredFirst(bool $filmFirst): void
    {
        $this->storedRules(self::OUR_STORED_RULES);
        $rules = [new RewriteRule('cinema', 'cinema_page', 'true'), new RewriteRule('cinema/([a-zA-Z0-9-]+)', 'film_id')];
        $handler = new RewriteRuleHandler();
        foreach ($filmFirst ? array_reverse($rules) : $rules as $rule) {
            $handler->registerRule($rule);
        }

        $handler->addRewriteRules();

        self::assertSame($filmFirst ? [self::FILM, self::CINEMA] : [self::CINEMA, self::FILM], $this->added);
    }

    public static function registrationOrders(): array
    {
        return ['film first' => [true], 'cinema first' => [false]];
    }

    public function testDoesNotFlushWhenTheStoredRulesContainOurs(): void
    {
        $this->storedRules(self::OTHER_STORED_RULES + self::OUR_STORED_RULES);
        expect('flush_rewrite_rules')->never();

        $this->handler()->addRewriteRules();
    }

    /**
     * First request after activation or an update, or another flush saved rules without ours.
     *
     * @dataProvider storedRulesWithoutOurs
     */
    public function testFlushesWhenTheStoredRulesLackOurs(array $stored): void
    {
        $this->storedRules($stored);
        when('get_transient')->justReturn(false);
        expect('set_transient')->once()->with('wp_ingresso_rewrite_flush', 1, 600);
        expect('flush_rewrite_rules')->once()->with(false);

        $this->handler()->addRewriteRules();
    }

    public function testFlushesAtMostOncePerThrottleWindow(): void
    {
        $this->storedRules(self::OTHER_STORED_RULES);
        when('get_transient')->justReturn(1);
        expect('set_transient')->never();
        expect('flush_rewrite_rules')->never();

        $this->handler()->addRewriteRules();
    }

    public static function storedRulesWithoutOurs(): array
    {
        return [
            'none of ours' => [self::OTHER_STORED_RULES],
            'one missing' => [['^cinema/?$' => 'index.php?cinema_page=true']],
            'different target' => [['^cinema/?$' => 'index.php?cinema_page=1'] + self::OUR_STORED_RULES],
        ];
    }

    /**
     * @dataProvider nothingToCompare
     */
    public function testDoesNotFlushWhenWordPressStoresOrRebuildsNoRules(string $permalinks, mixed $stored): void
    {
        $this->storedRules($stored, $permalinks);
        expect('flush_rewrite_rules')->never();

        $this->handler()->addRewriteRules();
    }

    public static function nothingToCompare(): array
    {
        return [
            'plain permalinks' => ['', ''],
            'rules not built yet' => ['/%postname%/', ''],
            'rules emptied' => ['/%postname%/', []],
        ];
    }

    public function testHooksAreAddedOnceHoweverOftenInitIsCalled(): void
    {
        expectAdded('init')->once()->with(Mockery::type(Closure::class));
        expectFilterAdded('query_vars')->once()->with(Mockery::type(Closure::class));

        $handler = new RewriteRuleHandler();
        $handler->init();
        $handler->init();
    }

    public function testAddsEachRuleQueryVarOnce(): void
    {
        $handler = $this->handler();

        self::assertSame(
            ['p', 'cinema_page', ['an', 'array'], 'film_id'],
            $handler->addQueryVars($handler->addQueryVars(['p', 'cinema_page', ['an', 'array']]))
        );
    }

    private function storedRules(mixed $rules, string $permalinks = '/%postname%/'): void
    {
        when('get_option')->alias(static fn (string $name): mixed => match ($name) {
            'rewrite_rules' => $rules,
            'permalink_structure' => $permalinks,
        });
    }

    private function handler(): RewriteRuleHandler
    {
        return (new RewriteRuleHandler())
            ->registerRule(new RewriteRule('cinema', 'cinema_page', 'true'))
            ->registerRule(new RewriteRule('cinema/([a-zA-Z0-9-]+)', 'film_id'));
    }
}
