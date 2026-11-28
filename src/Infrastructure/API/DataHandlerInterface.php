<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

interface DataHandlerInterface
{
    /**
     * Requests the endpoint. Never throws; callers decide what a failure means and log it.
     */
    public function send(string $endpoint): ApiResponse;
}
