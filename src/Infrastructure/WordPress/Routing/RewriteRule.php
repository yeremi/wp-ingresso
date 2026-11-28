<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\WordPress\Routing;

class RewriteRule
{
    /**
     * @param string $pattern Path regex without anchors, e.g. `cinema/([a-zA-Z0-9-]+)`.
     * @param string $queryVar Public query var the rule sets.
     * @param string $value What the rule sets the query var to. The default, the first capture
     *                      group, needs a pattern with one; pass a literal (e.g. `true`) otherwise.
     */
    public function __construct(
        private readonly string $pattern,
        private readonly string $queryVar,
        private readonly string $value = '$matches[1]',
    ) {
    }

    public function getQueryVar(): string
    {
        return $this->queryVar;
    }

    /**
     * The regex registered with `add_rewrite_rule()`.
     * WordPress reports it as `WP::$matched_rule` when the request matches.
     */
    public function getRegex(): string
    {
        return sprintf('^%s/?$', $this->pattern);
    }

    /**
     * The rewrite target registered with `add_rewrite_rule()`.
     */
    public function getQuery(): string
    {
        return sprintf('index.php?%s=%s', $this->queryVar, $this->value);
    }
}
