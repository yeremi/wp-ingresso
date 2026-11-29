<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Tailwind purges every class it doesn't find in its `content` globs, so a template outside
 * them loses its styles on the next build (the parts did, before this check).
 *
 * @coversNothing
 */
class TailwindContentTest extends TestCase
{
    public function testEveryTemplateIsScannedByTailwind(): void
    {
        $root = dirname(__DIR__, 3);
        $config = (string) file_get_contents($root . '/tailwind.config.js');
        $content = (string) preg_replace('/\A.*?content:\s*\[(.*?)\].*\z/s', '$1', $config);
        preg_match_all("#'\\./([^']+)'#", $content, $globs);
        self::assertNotEmpty($globs[1]);

        $checked = 0;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/templates', RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($root) + 1);
            self::assertTrue($this->matchesAny($relative, $globs[1]), $relative . ' is not in tailwind.config.js "content".');
            $checked++;
        }

        self::assertGreaterThan(0, $checked);
    }

    /**
     * @param list<string> $globs
     */
    private function matchesAny(string $path, array $globs): bool
    {
        foreach ($globs as $glob) {
            $regex = '#\A' . str_replace(['\*\*/', '\*'], ['(?:.*/)?', '[^/]*'], preg_quote($glob, '#')) . '\z#';
            if (preg_match($regex, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}
