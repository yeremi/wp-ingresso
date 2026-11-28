<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

/**
 * Why a request to the Ingresso API returned no data.
 */
enum ApiFailure: string
{
    /** The resource doesn't exist (404). Not an error. */
    case NotFound = 'not found';
    /** The request was refused, e.g. 403 outside Brazil, or 400 for a bad setting. */
    case ClientError = 'client error';
    case RateLimited = 'rate limited';
    case ServerError = 'server error';
    /** Timeout, DNS or TLS failure: no HTTP response at all. */
    case Transport = 'transport error';
    /** A status that is neither 2xx nor an error, e.g. a redirect WordPress didn't follow. */
    case UnexpectedStatus = 'unexpected status';
    /** A 2xx response with an empty body, e.g. 204 No Content. */
    case Empty = 'empty body';
    /** A 2xx response whose body isn't a JSON object or array (also a body cut off by the size limit). */
    case InvalidBody = 'invalid body';

    public static function fromStatus(int $status): self
    {
        return match (true) {
            $status === 404 => self::NotFound,
            $status === 429 => self::RateLimited,
            $status >= 500 => self::ServerError,
            $status >= 400 => self::ClientError,
            default => self::UnexpectedStatus,
        };
    }
}
