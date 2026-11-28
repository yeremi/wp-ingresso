<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Controllers;

use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;

class EventPageControllerTest extends ControllerTestCase
{
    private RewriteRule $rewriteRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rewriteRule = new RewriteRule('cinema/([a-zA-Z0-9-]+)', 'film_id');
    }

    public function testLoadsThePluginTemplateOnItsOwnRoute(): void
    {
        $this->wp->matched_rule = '^cinema/([a-zA-Z0-9-]+)/?$';
        $this->queryVar('film_id', '24521');
        $this->expectPluginTemplate('template-ingresso-event.php');

        self::assertSame(self::PLUGIN_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
    }

    public function testEnqueuesTheStylesDirectlyWhenWpEnqueueScriptsAlreadyRan(): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', '24521');
        $this->expectPluginTemplate('template-ingresso-event.php');
        when('did_action')->justReturn(1);
        expect('wp_enqueue_style')->once()->with('wp-ingresso-styles');

        $this->controller()->handleTemplate(self::THEME_TEMPLATE);
    }

    public function testIgnoresTheQueryVarOnAnyOtherUrl(): void
    {
        // `/any-post/?film_id=24521`
        $this->wp->matched_rule = '([^/]+)(?:/([0-9]+))?/?$';
        $this->expectThemeTemplateUntouched();

        self::assertSame(self::THEME_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
        self::assertFalse($this->wpQuery->is404);
    }

    public function testIgnoresRequestsWithoutAMatchedRule(): void
    {
        unset($GLOBALS['wp']);
        $this->expectThemeTemplateUntouched();

        self::assertSame(self::THEME_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
    }

    /**
     * `/cinema/1/?film_id=…`: $_GET overrides the value the rewrite rule captured.
     *
     * @dataProvider invalidValues
     */
    public function testInvalidValueOnItsOwnRouteIsNotFound(mixed $value): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', $value);
        $this->expectNotFound();

        self::assertSame(self::NOT_FOUND_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
        $this->assertNotFoundQuery();
    }

    public static function invalidValues(): array
    {
        return [
            'parent segment' => ['..'],
            'placeholder' => ['{partnership}'],
            'empty' => [''],
            'array' => [['1']],
        ];
    }

    private function controller(): EventPageController
    {
        return new EventPageController(new RewriteRuleHandler(), $this->rewriteRule, $this->templateLoader);
    }
}
