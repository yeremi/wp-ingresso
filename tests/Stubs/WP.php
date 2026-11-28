<?php

// phpcs:disable

declare(strict_types=1);

if (!class_exists('WP', false)) {
    /**
     * Minimal stand-in for WordPress's WP class in unit tests.
     */
    class WP
    {
        public string $matched_rule = '';
    }
}
