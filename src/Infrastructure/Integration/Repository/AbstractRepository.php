<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Infrastructure\Integration\Repository;

use InvalidArgumentException;
use ReflectionException;
use RuntimeException;
use TypeError;
use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\ApiResponse;
use Yeremi\Ingresso\Infrastructure\API\ApiShape;
use Yeremi\Ingresso\Infrastructure\API\DataHandlerInterface;
use Yeremi\Ingresso\Infrastructure\Logging\LoggerInterface;
use Yeremi\Ingresso\Presentation\Admin\SettingsManagerInterface;
use Yeremi\RouteMapper\Attribute\ApiRoute;
use Yeremi\RouteMapper\Registry\RouteRegistry;
use Yeremi\RouteMapper\Resolver\RouteResolver;
use Yeremi\SchemaMapper\Exceptions\InvalidMappingException;
use Yeremi\SchemaMapper\Normalizer\ApiSchemaNormalizer;

/**
 * Fetches API data and maps it onto value objects. Nothing here throws: a route that
 * can't be built, a failed request or a response that can't be mapped is logged and
 * reported as no data, so templates render their empty state.
 *
 * https://api-content.ingresso.com/swagger/index.html
 */
abstract class AbstractRepository
{
    protected SettingsEntity $settingsEntity;

    public function __construct(
        protected ApiSchemaNormalizer $apiSchemaNormalizer,
        protected DataHandlerInterface $dataHandler,
        SettingsManagerInterface $settingsManager,
        protected RouteRegistry $routeRegistry,
        protected RouteResolver $routeResolver,
        protected LoggerInterface $logger,
    ) {

        $this->settingsEntity = $settingsManager->getAll();
        $this->routeRegistry->registerRoutes($this);
    }

    /**
     * Fetches the endpoint of `$methodName` and maps the JSON object it returns.
     *
     * @template T of object
     * @param array<string, string> $parameters
     * @param class-string<T> $targetClass
     * @param bool $settingsOnly True when the endpoint is built from the plugin's settings only:
     *                           it may be cached, and a 404 points to a wrong setting, so it is
     *                           logged. False when a parameter comes from the visitor (e.g. an
     *                           event id): never cached, and a 404 just means "unknown id".
     * @return T|null
     */
    protected function fetchObject(
        string $methodName,
        array $parameters,
        string $targetClass,
        bool $settingsOnly = true
    ): ?object {

        $response = $this->fetch($methodName, $parameters, $settingsOnly, ApiShape::Object);
        if ($response === []) {
            return null;
        }

        if (array_is_list($response)) {
            $this->logger->error(
                sprintf('%s: the Ingresso API returned a list where an object was expected.', $this->name($methodName))
            );
            return null;
        }

        return $this->normalize($response, $targetClass, $methodName);
    }

    /**
     * Fetches the endpoint of `$methodName` and maps each object of the JSON array it returns.
     * Items that aren't objects or can't be mapped are skipped.
     *
     * @template T of object
     * @param array<string, string> $parameters
     * @param class-string<T> $targetClass
     * @param bool $settingsOnly See {@see self::fetchObject()}.
     * @return list<T>
     */
    protected function fetchList(
        string $methodName,
        array $parameters,
        string $targetClass,
        bool $settingsOnly = true
    ): array {

        $response = $this->fetch($methodName, $parameters, $settingsOnly, ApiShape::List);
        if ($response !== [] && !array_is_list($response)) {
            // e.g. an error object such as {"message": "…"} with a 2xx status.
            $this->logger->error(
                sprintf('%s: the Ingresso API returned an object where a list was expected.', $this->name($methodName))
            );
            return [];
        }

        $items = [];
        $skipped = 0;
        $lastError = '';
        foreach (array_keys($response) as $index) {
            if (!is_array($response[$index])) {
                $skipped++;
                continue;
            }

            try {
                $items[] = $this->map($response[$index], $targetClass);
            } catch (InvalidMappingException | ReflectionException | TypeError $error) {
                $skipped++;
                $lastError = $error->getMessage();
            }
        }

        if ($skipped > 0) {
            // One line per response, not per item.
            $this->logger->error(
                sprintf('%s: skipped list items that could not be mapped.', $this->name($methodName)),
                ['skipped' => $skipped, 'total' => count($response), 'error' => $lastError]
            );
        }

        return $items;
    }

    /**
     * The endpoint of `$methodName`, or null (logged) when it can't be built,
     * e.g. a setting that turns a path segment into ".." (route-mapper rejects it).
     *
     * @param array<string, string> $parameters
     */
    protected function route(string $methodName, array $parameters): ?string
    {
        try {
            return $this->resolveRoute($methodName, $parameters);
        } catch (InvalidArgumentException | RuntimeException $exception) {
            $this->logger->error(
                sprintf('%s: could not build the Ingresso API route.', $this->name($methodName)),
                ['error' => $exception->getMessage()]
            );
            return null;
        }
    }

    /**
     * @param array<string, string> $parameters
     * @return array<array-key, mixed>
     */
    private function fetch(string $methodName, array $parameters, bool $settingsOnly, ApiShape $shape): array
    {
        $route = $this->route($methodName, $parameters);
        if ($route === null) {
            return [];
        }

        $response = $this->dataHandler->send($route, $settingsOnly ? $shape : null);
        $failure = $response->getFailure();
        if ($failure === null) {
            return $response->getData();
        }

        // No content is a valid empty answer; a 404 matters only when settings built the route.
        if ($failure !== ApiFailure::Empty && ($failure !== ApiFailure::NotFound || $settingsOnly)) {
            $this->logRequestFailure($methodName, $route, $response);
        }

        return [];
    }

    /**
     * Logs under a message naming the method and the kind of failure, so different failures
     * aren't hidden behind one throttled message.
     */
    protected function logRequestFailure(string $methodName, string $route, ApiResponse $response): void
    {
        $failure = $response->getFailure();
        $this->logger->error(
            sprintf(
                '%s: Ingresso API request failed: %s.',
                $this->name($methodName),
                $failure === null ? 'unknown' : $failure->value
            ),
            ['endpoint' => $route, 'status' => $response->getStatus(), 'detail' => $response->getDetail()]
        );
    }

    /**
     * A stable name for log messages, e.g. "SessionsRepository::fetchOne".
     */
    private function name(string $methodName): string
    {
        return substr((string) strrchr('\\' . static::class, '\\'), 1) . '::' . $methodName;
    }

    /**
     * @param array<string, string> $parameters
     * @throws InvalidArgumentException When a parameter is missing or invalid for the route.
     * @throws RuntimeException When the method has no route.
     */
    private function resolveRoute(string $methodName, array $parameters): string
    {
        $route = $this->routeRegistry->getRoute(static::class, $methodName);
        if (!$route instanceof ApiRoute) {
            throw new RuntimeException(sprintf('Route not found for method: %s', esc_html($methodName)));
        }

        return $this->routeResolver->resolve($route, $parameters);
    }

    /**
     * Maps one decoded API object onto a value object, or logs why it can't.
     *
     * @template T of object
     * @param array<array-key, mixed> $data A JSON object decoded with `json_decode(..., true)`.
     * @param class-string<T> $targetClass
     * @return T|null
     */
    private function normalize(array $data, string $targetClass, string $methodName): ?object
    {
        try {
            return $this->map($data, $targetClass);
        } catch (InvalidMappingException | ReflectionException | TypeError $error) {
            $this->logger->error(
                sprintf('%s: could not map the Ingresso API response.', $this->name($methodName)),
                ['class' => $targetClass, 'error' => $error->getMessage()]
            );
            return null;
        }
    }

    /**
     * @template T of object
     * @param array<array-key, mixed> $data
     * @param class-string<T> $targetClass
     * @return T
     * @throws InvalidMappingException
     * @throws ReflectionException
     */
    private function map(array $data, string $targetClass): object
    {
        /** @var array<string, mixed> $data JSON objects decode to string-keyed arrays. */
        $object = $this->apiSchemaNormalizer->normalize($data, $targetClass);

        /** @var T $object */
        return $object;
    }
}
