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

    /** Whether this request already got its 404 (status, headers and query). */
    private bool $notFoundSent = false;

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
        add_action('parse_query', $this->markQuery(...));
        add_filter('posts_pre_query', $this->skipPostsQuery(...), 10, 2);
        add_filter('pre_handle_404', $this->skipDefault404(...));
        add_filter('index_template_hierarchy', $this->preferBlockTemplate(...));
    }

    /**
     * Block themes: the plugin's block template (BlockTemplates) comes first on this route.
     * The route sets no query flag, so WordPress resolves the "index" hierarchy.
     *
     * @param mixed $templates
     * @return mixed
     */
    public function preferBlockTemplate(mixed $templates): mixed
    {
        // Same condition as handleTemplate(): a classic theme with block-templates support would
        // otherwise resolve the block template too and print its viewport meta and title twice.
        if (!is_array($templates) || !wp_is_block_theme() || !$this->matchesOwnRule()) {
            return $templates;
        }

        return array_merge([$this->defineBlockTemplateSlug() . '.php'], $templates);
    }

    /**
     * The rule's target (`index.php?film_id=…`) sets no WordPress query flag, so WordPress
     * would treat the page as the blog index: themes and SEO plugins would see is_home().
     */
    public function markQuery(WP_Query $query): void
    {
        if ($query->is_main_query() && $this->matchesOwnRule()) {
            $query->is_home = false;
        }
    }

    /**
     * The plugin's pages show API data, never posts: don't query the posts table.
     */
    public function skipPostsQuery(mixed $posts, WP_Query $query): mixed
    {
        if (!$query->is_main_query() || !$this->matchesOwnRule()) {
            return $posts;
        }

        return [];
    }

    /**
     * Without posts and without is_home(), WordPress would answer 404 on its own: decide here
     * instead. This also runs for HEAD requests, which exit before template_include.
     */
    public function skipDefault404(mixed $preempt): mixed
    {
        if (!$this->matchesOwnRule()) {
            return $preempt;
        }

        if ($this->isNotFoundRequest()) {
            $this->sendNotFound();
        }

        return true;
    }

    public function handleTemplate(string $template): string
    {
        // Public query vars are read from $_GET on any URL: only act on this plugin's own route.
        if (!$this->matchesOwnRule()) {
            return $template;
        }

        if ($this->isNotFoundRequest()) {
            $this->sendNotFound();
            $notFoundTemplate = get_404_template();
            return $notFoundTemplate ?: $template;
        }

        // template_include normally runs before wp_head, where the styles are enqueued.
        add_filter(StylesRegistration::FILTER_ENQUEUE, '__return_true');
        if (did_action('wp_enqueue_scripts') > 0) {
            // Something fired wp_enqueue_scripts early: enqueue now (printed in the footer).
            wp_enqueue_style(StylesRegistration::HANDLE);
        }

        if (wp_is_block_theme()) {
            // WordPress already picked the block template (preferBlockTemplate()): the blocks
            // render inside the theme's header and footer, which the PHP templates can't.
            return $template;
        }

        $locatedTemplate = $this->templateLoader->loadTemplate($this->templateName);
        return $locatedTemplate ?: $template;
    }

    abstract protected function defineTemplateName(): string;

    /**
     * The slug of this route's block template, see BlockTemplates.
     */
    abstract protected function defineBlockTemplateSlug(): string;

    /**
     * Whether the query var value is acceptable for this route. `$_GET` overrides the
     * value captured by the rewrite rule, so the rule's pattern doesn't guarantee it.
     */
    protected function isValidQueryValue(string $value): bool
    {
        return true;
    }

    /**
     * Whether the data source answered that `$value` doesn't exist, e.g. an unknown film id.
     */
    protected function isUnknownResource(string $value): bool
    {
        return false;
    }

    private function matchesOwnRule(): bool
    {
        if (!isset($GLOBALS['wp']) || !$GLOBALS['wp'] instanceof WP) {
            return false;
        }

        return $GLOBALS['wp']->matched_rule === $this->rewriteRule->getRegex();
    }

    /**
     * An invalid query var value, or one the data source doesn't know.
     */
    private function isNotFoundRequest(): bool
    {
        // $_GET overrides the value the rule captured, so it can still be empty or an array.
        $value = get_query_var($this->rewriteRule->getQueryVar());
        if (!is_string($value) || $value === '' || !$this->isValidQueryValue($value)) {
            return true;
        }

        return $this->isUnknownResource($value);
    }

    private function sendNotFound(): void
    {
        if ($this->notFoundSent) {
            return;
        }

        $this->notFoundSent = true;
        if (isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof WP_Query) {
            $GLOBALS['wp_query']->set_404();
            // set_404() resets the flags but keeps the posts the main query found.
            $GLOBALS['wp_query']->posts = [];
            $GLOBALS['wp_query']->post_count = 0;
        }

        status_header(404);
        nocache_headers();
    }
}
