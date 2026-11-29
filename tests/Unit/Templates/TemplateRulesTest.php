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
     * @dataProvider provideTemplates
     */
    public function testLinksThatOpenANewTabSaySo(string $file): void
    {
        // ING-49: each target="_blank" link carries Helper::newTabNotice() (text or alt) before its
        // </a>. Searched from each target="_blank": a regex over the tag stops at the ">" that
        // closes a PHP block printing the href.
        self::assertSame([], self::linksWithoutNewTabNotice((string) file_get_contents($file)), basename($file));
    }

    public function testTheNewTabRuleFindsLinksWhoseTargetComesAfterPhp(): void
    {
        $source = '<a href="<?php echo esc_url($u); ?>" target="_blank">Buy</a>'
            . '<a target="_blank" href="x">Ok<?php echo esc_html(Helper::newTabNotice()); ?></a>';

        self::assertCount(1, self::linksWithoutNewTabNotice($source));
    }

    /**
     * @return list<int> Offsets of the target="_blank" attributes whose link lacks the notice.
     */
    private static function linksWithoutNewTabNotice(string $source): array
    {
        $missing = [];
        $offset = 0;
        while (($position = strpos($source, 'target="_blank"', $offset)) !== false) {
            $end = strpos($source, '</a>', $position);
            $link = substr($source, $position, $end === false ? null : $end - $position);
            if (!str_contains($link, 'Helper::newTabNotice()')) {
                $missing[] = $position;
            }
            $offset = $position + 1;
        }

        return $missing;
    }

    /**
     * @dataProvider provideTemplates
     */
    public function testHeadingsAreNotSkippedToH5OrH6(string $file): void
    {
        // ING-24: the parts use h2 (sections) and the film title's level + 1; nothing deeper.
        self::assertDoesNotMatchRegularExpression('#<h[56]\b#', (string) file_get_contents($file), basename($file));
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
