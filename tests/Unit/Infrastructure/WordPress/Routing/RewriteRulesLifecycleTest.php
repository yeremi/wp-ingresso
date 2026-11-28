<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Routing;

use Closure;
use Mockery;
use PHPUnit\Framework\TestCase;
use WP_Rewrite;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRulesLifecycle;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class RewriteRulesLifecycleTest extends TestCase
{
    private const PLUGIN_RULES = [
        '^cinema/?$' => 'index.php?cinema_page=true',
        '^cinema/([a-zA-Z0-9-]+)/?$' => 'index.php?film_id=$matches[1]',
    ];
    private const OTHER_RULE = ['^shop/?$' => 'index.php?shop=1'];

    private WP_Rewrite $wpRewrite;

    /** @var list<array<mixed>> */
    private array $calls = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Stubs/WP_Rewrite.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        $this->calls = [];
        $this->wpRewrite = new WP_Rewrite();
        $this->wpRewrite->extra_rules_top = self::PLUGIN_RULES + self::OTHER_RULE;
        $GLOBALS['wp_rewrite'] = $this->wpRewrite;
        // What RewriteRuleHandler::addRewriteRules() does on init.
        RewriteRulesLifecycle::rememberAddedRules(self::PLUGIN_RULES);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wp_rewrite']);
        RewriteRulesLifecycle::rememberAddedRules([]);
        // Count the Brain Monkey (Mockery) expectations as assertions.
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testDeactivationRebuildsTheRulesWithoutThePluginsOwn(): void
    {
        when('is_multisite')->justReturn(false);
        expect('flush_rewrite_rules')->once()->with(false)->andReturnUsing(function (): void {
            // A later flush in the same request (e.g. another plugin) must not see them either.
            self::assertSame(self::OTHER_RULE, $this->wpRewrite->extra_rules_top);
        });

        RewriteRulesLifecycle::deactivate();
    }

    public function testDeactivationWithoutAddedRulesStillFlushes(): void
    {
        // The plugin failed to boot, so init never added its rules in this request.
        RewriteRulesLifecycle::rememberAddedRules([]);
        when('is_multisite')->justReturn(false);
        expect('flush_rewrite_rules')->once()->with(false);

        RewriteRulesLifecycle::deactivate();

        self::assertSame(self::PLUGIN_RULES + self::OTHER_RULE, $this->wpRewrite->extra_rules_top);
    }

    public function testNetworkWideFlagOnASingleSiteOnlyTouchesThatSite(): void
    {
        when('is_multisite')->justReturn(false);
        expect('flush_rewrite_rules')->once();
        expect('get_sites')->never();

        RewriteRulesLifecycle::deactivate(true);
    }

    public function testNetworkDeactivationForgetsTheRulesOfTheOtherSitesOfThisNetwork(): void
    {
        when('is_multisite')->justReturn(true);
        when('wp_is_large_network')->justReturn(false);
        when('get_current_blog_id')->justReturn(1);
        when('get_current_network_id')->justReturn(7);
        expect('get_sites')->once()
            ->with(['fields' => 'ids', 'number' => 0, 'network_id' => 7])
            ->andReturn([1, 2]);
        foreach (['flush_rewrite_rules', 'switch_to_blog', 'delete_option', 'restore_current_blog'] as $function) {
            when($function)->alias($this->record($function));
        }

        RewriteRulesLifecycle::deactivate(true);

        self::assertSame(
            [
                ['flush_rewrite_rules', false],
                ['switch_to_blog', 2],
                ['delete_option', 'rewrite_rules'],
                ['restore_current_blog'],
            ],
            $this->calls
        );
    }

    public function testLargeNetworksAreNotLooped(): void
    {
        when('flush_rewrite_rules')->justReturn(null);
        when('is_multisite')->justReturn(true);
        when('wp_is_large_network')->justReturn(true);
        expect('get_sites')->never();

        RewriteRulesLifecycle::deactivate(true);
    }

    private function record(string $function): Closure
    {
        return function (mixed ...$args) use ($function): void {
            $this->calls[] = [$function, ...$args];
        };
    }
}
