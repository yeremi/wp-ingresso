<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Admin;

use RuntimeException;
use Mockery;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Infrastructure\API\ApiCache;
use Yeremi\Ingresso\Presentation\Admin\AdminRendererInterface;
use Yeremi\Ingresso\Presentation\Admin\SettingsManagerInterface;
use Yeremi\Ingresso\Presentation\Admin\SettingsManagerManager;
use Yeremi\Ingresso\Presentation\Admin\SettingsPage;
use Yeremi\Ingresso\Presentation\Admin\TemplateRendererFactory;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * @covers \Yeremi\Ingresso\Presentation\Admin\SettingsPage
 */
class SettingsPageTest extends TestCase
{
    private const STORED = ['cityId' => '1', 'theaterId' => '42', 'partnership' => 'stored'];

    private ApiCache&MockObject $cache;

    /** @var list<array{setting: string, code: string, message: string, type: string}> What add_settings_error() recorded. */
    private array $settingsErrors = [];

    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        when('admin_url')->returnArg();
        $this->cache = $this->createMock(ApiCache::class);
        when('add_action')->justReturn(true);
        when('register_deactivation_hook')->justReturn(null);
        when('plugin_dir_path')->justReturn('/plugin/');
        defined('ABSPATH') || define('ABSPATH', '/');
        // For getPluginDirPath().
        require_once __DIR__ . '/../../../../wp-ingresso.php';

        $this->settingsErrors = [];
        when('add_settings_error')->alias(function (string $setting, string $code, string $message, string $type = 'error'): void {
            $this->settingsErrors[] = ['setting' => $setting, 'code' => $code, 'message' => $message, 'type' => $type];
        });
        when('get_settings_errors')->alias(fn (string $setting = ''): array => array_values(array_filter(
            $this->settingsErrors,
            static fn (array $error): bool => $setting === '' || $error['setting'] === $setting
        )));
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testRegistersTheOptionWithTheSettingsApi(): void
    {
        expect('register_setting')->once()->with(
            SettingsPage::GROUP,
            SettingsManagerManager::OPTION,
            Mockery::on(static fn (array $args): bool => $args['type'] === 'array'
                && is_callable($args['sanitize_callback'])
                && $args['show_in_rest'] === false)
        );

        $this->page(self::STORED)->registerSetting();
    }

    public function testValidValuesAreStoredAsTypedAndTrimmed(): void
    {
        $saved = $this->page(self::STORED)->sanitize(['cityId' => ' 7 ', 'theaterId' => '', 'partnership' => 'my-partner_1']);

        self::assertSame(['cityId' => '7', 'theaterId' => '', 'partnership' => 'my-partner_1'], $saved);
        self::assertSame([], $this->settingsErrors);
    }

    /**
     * @dataProvider provideInvalidValues
     */
    public function testAnInvalidFieldKeepsItsStoredValueAndGetsAnError(string $field, mixed $value): void
    {
        $input = ['cityId' => '7', 'theaterId' => '8', 'partnership' => 'new'];
        $input[$field] = $value;

        $saved = $this->page(self::STORED)->sanitize($input);

        self::assertSame(self::STORED[$field], $saved[$field]);
        self::assertSame([$field], array_column(array_filter(
            $this->settingsErrors,
            static fn (array $error): bool => $error['type'] === 'error'
        ), 'code'));
        self::assertSame(SettingsManagerManager::OPTION, $this->settingsErrors[0]['setting']);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield 'required city empty' => ['cityId', '  '];
        yield 'required partnership missing' => ['partnership', null];
        // FILTER_SANITIZE_SPECIAL_CHARS used to store "a&#38;b", and the "#" cut the API URL.
        yield 'ampersand' => ['partnership', 'a&b'];
        yield 'path' => ['cityId', '../1'];
        yield 'array' => ['theaterId', ['8']];
        yield 'theater list with a space' => ['theaterId', '8, 9'];
    }

    public function testTheTheaterCodeMayBeACommaSeparatedList(): void
    {
        $saved = $this->page(self::STORED)->sanitize(['cityId' => '1', 'theaterId' => '8,9', 'partnership' => 'p']);

        self::assertSame('8,9', $saved['theaterId']);
        self::assertSame([], $this->settingsErrors);
    }

    public function testAPartialSaveSaysTheOtherSettingsWereSaved(): void
    {
        // options.php only says "Settings saved." when there is no error at all.
        $this->page(self::STORED)->sanitize(['cityId' => '7', 'theaterId' => '42', 'partnership' => 'a&b']);

        self::assertSame(['partnership', 'saved'], array_column($this->settingsErrors, 'code'));
        self::assertSame('success', $this->settingsErrors[1]['type']);
    }

    public function testAMalformedFormKeepsEverySetting(): void
    {
        self::assertSame(self::STORED, $this->page(self::STORED)->sanitize('oops'));
        self::assertSame(['form'], array_column($this->settingsErrors, 'code'));
    }

    /**
     * @dataProvider provideFirstPasses
     */
    public function testErrorsAreAddedOnceWhenWordPressSanitizesTwice(mixed $input, array $codes): void
    {
        // update_option() of a missing option runs add_option(), which sanitizes the first result again.
        $page = $this->page([]);
        $page->sanitize($page->sanitize($input));

        self::assertSame($codes, array_column($this->settingsErrors, 'code'));
    }

    /**
     * @return iterable<string, array{mixed, list<string>}>
     */
    public static function provideFirstPasses(): iterable
    {
        yield 'invalid field' => [['cityId' => '../1', 'partnership' => 'p'], ['cityId', 'saved']];
        // options.php passes null when the option's key is missing from the POST.
        yield 'no form data' => [null, ['form']];
    }

    public function testNamesTheIgnoredSettingsToAdministrators(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);

        $output = $this->capture($this->page(['cityId' => ['1'], 'partnership' => 1.5])->renderInvalidSettingsNotice(...));

        self::assertStringContainsString('notice-warning', $output);
        self::assertStringContainsString('cityId, partnership', $output);
        self::assertStringContainsString('options-general.php?page=wp_ingresso_settings', $output);
    }

    public function testReportsAStoredOptionThatIsNotAnArray(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);

        $output = $this->capture($this->page('foo')->renderInvalidSettingsNotice(...));

        self::assertStringContainsString('The saved WP Ingresso settings are corrupted.', $output);
        self::assertStringNotContainsString('*', $output);
    }

    public function testShowsNothingWhenTheSettingsAreValid(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);

        self::assertSame('', $this->capture($this->page(['cityId' => '1'])->renderInvalidSettingsNotice(...)));
    }

    public function testShowsNothingToOtherUsers(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(false);

        self::assertSame('', $this->capture($this->page(['cityId' => ['1']])->renderInvalidSettingsNotice(...)));
    }

    public function testClearingTheCacheChecksTheNonceClearsAndRedirects(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);
        expect('check_admin_referer')->once()->with(SettingsPage::CLEAR_CACHE_ACTION, SettingsPage::CLEAR_CACHE_NONCE);
        $transient = null;
        when('set_transient')->alias(static function (string $name, array $value) use (&$transient): bool {
            $transient = [$name, $value];
            return true;
        });
        expect('add_query_arg')->once()->with('settings-updated', 'true', 'options-general.php?page=wp_ingresso_settings')
            ->andReturn('settings-url?settings-updated=true');
        $this->cache->expects(self::once())->method('clear');

        $page = $this->page(self::STORED);
        $page->clearCache();

        // options-head.php shows the transient once, like a save's messages: no query arg to replay.
        self::assertSame('settings_errors', $transient[0] ?? null);
        self::assertSame(['cache-cleared'], array_column($transient[1], 'code'));
        self::assertSame('settings-url?settings-updated=true', $page->redirectedTo());
    }

    public function testOnlyAdministratorsCanClearTheCache(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(false);
        expect('wp_die')->once()->andThrow(new RuntimeException('died'));
        $this->cache->expects(self::never())->method('clear');

        $this->expectExceptionMessage('died');
        $this->page(self::STORED)->clearCache();
    }

    public function testThePageRendersTheForm(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);
        $rendered = [];
        $renderer = $this->createMock(AdminRendererInterface::class);
        $renderer->expects(self::once())->method('render')->willReturnCallback(
            static function (string $template, array $data) use (&$rendered): void {
                $rendered = $data;
            }
        );

        $this->page(self::STORED, new TemplateRendererFactory($renderer))->renderSettingsPage();

        self::assertSame(SettingsManagerManager::OPTION, $rendered['optionName']);
        self::assertSame(self::STORED, $rendered['settings']->toArray());
    }

    public function testThePageIsNotRenderedForOtherUsers(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(false);
        $renderer = $this->createMock(AdminRendererInterface::class);
        $renderer->expects(self::never())->method('render');

        $this->page(self::STORED, new TemplateRendererFactory($renderer))->renderSettingsPage();
    }

    private function page(mixed $storedOptions, ?TemplateRendererFactory $rendererFactory = null): SettingsPage
    {

        $settingsManager = $this->createMock(SettingsManagerInterface::class);
        $settingsManager->method('getAll')->willReturn(SettingsEntity::loadFromOptions($storedOptions));
        $rendererFactory ??= $this->createMock(TemplateRendererFactory::class);

        return new class ($rendererFactory, $settingsManager, $this->cache) extends SettingsPage {
            private ?string $redirectedTo = null;

            protected function redirect(string $url): void
            {
                $this->redirectedTo = $url;
            }

            public function redirectedTo(): ?string
            {
                return $this->redirectedTo;
            }
        };
    }

    private function capture(callable $render): string
    {
        ob_start();
        $render();
        return (string) ob_get_clean();
    }
}
