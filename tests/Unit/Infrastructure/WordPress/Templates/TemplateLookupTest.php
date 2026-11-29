<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Templates;

use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplateLocator;
use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplatePathResolver;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplatePathResolver
 * @covers \Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplateLocator
 */
class TemplateLookupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testOverridesAreLookedUpWithLocateTemplateWithoutLoading(): void
    {
        // The call contract: one argument, so locate_template() returns the path and loads nothing
        // (template_include includes it). Core checks the child theme, then the parent theme.
        expect('locate_template')->once()->with(['wp-ingresso/template-ingresso-event.php'])
            ->andReturn('/themes/parent/wp-ingresso/template-ingresso-event.php');

        self::assertSame(
            '/themes/parent/wp-ingresso/template-ingresso-event.php',
            (new TemplatePathResolver())->findThemeTemplate('template-ingresso-event.php')
        );
    }

    public function testNoOverrideGivesNull(): void
    {
        expect('locate_template')->once()->with(['wp-ingresso/template-ingresso-event.php'])->andReturn('');

        self::assertNull((new TemplatePathResolver())->findThemeTemplate('template-ingresso-event.php'));
    }

    public function testTheThemeOverrideWinsOverThePluginTemplate(): void
    {
        $resolver = $this->createMock(TemplatePathResolver::class);
        $resolver->method('findThemeTemplate')->willReturn('/themes/child/wp-ingresso/x.php');
        $resolver->expects(self::never())->method('getPluginTemplatePath');

        self::assertSame('/themes/child/wp-ingresso/x.php', (new TemplateLocator($resolver))->locate('x.php'));
    }

    public function testWithoutAnOverrideThePluginTemplateIsUsed(): void
    {
        $resolver = $this->createMock(TemplatePathResolver::class);
        $resolver->method('findThemeTemplate')->willReturn(null);
        $resolver->method('getPluginTemplatePath')->willReturn(__FILE__);

        self::assertSame(__FILE__, (new TemplateLocator($resolver))->locate('x.php'));
    }
}
