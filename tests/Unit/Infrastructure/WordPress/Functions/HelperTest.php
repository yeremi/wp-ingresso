<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Functions;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper
 */
class HelperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        // esc_url_raw() as in wp-includes/formatting.php (esc_url without the display context):
        // allowed characters, %0a/%0d stripping, an http:// prefix for scheme-less URLs, and the
        // protocol check, which is skipped for URLs starting with "/".
        when('esc_url_raw')->alias(static function (string $url, array $protocols): string {
            $url = str_replace(' ', '%20', ltrim($url));
            $url = (string) preg_replace('|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $url);
            $url = str_ireplace(['%0d', '%0a', '%0D', '%0A'], '', $url);
            if ($url === '') {
                return '';
            }
            if (
                !str_contains($url, ':') && !in_array($url[0], ['/', '#', '?'], true)
                && !preg_match('/^[a-z0-9-]+?\.php/i', $url)
            ) {
                $url = 'http://' . $url;
            }
            if ($url[0] === '/') {
                return $url;
            }
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            return in_array($scheme, $protocols, true) ? $url : '';
        });
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testABackgroundImageQuotesTheUrl(): void
    {
        self::assertSame(
            'background-image: url("https://img.example/poster.jpg")',
            Helper::backgroundImageStyle('https://img.example/poster.jpg')
        );
    }

    /**
     * @dataProvider provideInjections
     */
    public function testAPosterUrlCantEndTheUrlOrTheDeclaration(string $url): void
    {
        $style = Helper::backgroundImageStyle($url);

        self::assertStringStartsWith('background-image: url("https://', $style);
        self::assertStringEndsWith('")', $style);
        // Only ", \ or a line break can close a quoted CSS string.
        $inner = substr($style, strlen('background-image: url("'), -2);
        self::assertDoesNotMatchRegularExpression('/["\\\\\s]/', $inner);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInjections(): iterable
    {
        yield 'closing paren and declaration' => ['https://img.example/a.jpg);position:fixed;inset:0;z-index:9'];
        yield 'single quote' => ["https://img.example/a.jpg');x:y"];
        yield 'double quote' => ['https://img.example/a.jpg");x:y'];
        yield 'backslash' => ['https://img.example/a.jpg\\");x:y'];
        yield 'encoded line break' => ['https://img.example/a.jpg%0a");x:y'];
    }

    public function testParenthesesAndSemicolonsInALegitimateUrlAreKept(): void
    {
        self::assertSame(
            'background-image: url("https://img.example/o\'brien(1).jpg?a=1;b=2")',
            Helper::backgroundImageStyle("https://img.example/o'brien(1).jpg?a=1;b=2")
        );
    }

    public function testRelativeAndProtocolRelativeUrlsPassAsInEscUrl(): void
    {
        self::assertSame('background-image: url("//cdn.example/a.jpg")', Helper::backgroundImageStyle('//cdn.example/a.jpg'));
        self::assertSame('background-image: url("/wp-content/a.jpg")', Helper::backgroundImageStyle('/wp-content/a.jpg'));
    }

    /**
     * @dataProvider provideUnsafeSchemes
     */
    public function testANonHttpUrlGivesNoStyle(string $url): void
    {
        self::assertSame('', Helper::backgroundImageStyle($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnsafeSchemes(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:image/svg+xml,<svg/>'];
        yield 'empty' => [''];
    }
}
