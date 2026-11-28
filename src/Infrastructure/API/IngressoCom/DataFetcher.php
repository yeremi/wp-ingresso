<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API\IngressoCom;

use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;

class DataFetcher
{
    private const API_BASE_URL = 'https://api-content.ingresso.com/v0';

    /** Seconds (WordPress's default). Pages wait for the API before rendering. */
    private const TIMEOUT = 5;

    /** Bytes. The largest list responses are far below this. */
    private const MAX_RESPONSE_SIZE = 5 * 1024 * 1024;

    /** Bytes of a body kept for the log (e.g. a problem-details traceId, or a WAF page). */
    private const DETAIL_LENGTH = 300;

    public function fetchData(string $token, string $queryParams): ApiResponse
    {
        $args = [
            'timeout' => self::TIMEOUT,
            'sslverify' => true,
            'limit_response_size' => self::MAX_RESPONSE_SIZE,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ];

        if ($token !== '' && $token !== '0') {
            $args['headers']['Authorization'] = 'Bearer ' . $token;
        }

        $response = wp_safe_remote_get(self::API_BASE_URL . $queryParams, $args);

        if (is_wp_error($response)) {
            return ApiResponse::failure(ApiFailure::Transport, 0, $response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        if ($status < 200 || $status > 299) {
            return ApiResponse::failure(ApiFailure::fromStatus($status), $status, $this->excerpt($body));
        }

        if (trim($body) === '') {
            return ApiResponse::failure(ApiFailure::Empty, $status);
        }

        // Only a JSON object or array is data; a scalar, `null` or invalid JSON is not.
        $data = json_decode($body, true);
        if (!is_array($data)) {
            $reason = json_last_error() !== JSON_ERROR_NONE
                ? json_last_error_msg()
                : 'Received ' . get_debug_type($data);

            $excerpt = $this->excerpt($body);

            return ApiResponse::failure(
                ApiFailure::InvalidBody,
                $status,
                $excerpt === '' ? $reason : $reason . ': ' . $excerpt
            );
        }

        return ApiResponse::success($data, $status);
    }

    /**
     * The start of a body for the log: cut by bytes before anything else (bodies can be
     * megabytes, or not UTF-8), invalid UTF-8 stripped, on one line.
     */
    private function excerpt(string $body): string
    {
        $excerpt = wp_check_invalid_utf8(substr($body, 0, self::DETAIL_LENGTH), true);

        return trim((string) preg_replace('/\s+/', ' ', $excerpt));
    }
}
