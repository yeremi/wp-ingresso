<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Infrastructure\Logging;

use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Infrastructure\Logging\ErrorLogLogger;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class ErrorLogLoggerTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $transients = [];

    /** @var array<string, int> */
    private array $expirations = [];

    private string $originalErrorLog = '';

    private string $logFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        $this->transients = [];
        $this->expirations = [];
        when('get_transient')->alias(fn (string $key): mixed => $this->transients[$key] ?? false);
        when('set_transient')->alias(function (string $key, mixed $value, int $expiration): bool {
            $this->transients[$key] = $value;
            $this->expirations[$key] = $expiration;
            return true;
        });
        when('wp_json_encode')->alias(static fn (mixed $data, int $flags = 0): string|false => json_encode($data, $flags));

        $logFile = tempnam(sys_get_temp_dir(), 'wp-ingresso-log');
        self::assertIsString($logFile);
        $this->logFile = $logFile;
        $this->originalErrorLog = (string) ini_get('error_log');
        ini_set('error_log', $this->logFile);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->originalErrorLog);
        is_file($this->logFile) && unlink($this->logFile);
        tearDown();
        parent::tearDown();
    }

    public function testWritesOneLineWithTheContext(): void
    {
        (new ErrorLogLogger())->error("Request\nfailed.", ['endpoint' => '/events/1', 'status' => 503]);

        $log = trim((string) file_get_contents($this->logFile));
        self::assertStringEndsWith('[wp-ingresso] Request failed. {"endpoint":"/events/1","status":503}', $log);
        self::assertSame(0, substr_count($log, "\n"));
    }

    public function testTheSameMessageIsWrittenOncePerThrottleWindow(): void
    {
        $logger = new ErrorLogLogger();
        $logger->error('Request failed.', ['endpoint' => '/events/1']);
        $logger->error('Request failed.', ['endpoint' => '/events/2']);
        $logger->error('Mapping failed.');

        $log = (string) file_get_contents($this->logFile);
        self::assertSame(1, substr_count($log, 'Request failed.'));
        self::assertSame(1, substr_count($log, 'Mapping failed.'));
    }

    public function testTheThrottleLastsTenMinutesPerPhpSapi(): void
    {
        (new ErrorLogLogger())->error('Request failed.');

        self::assertSame(['wp_ingresso_log_' . md5(PHP_SAPI . 'Request failed.') => 600], $this->expirations);
    }
}
