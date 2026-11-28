<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Controllers;

use WP;
use WP_Query;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRule;
use Yeremi\Ingresso\Infrastructure\WordPress\Routing\RewriteRuleHandler;
use Yeremi\Ingresso\Infrastructure\WordPress\Templates\TemplateLoader;
use Yeremi\Ingresso\Presentation\Frontend\StylesRegistration;

abstract class AbstractController
{
    protected string $templateName = '';

    public function __construct(
        private readonly RewriteRuleHandler $rewriteRuleHandler,
        private readonly RewriteRule $rewriteRule,
        private readonly TemplateLoader $templateLoader,
    ) {

        $this->templateName = $this->defineTemplateName();
    }

    public function register(): void
    {
        $this->rewriteRuleHandler->registerRule($this->rewriteRule)->init();
        add_filter('template_include', $this->handleTemplate(...));
    }

    public function handleTemplate(string $template): string
    {
        // Public query vars are read from $_GET on any URL: only act on this plugin's own route.
        if (!$this->matchesOwnRule()) {
            return $template;
        }

        // $_GET overrides the value the rule captured, so it can still be empty or an array.
        $value = get_query_var($this->rewriteRule->getQueryVar());
        if (!is_string($value) || $value === '' || !$this->isValidQueryValue($value)) {
            return $this->notFound($template);
        }

        // template_include normally runs before wp_head, where the styles are enqueued.
        add_filter(StylesRegistration::FILTER_ENQUEUE, '__return_true');
        if (did_action('wp_enqueue_scripts') > 0) {
            // Something fired wp_enqueue_scripts early: enqueue now (printed in the footer).
            wp_enqueue_style(StylesRegistration::HANDLE);
        }

        $locatedTemplate = $this->templateLoader->loadTemplate($this->templateName);
        return $locatedTemplate ?: $template;
    }

    abstract protected function defineTemplateName(): string;

    /**
     * Whether the query var value is acceptable for this route. `$_GET` overrides the
     * value captured by the rewrite rule, so the rule's pattern doesn't guarantee it.
     */
    protected function isValidQueryValue(string $value): bool
    {
        return true;
    }

    private function matchesOwnRule(): bool
    {
        if (!isset($GLOBALS['wp']) || !$GLOBALS['wp'] instanceof WP) {
            return false;
        }

        return $GLOBALS['wp']->matched_rule === $this->rewriteRule->getRegex();
    }

    private function notFound(string $template): string
    {
        if (isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof WP_Query) {
            $GLOBALS['wp_query']->set_404();
            // set_404() resets the flags but keeps the posts the main query found.
            $GLOBALS['wp_query']->posts = [];
            $GLOBALS['wp_query']->post_count = 0;
        }

        status_header(404);
        nocache_headers();

        $notFoundTemplate = get_404_template();
        return $notFoundTemplate ?: $template;
    }
}
