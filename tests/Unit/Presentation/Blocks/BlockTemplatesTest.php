<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Blocks;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Presentation\Blocks\BlocksRegistration;
use Yeremi\Ingresso\Presentation\Blocks\BlockTemplates;

use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * @covers \Yeremi\Ingresso\Presentation\Blocks\BlockTemplates
 */
class BlockTemplatesTest extends TestCase
{
    /** @var array<string, array{title: string, description: string, content: string}> */
    private array $templates = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubTranslationFunctions();
        $this->templates = [];
        when('register_block_template')->alias(function (string $name, array $args): void {
            $this->templates[$name] = $args;
        });
        (new BlockTemplates())->registerTemplates();
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testRegistersTheCinemaAndFilmTemplates(): void
    {
        self::assertSame(['wp-ingresso//wp-ingresso-cinema', 'wp-ingresso//wp-ingresso-film'], array_keys($this->templates));
    }

    /**
     * @dataProvider provideTemplates
     */
    public function testEachTemplateKeepsTheThemesHeaderAndFooter(string $name): void
    {
        $content = $this->templates[$name]['content'];

        self::assertStringStartsWith('<!-- wp:template-part {"slug":"header"', $content);
        self::assertStringContainsString('<!-- wp:template-part {"slug":"footer"', $content);
        self::assertStringContainsString('<main', $content);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTemplates(): iterable
    {
        yield 'cinema' => ['wp-ingresso//wp-ingresso-cinema'];
        yield 'film' => ['wp-ingresso//wp-ingresso-film'];
    }

    public function testTheTemplatesOnlyUseThePluginsRegisteredBlocks(): void
    {
        $names = array_map(static fn (string $folder): string => 'ingresso/' . $folder, array_keys(BlocksRegistration::BLOCKS));
        foreach ($this->templates as $template) {
            preg_match_all('#<!-- wp:(ingresso/[a-z-]+)#', $template['content'], $used);
            self::assertNotEmpty($used[1]);
            self::assertSame([], array_diff($used[1], $names));
        }
    }

    public function testOnlyOneBlockPerTemplateShowsTheEmptyState(): void
    {
        // When the API fails, the page shows one notice, not one per block.
        foreach ($this->templates as $template) {
            preg_match_all('#<!-- wp:ingresso/[a-z-]+ ?(.*?) ?/-->#', $template['content'], $blocks);
            $shown = array_filter($blocks[1], static function (string $json): bool {
                /** @var array{hideWhenEmpty?: bool} $attributes */
                $attributes = $json === '' ? [] : (array) json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                return ($attributes['hideWhenEmpty'] ?? false) !== true;
            });
            self::assertCount(1, $shown);
        }
    }

    public function testEachTemplateHasOneH1(): void
    {
        // ING-24: the Cinema template's heading; the film title in the film template.
        self::assertSame(1, substr_count($this->templates['wp-ingresso//wp-ingresso-cinema']['content'], '<h1'));
        self::assertStringContainsString('"headingLevel":1', $this->templates['wp-ingresso//wp-ingresso-film']['content']);
    }

    public function testTheCinemaTemplateShowsAllNowPlayingFilms(): void
    {
        // Count 0 is all, as the classic /cinema page.
        self::assertStringContainsString('wp:ingresso/now-playing {"count":0', $this->templates['wp-ingresso//wp-ingresso-cinema']['content']);
    }
}
