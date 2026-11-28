<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Routing;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RouteParameter;

class RouteParameterTest extends TestCase
{
    /**
     * @dataProvider validIds
     */
    public function testAcceptsIdsTheRewriteRuleAccepts(string $value): void
    {
        self::assertTrue(RouteParameter::isValidId($value));
    }

    /**
     * @dataProvider invalidIds
     */
    public function testRejectsValuesThatCouldChangeTheApiPath(mixed $value): void
    {
        self::assertFalse(RouteParameter::isValidId($value));
    }

    public static function validIds(): array
    {
        return [
            'numeric' => ['24521'],
            'slug' => ['some-movie-2'],
        ];
    }

    public static function invalidIds(): array
    {
        return [
            'empty' => [''],
            'dot segment' => ['.'],
            'parent segment' => ['..'],
            'path' => ['../templates/soon/1'],
            'placeholder' => ['{partnership}'],
            'encoded' => ['%2F'],
            'query' => ['1?x=1'],
            'trailing newline' => ["1\n"],
            'non-ascii' => ['São'],
            'array' => [['1']],
            'int' => [1],
        ];
    }
}
