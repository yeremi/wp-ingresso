<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Blocks;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Presentation\Blocks\BlocksRegistration;

/**
 * The blocks WordPress loads are the built ones in assets/blocks: they must match the sources
 * in resources/blocks (run `npm run build:blocks` after changing a block).
 *
 * @coversNothing
 */
class BlockMetadataTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    /**
     * @dataProvider provideBlocks
     */
    public function testTheBuiltBlockMatchesItsSource(string $folder): void
    {
        $source = self::ROOT . '/resources/blocks/' . $folder;
        $built = self::ROOT . '/assets/blocks/' . $folder;

        self::assertJsonFileEqualsJsonFile($source . '/block.json', $built . '/block.json');
        self::assertFileExists($built . '/index.js');
        self::assertFileExists($built . '/index.asset.php');

        /** @var array<string, mixed> $metadata */
        $metadata = json_decode((string) file_get_contents($source . '/block.json'), true);
        self::assertSame('ingresso/' . $folder, $metadata['name']);
        self::assertSame('file:./index.js', $metadata['editorScript']);
        // A block.json "style" is enqueued on every front-end page (no separate block assets),
        // ignoring ingresso_enqueue_styles: render() enqueues it instead.
        self::assertArrayNotHasKey('style', $metadata);
        self::assertSame('wp-ingresso-styles', $metadata['editorStyle']);
        // The block templates hide all but one empty notice.
        self::assertSame(['type' => 'boolean', 'default' => false], $metadata['attributes']['hideWhenEmpty']);
        if (isset(BlocksRegistration::DEFAULT_COUNTS[$folder])) {
            self::assertSame(BlocksRegistration::DEFAULT_COUNTS[$folder], $metadata['attributes']['count']['default']);
            return;
        }

        if ($folder === 'no-movies') {
            return;
        }

        // Film blocks: no id means the film of the current /cinema/{id} page.
        self::assertSame(['type' => 'string', 'default' => ''], $metadata['attributes']['filmId']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBlocks(): iterable
    {
        foreach (array_keys(BlocksRegistration::BLOCKS) as $folder) {
            yield $folder => [$folder];
        }
    }

    public function testEverySourceBlockIsRegistered(): void
    {
        $folders = array_map('basename', glob(self::ROOT . '/resources/blocks/*', GLOB_ONLYDIR) ?: []);

        self::assertEqualsCanonicalizing(
            array_merge(array_keys(BlocksRegistration::BLOCKS), ['shared']),
            $folders
        );
    }
}
