<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\API;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;
use Yeremi\Ingresso\Infrastructure\API\DataHandler;
use Yeremi\Ingresso\Infrastructure\API\IngressoCom\DataFetcher;

class DataHandlerTest extends TestCase
{
    public function testSendsWithoutATokenAndReturnsTheResponse(): void
    {
        $response = ApiResponse::failure(ApiFailure::ServerError, 500);
        $fetcher = $this->createMock(DataFetcher::class);
        $fetcher->expects(self::once())->method('fetchData')->with('', '/events/1')->willReturn($response);

        self::assertSame($response, (new DataHandler($fetcher))->send('/events/1'));
    }
}
