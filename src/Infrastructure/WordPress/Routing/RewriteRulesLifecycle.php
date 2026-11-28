<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Routing;

use WP_Rewrite;

/**
 * Keeps WordPress's stored rewrite rules in step with the plugin.
 *
 * Activation needs no hook: on every `init`, {@see RewriteRuleHandler::addRewriteRules()}
 * checks that the stored `rewrite_rules` contain the plugin's rules and flushes when they
 * don't. That covers the first request after activation, updates that change the rules,
 * and any flush elsewhere that saved the rules without the plugin's.
 *
 * This class must not depend on anything else in the plugin: the bootstrap requires
 * it directly so the deactivation hook works without Composer's autoloader.
 */
final class RewriteRulesLifecycle
{
    /** @var array<string, string> Regex => query of the rules added in this request. */
    private static array $addedRules = [];

    /**
     * @param array<string, string> $rules
     */
    public static function rememberAddedRules(array $rules): void
    {
        self::$addedRules = $rules;
    }

    /**
     * Removes the plugin's rules from this request before rebuilding, so a later
     * `flush_rewrite_rules()` (e.g. another plugin deactivated in the same bulk action)
     * can't store them again.
     */
    public static function deactivate(bool $networkWide = false): void
    {
        if (isset($GLOBALS['wp_rewrite']) && $GLOBALS['wp_rewrite'] instanceof WP_Rewrite) {
            foreach (array_keys(self::$addedRules) as $regex) {
                unset($GLOBALS['wp_rewrite']->extra_rules_top[$regex]);
            }
        }

        flush_rewrite_rules(false);

        if ($networkWide && is_multisite() && !wp_is_large_network()) {
            self::forgetOtherSites();
        }
    }

    /**
     * Other sites of this network rebuild their rules on their next request,
     * when the plugin no longer registers its own. Large networks are skipped:
     * their sites keep the plugin's rules until something flushes them.
     */
    private static function forgetOtherSites(): void
    {
        $currentSiteId = get_current_blog_id();
        /** @var list<int> $siteIds */
        $siteIds = get_sites([
            'fields' => 'ids',
            'number' => 0,
            'network_id' => get_current_network_id(),
        ]);

        foreach ($siteIds as $siteId) {
            if ($siteId === $currentSiteId) {
                continue;
            }

            switch_to_blog($siteId);
            delete_option('rewrite_rules');
            restore_current_blog();
        }
    }
}
