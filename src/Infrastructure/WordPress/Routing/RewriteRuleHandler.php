<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Routing;

class RewriteRuleHandler
{
    private const FLUSH_THROTTLE = 'wp_ingresso_rewrite_flush';
    private const FLUSH_THROTTLE_SECONDS = 600;

    /**
     * @var RewriteRule[]
     */
    private array $rules = [];

    private bool $initialized = false;

    public function registerRule(RewriteRule $rewriteRule): RewriteRuleHandler
    {
        $this->rules[] = $rewriteRule;
        return $this;
    }

    /**
     * Hooks the registered rules into WordPress. Rules are read on `init`, so rules
     * registered after this call are included; repeated calls are ignored.
     */
    public function init(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->initialized = true;
        add_action('init', $this->addRewriteRules(...));
        add_filter('query_vars', $this->addQueryVars(...));
    }

    /**
     * Add rewrite rules for all registered routes, and flush when the rules WordPress
     * stored don't contain them (see {@see RewriteRulesLifecycle}).
     */
    public function addRewriteRules(): void
    {
        $rules = [];
        foreach ($this->rules as $rule) {
            add_rewrite_rule($rule->getRegex(), $rule->getQuery(), 'top');
            $rules[$rule->getRegex()] = $rule->getQuery();
        }

        RewriteRulesLifecycle::rememberAddedRules($rules);

        // The throttle stops a flush on every request when the stored rules can never contain
        // ours, e.g. another plugin registers the same regex with another target.
        if (!$this->storedRulesLack($rules) || get_transient(self::FLUSH_THROTTLE) !== false) {
            return;
        }

        set_transient(self::FLUSH_THROTTLE, 1, self::FLUSH_THROTTLE_SECONDS);
        // Before `wp_loaded`, WordPress defers the flush until every plugin has added its rules.
        flush_rewrite_rules(false);
    }

    /**
     * @param array<string, string> $rules
     */
    private function storedRulesLack(array $rules): bool
    {
        // Plain permalinks store no rules; an empty value is rebuilt by WordPress itself.
        $storedRules = get_option('rewrite_rules');
        if (get_option('permalink_structure') === '' || !is_array($storedRules) || $storedRules === []) {
            return false;
        }

        foreach ($rules as $regex => $query) {
            if (($storedRules[$regex] ?? null) !== $query) {
                return true;
            }
        }

        return false;
    }

    /**
     * Add the query var of every registered route.
     */
    public function addQueryVars(array $vars): array
    {
        foreach ($this->rules as $rule) {
            if (!in_array($rule->getQueryVar(), $vars, true)) {
                $vars[] = $rule->getQueryVar();
            }
        }

        return $vars;
    }
}
