<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

/**
 * Rules the templates (and so theme overrides copied from them) must follow; see CLAUDE.md.
 *
 * @coversNothing
 */
class TemplateRulesTest extends TestCase
{
    /**
     * @dataProvider provideTemplates
     */
    public function testLinksAreNotBuiltFromTheCurrentRequest(string $file): void
    {
        // REQUEST_URI carries the trailing slash and query string into links (ING-23): use PluginUrls.
        self::assertStringNotContainsString('REQUEST_URI', (string) file_get_contents($file));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTemplates(): iterable
    {
        // Parts included: their markup used to be in the page templates.
        $files = glob(dirname(__DIR__, 3) . '/templates/{,parts/}*.php', GLOB_BRACE) ?: [];
        self::assertNotEmpty($files);
        foreach ($files as $file) {
            yield basename(dirname($file)) . '/' . basename($file) => [$file];
        }
    }
}
