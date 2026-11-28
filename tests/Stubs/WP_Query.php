<?php

// phpcs:disable

declare(strict_types=1);

if (!class_exists('WP_Query', false)) {
    /**
     * Minimal stand-in for WordPress's WP_Query class in unit tests.
     */
    class WP_Query
    {
        public bool $is404 = false;

        /** @var array<mixed> */
        public array $posts = [];

        public int $post_count = 0;

        public function set_404(): void
        {
            $this->is404 = true;
        }
    }
}
