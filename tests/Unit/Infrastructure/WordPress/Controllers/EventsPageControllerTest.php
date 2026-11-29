<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Controllers;

use Mockery;
use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventsPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

use function Brain\Monkey\Actions\expectAdded as expectActionAdded;
use function Brain\Monkey\Filters\expectAdded as expectFilterAdded;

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

        $this->controller()->register();
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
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
