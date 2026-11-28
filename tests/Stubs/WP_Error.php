<?php

// phpcs:disable

declare(strict_types=1);

if (!class_exists('WP_Error', false)) {
    /**
     * Minimal stand-in for WordPress's WP_Error class in unit tests.
     */
    class WP_Error
    {
        public function __construct(private readonly string $code = '', private readonly string $message = '')
        {
        }

        public function get_error_message(): string
        {
            return $this->message;
        }
    }
}
