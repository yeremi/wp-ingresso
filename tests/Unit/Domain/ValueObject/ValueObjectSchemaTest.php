<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Domain\ValueObject;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use SplFileInfo;
use Yeremi\SchemaMapper\Attributes\ApiSchema;

/**
 * Checks every `#[ApiSchema]` declaration of the value objects against its property type.
 * schema-mapper only reports a mismatch when the key has a value, so a list declared without
 * `isArray: true` maps to null in production and passes tests that don't send that key.
 *
 * House rules, stricter than the library on purpose: properties have one named type
 * (nullable is fine); `isArray: true` goes on an `array` property with a target class;
 * an object property names its target class, which must exist and fit the type.
 *
 * @coversNothing
 */
class ValueObjectSchemaTest extends TestCase
{
    /**
     * @dataProvider provideDeclarations
     */
    public function testTheDeclarationFitsThePropertyType(ReflectionProperty $property, ApiSchema $schema): void
    {
        $type = $property->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $type, 'Value objects use one named type.');
        $typeName = $type->getName();
        $target = $schema->getTargetClass();

        if ($schema->isArray()) {
            self::assertSame('array', $typeName, 'isArray: true needs an array property.');
            self::assertNotNull($target, 'isArray: true needs a target class.');
        }

        if ($target === null) {
            self::assertTrue($type->isBuiltin(), sprintf('A %s property needs a target class.', $typeName));
            return;
        }

        self::assertTrue(class_exists($target), sprintf('Target class %s does not exist.', $target));
        if (!$schema->isArray()) {
            self::assertNotSame('array', $typeName, 'A list of objects needs isArray: true.');
            self::assertTrue(is_a($target, $typeName, true), sprintf('%s is not a %s.', $target, $typeName));
        }
    }

    /**
     * Properties, not constructor parameters: the normalizer reads the attributes of properties.
     *
     * @return iterable<string, array{ReflectionProperty, ApiSchema}>
     */
    public static function provideDeclarations(): iterable
    {
        $directory = dirname(__DIR__, 4) . '/src/Domain/ValueObject';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
        $found = 0;

        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($directory) + 1, -4);
            $class = 'Yeremi\\Ingresso\\Domain\\ValueObject\\' . str_replace('/', '\\', $relative);
            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                foreach ($property->getAttributes(ApiSchema::class) as $attribute) {
                    $found++;
                    $name = sprintf('%s::$%s', $relative, $property->getName());
                    yield $name => [$property, $attribute->newInstance()];
                }
            }
        }

        self::assertGreaterThan(0, $found);
    }
}
