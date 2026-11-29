<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Admin;

use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Domain\Entity\SettingsEntity;
use Yeremi\Ingresso\Presentation\Admin\SettingsManagerManager;
use Yeremi\Ingresso\Presentation\Admin\SettingsPage;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\stubEscapeFunctions;
use function Brain\Monkey\Functions\stubTranslationFunctions;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * Renders src/Presentation/Admin/Templates/admin-settings-template.php.
 *
 * @coversNothing
 */
class SettingsTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        stubEscapeFunctions();
        stubTranslationFunctions();
        when('admin_url')->returnArg();
        when('submit_button')->justReturn(null);
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testTheSettingsFormPostsToTheSettingsApiWithOneNonce(): void
    {
        // settings_fields() prints the group's nonce; the page must not add a second _wpnonce.
        expect('settings_fields')->once()->with(SettingsPage::GROUP)->andReturnUsing(static function (): void {
            echo '<input type="hidden" name="_wpnonce" value="n"/>';
        });
        expect('wp_nonce_field')->once()->with(SettingsPage::CLEAR_CACHE_ACTION, SettingsPage::CLEAR_CACHE_NONCE);

        $html = $this->render();

        self::assertMatchesRegularExpression('#action="[^"]*/?options\.php"#', $html);
        self::assertStringContainsString('name="wp_ingresso_settings[cityId]"', $html);
        self::assertStringContainsString('name="wp_ingresso_settings[partnership]"', $html);
        self::assertStringContainsString('value="a&amp;b"', $html);
        self::assertSame(1, substr_count($html, 'name="_wpnonce"'));
        self::assertMatchesRegularExpression('#action="[^"]*admin-post\.php"#', $html);
        self::assertStringContainsString('name="action" value="wp_ingresso_clear_cache"', $html);
    }

    private function render(): string
    {
        $settings = SettingsEntity::loadFromOptions(['cityId' => '1', 'partnership' => 'a&b']);
        $optionName = SettingsManagerManager::OPTION;

        ob_start();
        include dirname(__DIR__, 4) . '/src/Presentation/Admin/Templates/admin-settings-template.php';
        return (string) ob_get_clean();
    }
}
