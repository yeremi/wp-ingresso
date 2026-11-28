<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

interface DataHandlerInterface
{
    /**
     * Requests the endpoint. Never throws; callers decide what a failure means and log it.
     *
     * @param ApiShape|null $cacheAs The expected shape when the endpoint is built from the
     *                              plugin's settings only and may be cached; null otherwise.
     *                              Endpoints with visitor input (ids from the URL) must not
     *                              be cached: visitors could fill the cache with arbitrary ids.
     */
    public function send(string $endpoint, ?ApiShape $cacheAs = null): ApiResponse;
}
