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

        /** True like a query that matched nothing else (WP_Query::parse_query's fallback). */
        public bool $is_home = true;

        public int $found_posts = 0;

        public int $max_num_pages = 0;

        public bool $isMainQuery = true;

        public function is_main_query(): bool
        {
            return $this->isMainQuery;
        }

        public function set_404(): void
        {
            $this->is404 = true;
        }
    }
}
