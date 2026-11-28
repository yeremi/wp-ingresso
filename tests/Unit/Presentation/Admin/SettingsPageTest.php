<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Admin;

use Mockery;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Infrastructure\API\ApiCache;
use Yeremi\Ingresso\Presentation\Admin\AdminRendererInterface;
use Yeremi\Ingresso\Presentation\Admin\SettingsManagerInterface;
use Yeremi\Ingresso\Presentation\Admin\SettingsPage;
use Yeremi\Ingresso\Presentation\Admin\TemplateRendererFactory;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

class SettingsPageTest extends TestCase
{
    private ApiCache&MockObject $cache;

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
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testNamesTheIgnoredSettingsToAdministrators(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);

        $output = $this->renderNotice(['cityId' => ['1'], 'partnership' => 1.5]);

        self::assertStringContainsString('notice-warning', $output);
        self::assertStringContainsString('cityId, partnership', $output);
        self::assertStringContainsString('options-general.php?page=wp_ingresso_settings', $output);
    }

    public function testReportsAStoredOptionThatIsNotAnArray(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);

        self::assertStringContainsString('wp_ingresso_settings', $this->renderNotice('foo'));
    }

    public function testShowsNothingWhenTheSettingsAreValid(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);

        self::assertSame('', $this->renderNotice(['cityId' => '1']));
    }

    public function testShowsNothingToOtherUsers(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(false);

        self::assertSame('', $this->renderNotice(['cityId' => ['1']]));
    }

    public function testTheNoticeIsSkippedOnTheRequestThatSavesTheSettings(): void
    {
        expect('current_user_can')->with('manage_options')->andReturn(true);
        $page = $this->page(['cityId' => ['1']], [
            INPUT_SERVER => ['REQUEST_METHOD' => 'POST'],
            INPUT_GET => ['page' => 'wp_ingresso_settings'],
        ]);

        self::assertSame('', $this->capture($page->renderInvalidSettingsNotice(...)));
    }

    public function testTheClearCacheButtonClearsTheCacheAndSavesNothing(): void
    {
        expect('wp_verify_nonce')->once()->with('nonce', 'wp_ingresso_clear_cache')->andReturn(1);
        $this->cache->expects(self::once())->method('clear');
        $settingsManager = $this->createMock(SettingsManagerInterface::class);
        $settingsManager->method('getAll')->willReturn(new SettingsEntity());
        $settingsManager->expects(self::never())->method('save');
        $rendered = [];
        $renderer = $this->createMock(AdminRendererInterface::class);
        $renderer->method('render')->willReturnCallback(
            static function (string $template, array $data) use (&$rendered): void {
                $rendered = $data;
            }
        );

        $this->pageWith($settingsManager, new TemplateRendererFactory($renderer), [
            INPUT_SERVER => ['REQUEST_METHOD' => 'POST'],
            INPUT_POST => ['wp-ingresso-cache-nonce' => 'nonce', 'wp-ingresso-action' => 'clear-cache'],
        ])->renderSettingsPage();

        self::assertTrue($rendered['onCacheCleared'] ?? false);
    }

    public function testSavingTheSettingsKeepsTheCache(): void
    {
        // Cached endpoints contain the settings, so new settings already use new keys.
        $this->cache->expects(self::never())->method('clear');
        $saved = null;

        $this->postSettings(['cityId' => '1', 'theaterId' => '42', 'partnership' => 'p'], $saved, $errors);

        self::assertNotNull($saved);
    }

    public function testSavesValidPostedSettings(): void
    {
        $saved = null;
        $page = $this->postSettings(['cityId' => '1', 'theaterId' => '42', 'partnership' => 'p'], $saved, $errors);

        self::assertNotNull($saved);
        self::assertSame(['cityId' => '1', 'theaterId' => '42', 'partnership' => 'p'], $saved->toArray());
        self::assertSame([], $errors);
        unset($page);
    }

    /**
     * @dataProvider malformedPosts
     */
    public function testAMalformedPostSavesNothingAndReportsAnError(mixed $posted): void
    {
        $this->cache->expects(self::never())->method('clear');
        $saved = null;
        $this->postSettings($posted, $saved, $errors);

        self::assertNull($saved, 'The stored settings must not be overwritten.');
        self::assertSame(['The form data was invalid. Nothing was saved.'], $errors);
    }

    public static function malformedPosts(): array
    {
        return [
            'not an array' => [false],
            'array field' => [['cityId' => ['1'], 'theaterId' => '42', 'partnership' => 'p']],
            'missing field' => [['cityId' => '1', 'theaterId' => '42']],
        ];
    }

    /**
     * @param-out SettingsEntity|null $saved
     * @param-out list<string> $errors
     */
    private function postSettings(mixed $posted, ?SettingsEntity &$saved, ?array &$errors): SettingsPage
    {
        when('wp_verify_nonce')->justReturn(1);
        $renderer = $this->createMock(AdminRendererInterface::class);
        $renderer->method('render')->willReturnCallback(
            static function (string $template, array $data) use (&$errors): void {
                $errors = $data['onErrors'];
            }
        );
        $settingsManager = $this->createMock(SettingsManagerInterface::class);
        $settingsManager->method('getAll')->willReturn(new SettingsEntity());
        $settingsManager->method('save')->willReturnCallback(
            static function (SettingsEntity $entity) use (&$saved): void {
                $saved = $entity;
            }
        );

        $page = $this->pageWith($settingsManager, new TemplateRendererFactory($renderer), [
            INPUT_SERVER => ['REQUEST_METHOD' => 'POST'],
            INPUT_POST => ['_wpnonce' => 'nonce', 'wp-ingresso' => $posted],
        ]);
        $page->renderSettingsPage();

        return $page;
    }

    /**
     * @param array<int, array<string, mixed>> $request
     */
    private function page(mixed $storedOptions, array $request = []): SettingsPage
    {
        $settingsManager = $this->createMock(SettingsManagerInterface::class);
        $settingsManager->method('getAll')->willReturn(SettingsEntity::loadFromOptions($storedOptions));

        return $this->pageWith($settingsManager, $this->createMock(TemplateRendererFactory::class), $request);
    }

    /**
     * @param array<int, array<string, mixed>> $request
     */
    private function pageWith(
        SettingsManagerInterface $settingsManager,
        TemplateRendererFactory $rendererFactory,
        array $request
    ): SettingsPage {

        return new class ($rendererFactory, $settingsManager, new SettingsEntity(), $this->cache, $request) extends SettingsPage {
            /**
             * @param array<int, array<string, mixed>> $request
             */
            public function __construct(
                TemplateRendererFactory $rendererFactory,
                SettingsManagerInterface $settingsManager,
                SettingsEntity $settingsEntity,
                ApiCache $cache,
                private readonly array $request
            ) {

                parent::__construct($rendererFactory, $settingsManager, $settingsEntity, $cache);
            }

            protected function requestString(int $type, string $name): ?string
            {
                $value = $this->request[$type][$name] ?? null;
                return is_string($value) ? $value : null;
            }

            protected function requestArray(int $type, string $name): ?array
            {
                $value = $this->request[$type][$name] ?? null;
                return is_array($value) ? $value : null;
            }
        };
    }

    private function capture(callable $render): string
    {
        ob_start();
        $render();
        return (string) ob_get_clean();
    }

    private function renderNotice(mixed $storedOptions): string
    {
        $settingsManager = $this->createMock(SettingsManagerInterface::class);
        $settingsManager->method('getAll')->willReturn(
            SettingsEntity::loadFromOptions($storedOptions)
        );
        $page = new SettingsPage(
            $this->createMock(TemplateRendererFactory::class),
            $settingsManager,
            new SettingsEntity(),
            $this->cache
        );

        ob_start();
        $page->renderInvalidSettingsNotice();
        return (string) ob_get_clean();
    }
}
