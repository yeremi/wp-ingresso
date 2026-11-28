<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Controllers;

use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventsPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

class EventsPageControllerTest extends ControllerTestCase
{
    public function testLoadsThePluginTemplateOnItsOwnRoute(): void
    {
        $this->wp->matched_rule = '^cinema/?$';
        $this->queryVar('cinema_page', 'true');
        $this->expectPluginTemplate('template-ingresso-events.php');

        self::assertSame(self::PLUGIN_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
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
