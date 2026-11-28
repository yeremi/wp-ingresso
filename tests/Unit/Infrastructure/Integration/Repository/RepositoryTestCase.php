<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\Integration\Repository;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;
use Yeremi\Ingresso\Infrastructure\API\ApiShape;
use Yeremi\Ingresso\Infrastructure\API\DataHandlerInterface;
use Yeremi\Ingresso\Infrastructure\Integration\Repository\AbstractRepository;
use Yeremi\Ingresso\Tests\Doubles\RecordingLogger;
use Yeremi\Ingresso\Presentation\Admin\SettingsManagerInterface;
use Yeremi\RouteMapper\Registry\RouteRegistry;
use Yeremi\RouteMapper\Resolver\RouteResolver;
use Yeremi\SchemaMapper\Normalizer\ApiSchemaNormalizer;

/**
 * Builds repositories with the real route registry/resolver, a fake data handler
 * that records the requested endpoint, and a mocked schema normalizer.
 */
abstract class RepositoryTestCase extends TestCase
{
    protected const CITY_ID = '1';
    protected const THEATER_ID = '42';
    protected const PARTNERSHIP = 'my-partner';

    /** @var list<string> */
    protected array $requestedEndpoints = [];

    /** @var list<ApiShape|null> The shape each request may be cached as; null = not cacheable. */
    protected array $cacheableRequests = [];

    protected ApiSchemaNormalizer&MockObject $normalizer;

    /** Records what the repository logs. */
    protected RecordingLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requestedEndpoints = [];
        $this->cacheableRequests = [];
        $this->normalizer = $this->createMock(ApiSchemaNormalizer::class);
        $this->logger = new RecordingLogger();
    }

    /**
     * @template T of AbstractRepository
     *
     * @param class-string<T> $repositoryClass
     * @param array $response The decoded 2xx body returned for any endpoint.
     * @param array<string, string> $settings Overrides of the default settings.
     * @param ApiResponse|null $sendResponse The full response instead, e.g. a failure.
     *
     * @return T
     */
    protected function createRepository(
        string $repositoryClass,
        array $response,
        array $settings = [],
        ?ApiResponse $sendResponse = null,
        ?ApiSchemaNormalizer $normalizer = null
    ): AbstractRepository {

        // A non-empty response is a 2xx with that body; [] is a 2xx with no data.
        $sendResponse ??= ApiResponse::success($response, 200);
        $dataHandler = new class ($response, $sendResponse, $this->requestedEndpoints, $this->cacheableRequests) implements DataHandlerInterface {
            /**
             * @param list<string> $endpoints
             */
            public function __construct(
                private readonly array $response,
                private readonly ApiResponse $sendResponse,
                private array &$endpoints,
                private array &$cacheable
            ) {
            }

            public function send(string $endpoint, ?ApiShape $cacheAs = null): ApiResponse
            {
                $this->endpoints[] = $endpoint;
                $this->cacheable[] = $cacheAs;
                return $this->sendResponse;
            }
        };

        $settingsManager = $this->createMock(SettingsManagerInterface::class);
        $settingsManager->method('getAll')->willReturn(
            SettingsEntity::loadFromOptions($settings + [
                'cityId' => self::CITY_ID,
                'theaterId' => self::THEATER_ID,
                'partnership' => self::PARTNERSHIP,
            ])
        );

        return new $repositoryClass(
            $normalizer ?? $this->normalizer,
            $dataHandler,
            $settingsManager,
            new RouteRegistry(),
            new RouteResolver(),
            $this->logger
        );
    }

    /**
     * @return list<string>
     */
    protected function loggedMessages(): array
    {
        return $this->logger->messages();
    }

    protected function assertRequestedEndpoint(string $expected): void
    {
        $this->assertSame([$expected], $this->requestedEndpoints);
    }
}
