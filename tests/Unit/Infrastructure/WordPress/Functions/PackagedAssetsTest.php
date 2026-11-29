<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Functions;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The release zip only contains package.json "files": an asset outside them 404s (ING-40).
 *
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Functions\Helper::getAsset
 */
class PackagedAssetsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../..';

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        when('add_action')->justReturn(true);
        when('register_deactivation_hook')->justReturn(null);
        defined('ABSPATH') || define('ABSPATH', '/');
        // For getPluginDirUrl().
        require_once self::ROOT . '/wp-ingresso.php';
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    /**
     * @dataProvider provideAssets
     */
    public function testEachAssetExistsAndIsShipped(string $path): void
    {
        self::assertFileExists(self::ROOT . '/' . $path);

        /** @var array{files: list<string>} $package */
        $package = json_decode((string) file_get_contents(self::ROOT . '/package.json'), true);
        $shipped = false;
        foreach ($package['files'] as $entry) {
            // "assets", "/assets", "assets/" and "assets/**" all ship assets/…
            $entry = trim((string) preg_replace('#/\*\*$#', '', $entry), '/');
            $shipped = $shipped || $path === $entry || str_starts_with($path, $entry . '/');
        }
        self::assertTrue($shipped, sprintf('%s is not in a package.json "files" entry.', $path));
        self::assertFileDoesNotExist(
            dirname(self::ROOT . '/' . $path) . '/.npmignore',
            'An .npmignore next to a runtime asset can drop it from the zip.'
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAssets(): iterable
    {
        foreach (Helper::ASSETS as $name => $path) {
            yield $name => [$path];
        }
    }

    public function testAssetUrlsHaveNoDoubleSlash(): void
    {
        when('plugin_dir_url')->justReturn('https://site.example/wp-content/plugins/wp-ingresso/');

        self::assertSame(
            'https://site.example/wp-content/plugins/wp-ingresso/assets/img/play-icon.svg',
            Helper::getAsset('play-icon')
        );
        self::assertSame('', Helper::getAsset('unknown'));
    }

    /**
     * @dataProvider provideTemplates
     */
    public function testTemplatesOnlyAskForKnownAssets(string $file): void
    {
        $source = (string) file_get_contents($file);
        preg_match_all('/Helper::getAsset\(\s*([\'"])([^\'"]+)\1\s*\)/', $source, $matches);
        // Every call must be a literal name, so the check below can't miss one.
        self::assertSame(substr_count($source, 'Helper::getAsset('), count($matches[2]), basename($file));
        foreach ($matches[2] as $name) {
            self::assertArrayHasKey($name, Helper::ASSETS, basename($file));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTemplates(): iterable
    {
        $files = glob(self::ROOT . '/templates/{,parts/}*.php', GLOB_BRACE) ?: [];
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            yield basename(dirname($file)) . '/' . basename($file) => [$file];
        }
    }
}
