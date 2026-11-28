<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Routing;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class RewriteRuleHandlerTest extends TestCase
{
    /** @var array<string, string> */
    private array $added = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        $this->added = [];
        when('add_rewrite_rule')->alias(function (string $regex, string $query): void {
            $this->added[$regex] = $query;
        });
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testAddsEveryRuleWhicheverIsRegisteredFirst(): void
    {
        $handler = (new RewriteRuleHandler())
            ->registerRule(new RewriteRule('cinema', 'cinema_page'))
            ->registerRule(new RewriteRule('cinema/([a-zA-Z0-9-]+)', 'film_id'));

        $handler->addRewriteRules();

        self::assertSame(
            [
                '^cinema/?$' => 'index.php?cinema_page=true',
                '^cinema/([a-zA-Z0-9-]+)/?$' => 'index.php?film_id=$matches[1]',
            ],
            $this->added
        );
    }
}
