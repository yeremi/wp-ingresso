<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Functions;

use DateTimeZone;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;

use function Brain\Monkey\Functions\stubTranslationFunctions;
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

    /**
     * @dataProvider provideDates
     */
    public function testApiDatesKeepTheirCalendarDate(string $value, string $siteTimezone, string $expected): void
    {
        $this->siteDates($siteTimezone);

        self::assertSame($expected, Helper::getReadableDate($value));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideDates(): iterable
    {
        yield 'offset, site in Sao Paulo' => ['2026-11-29T22:00:00-03:00', 'America/Sao_Paulo', '2026-11-29'];
        // Before: strtotime() gave the UTC instant, shown as the 30th.
        yield 'offset, site in UTC' => ['2026-11-29T22:00:00-03:00', 'UTC', '2026-11-29'];
        yield 'offset, site in Tokyo' => ['2026-11-29T22:00:00-03:00', 'Asia/Tokyo', '2026-11-29'];
        yield 'no offset' => ['2026-12-04T00:00:00', 'America/Sao_Paulo', '2026-12-04'];
        yield 'date only' => ['2026-12-04', 'Europe/Berlin', '2026-12-04'];
        yield 'UTC instant' => ['2026-12-04T01:00:00Z', 'America/Sao_Paulo', '2026-12-04'];
        yield 'fraction and compact offset' => ['2026-12-04T10:00:00.000-0300', 'UTC', '2026-12-04'];
        yield 'lowercase t and z' => ['2026-12-04t10:00:00z', 'UTC', '2026-12-04'];
        yield 'no seconds' => ['2026-12-04T10:00', 'UTC', '2026-12-04'];
        // A site set to a manual offset (UTC-3): wp_timezone() is a type-1 zone.
        yield 'manual offset site' => ['2026-12-04T23:30:00', '-03:00', '2026-12-04'];
    }

    /**
     * @dataProvider provideUnreadableDates
     */
    public function testAnUnreadableDateIsEmptyNeverToday(string $value): void
    {
        // date_i18n(…, false) used to show the current date.
        $this->siteDates('America/Sao_Paulo');

        self::assertSame('', Helper::getReadableDate($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnreadableDates(): iterable
    {
        yield 'empty' => [''];
        yield 'garbage' => ['soon'];
        yield 'relative' => ['tomorrow'];
        yield 'relative after a date' => ['2026-12-04 +1 week'];
        yield 'impossible day' => ['2026-02-30'];
        yield 'impossible hour' => ['2026-12-04T25:00:00'];
        yield 'day first' => ['04/12/2026'];
        yield 'trailing newline' => ["2026-12-04\n"];
        yield 'hour 24' => ['2026-12-04T24:00:00'];
        yield 'leap second' => ['2026-12-04T23:59:60'];
        yield 'month 0' => ['2026-00-10'];
    }

    private function siteDates(string $timezone): void
    {
        when('wp_timezone')->justReturn(new DateTimeZone($timezone));
        when('get_option')->justReturn('Y-m-d');
        // wp_date() formats the timestamp in the given timezone (wp-includes/functions.php).
        when('wp_date')->alias(
            static fn (string $format, int $time, DateTimeZone $zone): string => (new DateTimeImmutable())
                ->setTimestamp($time)
                ->setTimezone($zone)
                ->format($format)
        );
    }

    public function testTheRatingBadgeHasAnAccessibleLabel(): void
    {
        stubTranslationFunctions();

        self::assertSame('Age rating: suitable for all ages', Helper::ratingLabel(0));
        self::assertSame('Age rating: not recommended for viewers under 14', Helper::ratingLabel(14));
    }

    /**
     * @dataProvider provideRatings
     */
    public function testRatingsAreParsedStrictly(string $value, ?int $expected): void
    {
        // An unknown value must not be announced as "suitable for all ages" (it was cast to 0).
        self::assertSame($expected, Helper::rating($value));
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function provideRatings(): iterable
    {
        yield 'L' => ['L', 0];
        yield 'Livre' => [' livre ', 0];
        yield 'number' => ['14', 14];
        yield 'with anos' => ['16 anos', 16];
        // Seen in real responses (2 of 76 city events).
        yield 'self-rated' => ['A12', 12];
        yield 'empty' => ['', null];
        yield 'placeholder' => ['Verifique a classificação', null];
        yield 'range' => ['14-16', null];
        yield 'negative' => ['-12', null];
    }
}
