<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Controllers;

use Mockery;
use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventsPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

use function Brain\Monkey\Actions\expectAdded as expectActionAdded;
use function Brain\Monkey\Filters\expectAdded as expectFilterAdded;
use function Brain\Monkey\Functions\when;

class EventsPageControllerTest extends ControllerTestCase
{
    public function testLoadsThePluginTemplateOnItsOwnRoute(): void
    {
        $this->wp->matched_rule = '^cinema/?$';
        $this->queryVar('cinema_page', 'true');
        $this->expectPluginTemplate('template-ingresso-events.php');

        self::assertSame(self::PLUGIN_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
    }

    public function testRegistersTheQueryHooks(): void
    {
        expectFilterAdded('template_include')->once();
        expectActionAdded('parse_query')->once();
        expectFilterAdded('posts_pre_query')->once()->with(Mockery::type('Closure'), 10, 2);
        expectFilterAdded('pre_handle_404')->once();
        expectFilterAdded('index_template_hierarchy')->once();

        $this->controller()->register();
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
    }

    public function testOnABlockThemeWordPressBlockTemplateIsKept(): void
    {
        // ING-21: the PHP template's get_header() has no header.php on a block theme.
        $this->wp->matched_rule = '^cinema/?$';
        $this->queryVar('cinema_page', 'true');
        when('wp_is_block_theme')->justReturn(true);
        $this->templateLoader->expects(self::never())->method('loadTemplate');

        self::assertSame('/wp-includes/template-canvas.php', $this->controller()->handleTemplate('/wp-includes/template-canvas.php'));
    }

    public function testThePluginsBlockTemplateComesFirstOnItsRoute(): void
    {
        $this->wp->matched_rule = '^cinema/?$';
        when('wp_is_block_theme')->justReturn(true);

        self::assertSame(['wp-ingresso-cinema.php', 'index.php'], $this->controller()->preferBlockTemplate(['index.php']));
    }

    public function testClassicThemesKeepTheirHierarchy(): void
    {
        // Including classic themes with block-templates support.
        $this->wp->matched_rule = '^cinema/?$';

        self::assertSame(['index.php'], $this->controller()->preferBlockTemplate(['index.php']));
    }

    public function testTheHierarchyOfOtherRoutesIsUntouched(): void
    {
        when('wp_is_block_theme')->justReturn(true);
        $this->wp->matched_rule = '([^/]+)(?:/([0-9]+))?/?$';

        self::assertSame(['index.php'], $this->controller()->preferBlockTemplate(['index.php']));
        self::assertSame('not an array', $this->controller()->preferBlockTemplate('not an array'));
    }

    public function testTheListingIsNotTheBlogIndexEither(): void
    {
        $this->wp->matched_rule = '^cinema/?$';
        $controller = $this->controller();

        $controller->markQuery($this->wpQuery);
        self::assertFalse($this->wpQuery->is_home);
        self::assertSame([], $controller->skipPostsQuery(null, $this->wpQuery));
    }

    public function testIgnoresTheQueryVarOnAnyOtherUrl(): void
    {
        // `/any-post/?cinema_page=1`
        $this->wp->matched_rule = '([^/]+)(?:/([0-9]+))?/?$';
        $this->expectThemeTemplateUntouched();

        self::assertSame(self::THEME_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
    }

    private function controller(): EventsPageController
    {
        return new EventsPageController(
            new RewriteRuleHandler(),
            new RewriteRule('cinema', 'cinema_page', 'true'),
            $this->templateLoader
        );
    }
}
