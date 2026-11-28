<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Domain\Entity;

use stdClass;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\Entity\SettingsEntity;

class SettingsEntityTest extends TestCase
{
    public function testLoadsStringSettings(): void
    {
        $stored = ['cityId' => '1', 'theaterId' => '42', 'partnership' => 'p'];
        $settings = SettingsEntity::loadFromOptions($stored);

        self::assertSame($stored, $settings->toArray());
        self::assertSame([], $settings->getInvalidOptions());
    }

    /**
     * e.g. `wp option update wp_ingresso_settings '{"cityId":1}' --format=json`
     *
     * @dataProvider integers
     */
    public function testIntegersAreReadAsStrings(int $value, string $expected): void
    {
        $settings = SettingsEntity::loadFromOptions(['cityId' => $value]);

        self::assertSame($expected, $settings->getCityId());
        self::assertSame([], $settings->getInvalidOptions());
    }

    public static function integers(): array
    {
        return [
            'positive' => [1, '1'],
            'negative' => [-1, '-1'],
            'max' => [PHP_INT_MAX, (string) PHP_INT_MAX],
        ];
    }

    public function testNullIsTreatedAsMissing(): void
    {
        $settings = SettingsEntity::loadFromOptions(['cityId' => null]);

        self::assertSame('', $settings->getCityId());
        self::assertSame([], $settings->getInvalidOptions());
    }

    /**
     * @dataProvider notAnArray
     */
    public function testAStoredOptionThatIsNotAnArrayIsReported(mixed $option): void
    {
        $settings = SettingsEntity::loadFromOptions($option);

        self::assertSame(['cityId' => '', 'theaterId' => '', 'partnership' => ''], $settings->toArray());
        self::assertSame([SettingsEntity::WHOLE_OPTION], $settings->getInvalidOptions());
    }

    public static function notAnArray(): array
    {
        return ['string' => ['foo'], 'int' => [1], 'object' => [new stdClass()]];
    }

    public function testMissingSettingsUseTheDefault(): void
    {
        $settings = SettingsEntity::loadFromOptions([]);

        self::assertSame(['cityId' => '', 'theaterId' => '', 'partnership' => ''], $settings->toArray());
        self::assertSame([], $settings->getInvalidOptions());
    }

    /**
     * @dataProvider invalidValues
     */
    public function testOtherTypesFallBackToTheDefaultAndAreReported(mixed $value): void
    {
        $settings = SettingsEntity::loadFromOptions(
            ['cityId' => $value, 'theaterId' => '42', 'partnership' => $value]
        );

        self::assertSame(
            ['cityId' => '', 'theaterId' => '42', 'partnership' => ''],
            $settings->toArray()
        );
        self::assertSame(['cityId', 'partnership'], $settings->getInvalidOptions());
    }

    public static function invalidValues(): array
    {
        return [
            'array' => [['1']],
            'float' => [1.5],
            'bool' => [true],
            'object' => [new stdClass()],
        ];
    }
}
