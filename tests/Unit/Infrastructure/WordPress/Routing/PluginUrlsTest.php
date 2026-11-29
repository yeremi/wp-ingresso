<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Routing;

use WP_Rewrite;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\PluginUrls;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Routing\PluginUrls
 */
class PluginUrlsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        when('home_url')->alias(static fn (string $path = ''): string => 'https://site.example/' . ltrim($path, '/'));
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Stubs/WP_Rewrite.php';
    }

    public function testFilmLinksAreBuiltFromTheHomeUrl(): void
    {
        when('user_trailingslashit')->alias(static fn (string $path): string => rtrim($path, '/') . '/');

        self::assertSame('https://site.example/cinema/123/', PluginUrls::film('123'));
        self::assertSame('https://site.example/cinema/', PluginUrls::listing());
    }

    public function testPathinfoPermalinksKeepIndexPhp(): void
    {
        when('user_trailingslashit')->returnArg();
        $GLOBALS['wp_rewrite'] = new WP_Rewrite();
        $GLOBALS['wp_rewrite']->root = 'index.php/';

        self::assertSame('https://site.example/index.php/cinema/123', PluginUrls::film('123'));
        unset($GLOBALS['wp_rewrite']);
    }

    public function testFollowsAPermalinkStructureWithoutTrailingSlash(): void
    {
        when('user_trailingslashit')->returnArg();

        self::assertSame('https://site.example/cinema/123', PluginUrls::film('123'));
    }

    public function testTheIdIsEncodedAsOnePathSegment(): void
    {
        when('user_trailingslashit')->returnArg();

        self::assertSame('https://site.example/cinema/a%2F..%3Fx', PluginUrls::film('a/..?x'));
    }
}
