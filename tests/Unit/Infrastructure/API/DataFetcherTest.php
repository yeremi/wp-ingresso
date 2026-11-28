<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\API;

use Mockery;
use PHPUnit\Framework\TestCase;
use WP_Error;
use Yeremi\Ingresso\Infrastructure\API\ApiFailure;
use Yeremi\Ingresso\Infrastructure\API\IngressoCom\DataFetcher;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class DataFetcherTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Stubs/WP_Error.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        when('is_wp_error')->alias(static fn (mixed $value): bool => $value instanceof WP_Error);
        // WordPress strips invalid UTF-8 (wp_check_invalid_utf8($text, true)).
        when('wp_check_invalid_utf8')->alias(static fn (string $text): string => (string) iconv('UTF-8', 'UTF-8//IGNORE', $text));
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testSendsRequestOptionsAsOptionsWithATimeout(): void
    {
        expect('wp_safe_remote_get')->once()->with(
            'https://api-content.ingresso.com/v0/events/1',
            Mockery::on(static fn (array $args): bool => $args['timeout'] === 5
                && $args['sslverify'] === true
                && $args['limit_response_size'] === 5 * 1024 * 1024
                && $args['headers'] === ['Accept' => 'application/json'])
        )->andReturn(['response' => 'stub']);
        $this->respond(200, '{"id":"1"}');

        (new DataFetcher())->fetchData('', '/events/1');
    }

    /**
     * @dataProvider successfulBodies
     */
    public function testA2xxJsonObjectOrArrayIsData(int $status, string $body, array $data): void
    {
        $this->request();
        $this->respond($status, $body);

        $response = (new DataFetcher())->fetchData('', '/x');

        self::assertTrue($response->isSuccess());
        self::assertSame($data, $response->getData());
    }

    public static function successfulBodies(): array
    {
        return [
            'object' => [200, '{"id":"1"}', ['id' => '1']],
            'list' => [200, '[{"id":"1"}]', [['id' => '1']]],
            'empty list' => [200, '[]', []],
            'empty object' => [200, '{}', []],
            'created' => [201, '{"id":"1"}', ['id' => '1']],
        ];
    }

    /**
     * @dataProvider failedResponses
     */
    public function testOtherResponsesAreTypedFailures(int $status, string $body, ApiFailure $failure): void
    {
        $this->request();
        $this->respond($status, $body);

        $response = (new DataFetcher())->fetchData('', '/x');

        self::assertFalse($response->isSuccess());
        self::assertSame($failure, $response->getFailure());
        self::assertSame([], $response->getData(), 'An error body is never data.');
        self::assertSame($status, $response->getStatus());
    }

    public static function failedResponses(): array
    {
        $error = '{"message":"Forbidden","status":403}';
        return [
            'not found' => [404, '', ApiFailure::NotFound],
            'geo-blocked' => [403, $error, ApiFailure::ClientError],
            'bad request' => [400, $error, ApiFailure::ClientError],
            'rate limited' => [429, $error, ApiFailure::RateLimited],
            'server error' => [500, $error, ApiFailure::ServerError],
            'unavailable' => [503, '', ApiFailure::ServerError],
            'redirect' => [302, '', ApiFailure::UnexpectedStatus],
            'scalar string' => [200, '"x"', ApiFailure::InvalidBody],
            'scalar true' => [200, 'true', ApiFailure::InvalidBody],
            'scalar zero' => [200, '0', ApiFailure::InvalidBody],
            'null' => [200, 'null', ApiFailure::InvalidBody],
            'invalid json' => [200, '{"id":', ApiFailure::InvalidBody],
            'empty body' => [200, '', ApiFailure::Empty],
            'whitespace body' => [200, " \n", ApiFailure::Empty],
            'no content' => [204, '', ApiFailure::Empty],
        ];
    }

    public function testATransportErrorIsATypedFailure(): void
    {
        when('wp_safe_remote_get')->justReturn(new WP_Error('http_request_failed', 'cURL error 28: timed out'));

        $response = (new DataFetcher())->fetchData('', '/x');

        self::assertSame(ApiFailure::Transport, $response->getFailure());
        self::assertSame(0, $response->getStatus());
        self::assertSame('cURL error 28: timed out', $response->getDetail());
    }

    private function request(): void
    {
        when('wp_safe_remote_get')->justReturn(['response' => 'stub']);
    }

    private function respond(int $status, string $body): void
    {
        when('wp_remote_retrieve_response_code')->justReturn($status);
        when('wp_remote_retrieve_body')->justReturn($body);
    }

    /**
     * @dataProvider details
     */
    public function testTheDetailSaysWhatWasReceived(int $status, string $body, string $detail): void
    {
        $this->request();
        $this->respond($status, $body);

        self::assertSame($detail, (new DataFetcher())->fetchData('', '/x')->getDetail());
    }

    public static function details(): array
    {
        return [
            'scalar' => [200, 'true', 'Received bool: true'],
            'invalid json' => [200, '{"id":', 'Syntax error: {"id":'],
            'html page with a 200' => [200, "<html>\n<title>Just a moment</title>", 'Syntax error: <html> <title>Just a moment</title>'],
            'not utf-8' => [500, "Erro \xE9 interno", 'Erro interno'],
            'error body, one line' => [403, "{\"title\":\"Forbidden\",\n\"traceId\":\"00-abc\"}", '{"title":"Forbidden", "traceId":"00-abc"}'],
            'long body, truncated' => [500, str_repeat('x', 400), str_repeat('x', 300)],
        ];
    }
}
