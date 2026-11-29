<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Controllers;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use WP;
use WP_Query;
use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplateLoader;
use Yeremi\Ingresso\Presentation\Frontend\StylesRegistration;

use function Brain\Monkey\Filters\expectAdded;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Sets up the WordPress globals a controller reads in `template_include`.
 */
abstract class ControllerTestCase extends TestCase
{
    protected const THEME_TEMPLATE = '/theme/index.php';
    protected const PLUGIN_TEMPLATE = '/plugin/templates/plugin-template.php';
    protected const NOT_FOUND_TEMPLATE = '/theme/404.php';

    protected TemplateLoader&MockObject $templateLoader;
    protected WP $wp;
    protected WP_Query $wpQuery;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 4) . '/Stubs/WP.php';
        require_once dirname(__DIR__, 4) . '/Stubs/WP_Query.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        setUp();

        $this->templateLoader = $this->createMock(TemplateLoader::class);

        $this->wp = new WP();
        $this->wpQuery = new WP_Query();
        $this->wpQuery->posts = ['a blog post'];
        $this->wpQuery->post_count = 1;
        $GLOBALS['wp'] = $this->wp;
        $GLOBALS['wp_query'] = $this->wpQuery;

        when('get_404_template')->justReturn(self::NOT_FOUND_TEMPLATE);
        when('did_action')->justReturn(0);
        // Classic theme unless a test says otherwise.
        when('wp_is_block_theme')->justReturn(false);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wp'], $GLOBALS['wp_query']);
        tearDown();
        parent::tearDown();
    }

    protected function queryVar(string $name, mixed $value): void
    {
        expect('get_query_var')->with($name)->andReturn($value);
    }

    protected function expectPluginTemplate(string $name): void
    {
        // The plugin's pages ask for its stylesheet; other pages don't (ING-36).
        expectAdded(StylesRegistration::FILTER_ENQUEUE)->once()->with('__return_true');
        $this->templateLoader->expects(self::once())
            ->method('loadTemplate')
            ->with($name)
            ->willReturn(self::PLUGIN_TEMPLATE);
        expect('status_header')->never();
    }

    protected function expectThemeTemplateUntouched(): void
    {
        expectAdded(StylesRegistration::FILTER_ENQUEUE)->never();
        $this->templateLoader->expects(self::never())->method('loadTemplate');
        expect('status_header')->never();
    }

    protected function expectNotFound(): void
    {
        expectAdded(StylesRegistration::FILTER_ENQUEUE)->never();
        $this->templateLoader->expects(self::never())->method('loadTemplate');
        expect('status_header')->once()->with(404);
        expect('nocache_headers')->once();
    }

    protected function assertNotFoundQuery(): void
    {
        self::assertTrue($this->wpQuery->is404);
        self::assertSame([], $this->wpQuery->posts);
        self::assertSame(0, $this->wpQuery->post_count);
    }
}
