<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\API;

use Yeremi\Ingresso\Infrastructure\API\IngressoCom\DataFetcher;

class DataHandler implements DataHandlerInterface
{
    public function __construct(
        public DataFetcher $dataFetcher,
    ) {
    }

    public function send(string $endpoint, ?ApiShape $cacheAs = null): ApiResponse
    {
        return $this->dataFetcher->fetchData('', $endpoint);
    }
}
