<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Bootstrap;

use DI\ContainerBuilder;
use Mockery;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionFunction;
use ReflectionProperty;
use RuntimeException;
use Throwable;
use TypeError;
use Yeremi\Ingresso\Infrastructure\DependencyInjection\ContainerManager;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;
use function Yeremi\Ingresso\boot;
use function Yeremi\Ingresso\registerHooks;

/**
 * Boot failures must be reported to administrators, never thrown (ING-11).
 */
class BootstrapTest extends TestCase
{
    private const PLUGIN_FILE = __DIR__ . '/../../../wp-ingresso.php';
    private const AUTOLOAD_FILE = __DIR__ . '/../../../vendor/autoload.php';
    private const MISSING_FILE = '/does/not/exist/autoload.php';
    private const PROBES = [ContainerManager::class, ContainerBuilder::class];

    /** @var array<string, list<callable>> */
    private array $actions = [];

    /** @var array<string, mixed> */
    private array $transients = [];

    private ?ContainerInterface $originalContainer = null;

    private string $originalEnvironment = '';

    private string $originalErrorLog = '';

    private string $logFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        $this->actions = [];
        $this->transients = [];
        when('add_action')->alias(function (string $hook, callable|string $callback): void {
            $this->actions[$hook][] = $callback;
        });
        when('get_transient')->alias(fn (string $key): mixed => $this->transients[$key] ?? false);
        when('set_transient')->alias(function (string $key, mixed $value): bool {
            $this->transients[$key] = $value;
            return true;
        });
        when('register_deactivation_hook')->justReturn(null);
        when('load_plugin_textdomain')->justReturn(true);
        when('plugin_basename')->justReturn('wp-ingresso/wp-ingresso.php');
        when('wp_get_environment_type')->justReturn('production');

        defined('ABSPATH') || define('ABSPATH', '/');
        require_once self::PLUGIN_FILE;
        // Only the first test of the process includes the file; start every test from no hooks.
        $this->actions = [];

        $this->originalContainer = $this->staticProperty('container')->getValue();
        $this->originalEnvironment = (string) $this->staticProperty('environment')->getValue();
        $this->originalErrorLog = (string) ini_get('error_log');
        $logFile = tempnam(sys_get_temp_dir(), 'wp-ingresso-log');
        self::assertIsString($logFile);
        $this->logFile = $logFile;
        ini_set('error_log', $this->logFile);
    }

    protected function tearDown(): void
    {
        $this->staticProperty('container')->setValue(null, $this->originalContainer);
        $this->staticProperty('environment')->setValue(null, $this->originalEnvironment);
        ini_set('error_log', $this->originalErrorLog);
        is_file($this->logFile) && unlink($this->logFile);
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    /**
     * `do_action('plugins_loaded')` calls its callbacks with `''`, so a parameter
     * with a default would receive `''` instead of the default.
     */
    public function testTheHookedCallbackBootsWhenWordPressPassesAnEmptyString(): void
    {
        registerHooks();
        self::assertSame(['Yeremi\Ingresso\init'], $this->actions['plugins_loaded'] ?? []);
        self::assertSame(0, (new ReflectionFunction('Yeremi\Ingresso\init'))->getNumberOfParameters());
        $this->failingContainer(new RuntimeException('reached the container'));

        // What do_action('plugins_loaded') does.
        $callback = $this->actions['plugins_loaded'][0];
        self::assertIsCallable($callback);
        $callback('');

        // The real autoload path and probe classes were used: no "dependencies missing".
        self::assertStringNotContainsString('composer install', $this->renderNotices('admin_notices', true));
        self::assertStringContainsString('reached the container', (string) file_get_contents($this->logFile));
    }

    public function testABrokenAutoloaderIsReportedInsteadOfFatal(): void
    {
        $brokenAutoloader = (string) tempnam(sys_get_temp_dir(), 'wp-ingresso-autoload');
        file_put_contents($brokenAutoloader, '<?php throw new \\Error("autoload_real.php missing");');

        try {
            boot($brokenAutoloader, self::PROBES);
        } finally {
            unlink($brokenAutoloader);
        }

        self::assertStringContainsString('(Error)', $this->renderNotices('admin_notices', true));
    }

    public function testAMissingDependencyIsReportedEvenWhenThePluginClassesAutoload(): void
    {
        boot(self::MISSING_FILE, [ContainerManager::class, 'DI\\DoesNotExist']);

        self::assertStringContainsString('composer install', $this->renderNotices('admin_notices', true));
    }

    public function testFailuresWithChangingMessagesShareOneThrottle(): void
    {
        foreach (['at 10:00:01', 'at 10:00:02'] as $time) {
            $this->failingContainer(self::errorAtTheSameLine($time));
            boot(self::AUTOLOAD_FILE, self::PROBES);
        }

        self::assertSame(1, substr_count((string) file_get_contents($this->logFile), 'Boot failed'));
    }

    private static function errorAtTheSameLine(string $message): RuntimeException
    {
        return new RuntimeException($message);
    }

    public function testMissingDependenciesAreReportedInsteadOfFatal(): void
    {
        boot(self::MISSING_FILE, ['Yeremi\Ingresso\DoesNotExist']);

        $notice = $this->renderNotices('admin_notices', canActivatePlugins: true);
        self::assertStringContainsString('WP Ingresso could not start.', $notice);
        self::assertStringContainsString('composer install', $notice);
    }

    public function testAMissingOwnAutoloaderIsFineWhenTheSitesComposerLoadsThePlugin(): void
    {
        $this->failingContainer(new RuntimeException('booted'));

        boot(self::MISSING_FILE, self::PROBES);

        // It went on booting (and reached the container) instead of reporting missing dependencies.
        self::assertStringNotContainsString('composer install', $this->renderNotices('admin_notices', true));
        self::assertStringContainsString('booted', (string) file_get_contents($this->logFile));
    }

    public function testAnErrorWhileBootingIsLoggedWithItsCauseAndReportedWithoutDetails(): void
    {
        $cause = new TypeError("setCityId(): Argument #1 must be of type string,\nint given");
        $this->failingContainer(new RuntimeException('Error while injecting dependencies', 0, $cause));

        boot(self::AUTOLOAD_FILE, self::PROBES);

        foreach (['admin_notices', 'network_admin_notices'] as $hook) {
            $notice = $this->renderNotices($hook, canActivatePlugins: true);
            self::assertStringContainsString('WP Ingresso could not start.', $notice);
            self::assertStringContainsString('(RuntimeException)', $notice);
            self::assertStringNotContainsString('setCityId', $notice, 'Details stay in the log.');
        }

        $log = (string) file_get_contents($this->logFile);
        self::assertStringContainsString('[wp-ingresso] Boot failed: RuntimeException: Error while injecting', $log);
        self::assertStringContainsString('caused by TypeError: setCityId(): Argument #1 must be of type string, int given', $log);
        self::assertSame(1, substr_count(trim($log), "\n") + 1, 'One log line per failure.');
    }

    public function testTheSameFailureIsLoggedOncePerHour(): void
    {
        $this->failingContainer(new RuntimeException('broken'));

        boot(self::AUTOLOAD_FILE, self::PROBES);
        boot(self::AUTOLOAD_FILE, self::PROBES);

        self::assertSame(1, substr_count((string) file_get_contents($this->logFile), 'broken'));
    }

    public function testTheNoticeIsOnlyShownToUsersWhoCanActivatePlugins(): void
    {
        boot(self::MISSING_FILE, ['Yeremi\Ingresso\DoesNotExist']);

        self::assertSame('', $this->renderNotices('admin_notices', canActivatePlugins: false));
    }

    private function failingContainer(Throwable $error): void
    {
        $this->staticProperty('container')->setValue(null, new class ($error) implements ContainerInterface {
            public function __construct(private readonly Throwable $error)
            {
            }

            public function get(string $id): mixed
            {
                throw $this->error;
            }

            public function has(string $id): bool
            {
                return true;
            }
        });
    }

    private function renderNotices(string $hook, bool $canActivatePlugins): string
    {
        expect('current_user_can')->with('activate_plugins')->andReturn($canActivatePlugins);
        ob_start();
        foreach ($this->actions[$hook] ?? [] as $callback) {
            $callback('');
        }

        return (string) ob_get_clean();
    }

    private function staticProperty(string $name): ReflectionProperty
    {
        return new ReflectionProperty(ContainerManager::class, $name);
    }
}
