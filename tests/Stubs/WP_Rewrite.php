<?php

// phpcs:disable

declare(strict_types=1);

if (!class_exists('WP_Rewrite', false)) {
    /**
     * Minimal stand-in for WordPress's WP_Rewrite class in unit tests.
     */
    class WP_Rewrite
    {
        /** @var array<string, string> */
        public array $extra_rules_top = [];

        /** 'index.php/' with PATHINFO permalinks, '' otherwise. */
        public string $root = '';
    }
}
