<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

/**
 * The JSON shape a caller expects. A cacheable request names it, so a 2xx body of the
 * wrong shape (e.g. an error object where a list is expected) is never cached.
 */
enum ApiShape
{
    case List;
    case Object;

    /**
     * @param array<array-key, mixed> $data
     */
    public function matches(array $data): bool
    {
        // An empty body ([] or {}) fits both: it decodes to [].
        return $data === [] || array_is_list($data) === ($this === self::List);
    }
}
