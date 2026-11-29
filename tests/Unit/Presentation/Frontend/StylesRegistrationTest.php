<?php

declare(strict_types=1);

namespace Yeremi\Ingresso\Tests\Unit\Presentation\Frontend;

use Mockery;
use PHPUnit\Framework\TestCase;
use Yeremi\Ingresso\Presentation\Frontend\StylesRegistration;

use function Brain\Monkey\Filters\expectApplied;
use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The stylesheet is only loaded where the plugin renders (ING-36).
 */
class StylesRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        when('add_action')->justReturn(true);
        when('register_deactivation_hook')->justReturn(null);
        when('plugin_dir_url')->justReturn('https://example.test/wp-content/plugins/wp-ingresso/');
        when('get_file_data')->justReturn(['Version' => '0.1.0']);
        when('wp_get_environment_type')->justReturn('production');
        defined('ABSPATH') || define('ABSPATH', '/');
        // For getPluginDirUrl() and getPluginVersion().
        require_once __DIR__ . '/../../../../wp-ingresso.php';
    }

    protected function tearDown(): void
    {
        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
        tearDown();
        parent::tearDown();
    }

    public function testRegistersTheStylesheetOnInitForTheBlocks(): void
    {
        // block.json "style": "wp-ingresso-styles" needs the handle registered, in the editor too.
        expect('wp_register_style')->once()->with(
            'wp-ingresso-styles',
            'https://example.test/wp-content/plugins/wp-ingresso/assets/css/wp-ingresso-styles.min.css',
            [],
            '0.1.0'
        );
        expect('wp_enqueue_style')->never();

        (new StylesRegistration())->registerStyles();
    }

    public function testDoesNotEnqueueOnOtherPages(): void
    {
        expectApplied(StylesRegistration::FILTER_ENQUEUE)->once()->with(false);
        expect('wp_enqueue_style')->never();

        (new StylesRegistration())->loadWPIngressoStyles();
    }

    public function testEnqueuesWhenAPluginPageOrTheThemeAsksForIt(): void
    {
        expectApplied(StylesRegistration::FILTER_ENQUEUE)->once()->andReturn(true);
        expect('wp_enqueue_style')->once()->with('wp-ingresso-styles');

        (new StylesRegistration())->loadWPIngressoStyles();
    }
}
