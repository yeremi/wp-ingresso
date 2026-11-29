<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\WordPress\Controllers;

use WP_Query;
use PHPUnit\Framework\MockObject\MockObject;
use Yeremi\Ingresso\Application\UseCases\FetchEventsUseCase;
use Yeremi\Ingresso\Infrastructure\WordPress\Controllers\EventPageController;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;

class EventPageControllerTest extends ControllerTestCase
{
    private RewriteRule $rewriteRule;

    private FetchEventsUseCase&MockObject $fetchEvents;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rewriteRule = new RewriteRule('cinema/([a-zA-Z0-9-]+)', 'film_id');
        $this->fetchEvents = $this->createMock(FetchEventsUseCase::class);
    }

    public function testAFilmTheApiDoesntKnowIsNotFound(): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', '999999');
        $this->fetchEvents->expects(self::once())->method('isUnknown')->with('999999')->willReturn(true);
        $this->expectNotFound();

        self::assertSame(self::NOT_FOUND_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
        $this->assertNotFoundQuery();
    }

    public function testOnABlockThemeAnUnknownFilmIsStillNotFound(): void
    {
        when('wp_is_block_theme')->justReturn(true);
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', '999999');
        $this->fetchEvents->method('isUnknown')->willReturn(true);
        $this->expectNotFound();

        self::assertSame(self::NOT_FOUND_TEMPLATE, $this->controller()->handleTemplate('/wp-includes/template-canvas.php'));
    }

    public function testTheFilmBlockTemplateComesFirstOnTheFilmRoute(): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        when('wp_is_block_theme')->justReturn(true);

        self::assertSame(['wp-ingresso-film.php', 'index.php'], $this->controller()->preferBlockTemplate(['index.php']));
    }

    public function testAFailedLookupStillRendersThePage(): void
    {
        // isUnknown() is false when the API failed: the template shows its empty state, not a 404.
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', '24521');
        $this->fetchEvents->method('isUnknown')->willReturn(false);
        $this->expectPluginTemplate('template-ingresso-event.php');

        self::assertSame(self::PLUGIN_TEMPLATE, $this->controller()->handleTemplate(self::THEME_TEMPLATE));
    }

    public function testAnInvalidIdIsNotLookedUp(): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', '..');
        $this->fetchEvents->expects(self::never())->method('isUnknown');
        $this->expectNotFound();

        $this->controller()->handleTemplate(self::THEME_TEMPLATE);
    }

    public function testOnItsOwnRouteTheMainQueryIsNotTheBlogIndexAndLoadsNoPosts(): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $controller = $this->controller();

        $controller->markQuery($this->wpQuery);
        self::assertFalse($this->wpQuery->is_home);
        self::assertSame([], $controller->skipPostsQuery(null, $this->wpQuery));
    }

    public function testAValidFilmSkipsWordPresssOwn404(): void
    {
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $this->queryVar('film_id', '24521');
        $this->fetchEvents->method('isUnknown')->willReturn(false);
        expect('status_header')->never();

        self::assertTrue($this->controller()->skipDefault404(false));
        self::assertFalse($this->wpQuery->is404);
    }

    public function testAnUnknownFilmIs404AlreadyAtHandle404SoHeadRequestsGetIt(): void
    {
        // HEAD requests exit after template_redirect, before template_include.
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        expect('get_query_var')->with('film_id')->andReturn('999999');
        $this->fetchEvents->method('isUnknown')->willReturn(true);
        expect('status_header')->once()->with(404);
        expect('nocache_headers')->once();
        $controller = $this->controller();

        self::assertTrue($controller->skipDefault404(false));
        $this->assertNotFoundQuery();

        // template_include then serves the 404 template without sending the headers again.
        self::assertSame(self::NOT_FOUND_TEMPLATE, $controller->handleTemplate(self::THEME_TEMPLATE));
    }

    public function testOtherQueriesAndRoutesAreLeftAlone(): void
    {
        $controller = $this->controller();
        $secondary = new WP_Query();
        $secondary->isMainQuery = false;

        // A secondary query on the plugin's route (e.g. a widget's recent posts).
        $this->wp->matched_rule = $this->rewriteRule->getRegex();
        $controller->markQuery($secondary);
        self::assertTrue($secondary->is_home);
        self::assertNull($controller->skipPostsQuery(null, $secondary));

        // The main query on any other route.
        $this->wp->matched_rule = '([^/]+)(?:/([0-9]+))?/?$';
        $controller->markQuery($this->wpQuery);
        self::assertTrue($this->wpQuery->is_home);
        self::assertNull($controller->skipPostsQuery(null, $this->wpQuery));
        self::assertFalse($controller->skipDefault404(false));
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
        return new EventPageController(new RewriteRuleHandler(), $this->rewriteRule, $this->templateLoader, $this->fetchEvents);
    }
}
