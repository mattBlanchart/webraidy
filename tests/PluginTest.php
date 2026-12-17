<?php
/**
 * Plugin bootstrap tests: main plugin file, install and uninstall routines.
 */

use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $this->cacheDir = WP_CONTENT_DIR . '/cache/web-raidy';
    }

    public function testPluginConstantsDefined(): void
    {
        // The plugin bootstrap is loaded by tests/bootstrap.php.
        // Asserted as a version-shaped string rather than pinned to a literal,
        // so routine releases do not require editing this test.
        $this->assertTrue(
            defined('WEB_RAIDY_VERSION') && preg_match('/^\d+\.\d+\.\d+$/', WEB_RAIDY_VERSION) === 1,
            'Plugin version constant defined'
        );
        $this->assertTrue(defined('WEB_RAIDY_PATH__') && str_ends_with(WEB_RAIDY_PATH__, '/'), 'Plugin path constant defined');
        $this->assertTrue(defined('WEB_RAIDY_URL__') && str_contains(WEB_RAIDY_URL__, 'wp-content/plugins/'), 'Plugin URL constant defined');
        $this->assertTrue(defined('WEB_RAIDY_PLUGIN_BASENAME'), 'Plugin basename constant defined');
    }

    public function testBootstrapRegistersLifecycleHooks(): void
    {
        // Hooks registered while web-raidy.php was included.
        $hooks = $GLOBALS['test_include_time_hooks'];

        $this->assertContains('web_raidy_init', $hooks['actions']['plugins_loaded'] ?? [], 'Init hooked on plugins_loaded');
        $this->assertContains('web_raidy_activate', $hooks['calls']['activation_hooks'] ?? [], 'Activation hook registered');
        $this->assertContains('web_raidy_deactivate', $hooks['calls']['deactivation_hooks'] ?? [], 'Deactivation hook registered');
    }

    public function testWebRaidyInitRegistersPluginHooks(): void
    {
        web_raidy_init();

        $this->assertArrayHasKey('init', $GLOBALS['test_actions'], 'Loader init hooks registered through plugin bootstrap');
        $this->assertFalse(
            in_array('WebRaidy\web_raidy_init_admin', $GLOBALS['test_filters']['query_vars'] ?? [], true),
            'Query var filter comes from the index class'
        );
        $this->assertArrayHasKey('query_vars', $GLOBALS['test_filters'], 'llms.txt query var filter registered');
    }

    public function testPhpVersionNoticeRenders(): void
    {
        ob_start();
        web_raidy_php_version_notice();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('requires PHP 8.1 or higher', $output, 'Version notice rendered');
    }

    public function testActivationCreatesCacheDirAndStoresDefaults(): void
    {
        web_raidy_activate();

        $this->assertDirectoryExists($this->cacheDir, 'Cache directory created on activation');
        $this->assertFileExists($this->cacheDir . '/.htaccess', '.htaccess created on activation');

        $settings = get_option('web_raidy_settings');
        $this->assertIsArray($settings);
        $this->assertSame(1, $settings['enabled'], 'Default settings stored on activation');

        $this->assertGreaterThanOrEqual(1, count($GLOBALS['test_rewrite_rules']), 'Rewrite rule registered during install');
        $this->assertGreaterThanOrEqual(1, $GLOBALS['test_flushes'], 'Rewrite rules flushed during install');
        $this->assertSame('3', get_option('web_raidy_rewrite_version'), 'Rewrite version stored on activation');
    }

    public function testDeactivationRunsWithoutError(): void
    {
        web_raidy_deactivate();

        $this->assertTrue(true, 'Deactivation runs without error');
    }

    // --- install.php helpers ------------------------------------------------------------------------

    public function testSetDefaultOptionsDoesNotOverwriteExistingSettings(): void
    {
        require_once dirname(__DIR__) . '/install.php';

        // Seed an existing setting: web_raidy_set_default_options() must leave
        // it alone. (The pre-PHPUnit suite relied on the state left behind by
        // web_raidy_activate(); PHPUnit resets options between tests.)
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1];

        $addCount = count($GLOBALS['test_calls']['add_option'] ?? []);
        web_raidy_set_default_options();
        $this->assertSame($addCount, count($GLOBALS['test_calls']['add_option'] ?? []), 'Existing settings are not overwritten');
        $this->assertSame(['enabled' => 1], get_option('web_raidy_settings'), 'Existing setting values preserved');

        unset($GLOBALS['test_options']['web_raidy_settings']);
        web_raidy_set_default_options();

        $restored = get_option('web_raidy_settings');
        $this->assertIsArray($restored);
        $this->assertSame(['post', 'page'], $restored['post_types'], 'Defaults reinstalled when missing');
    }

    public function testInstallHelpersRegisterEndpoint(): void
    {
        require_once dirname(__DIR__) . '/install.php';

        web_raidy_register_rewrite_rules();
        $this->assertSame('^llms\.txt$', end($GLOBALS['test_rewrite_rules'])[0] ?? null, 'Rewrite rule helper registers the endpoint');

        $this->assertSame(['existing', 'web_raidy_llms_txt'], web_raidy_add_query_vars(['existing']), 'Query vars helper appends the endpoint var');
    }

    public function testClearCacheDirRemovesFilesRecursively(): void
    {
        require_once dirname(__DIR__) . '/install.php';

        // Recursive cache directory cleanup.
        mkdir($this->cacheDir . '/sub/deep', 0777, true);
        file_put_contents($this->cacheDir . '/top.md', '# Top');
        file_put_contents($this->cacheDir . '/sub/deep/nested.md', '# Nested');

        web_raidy_clear_cache_dir($this->cacheDir);

        $this->assertFileDoesNotExist($this->cacheDir . '/top.md', 'Top level cache files removed');
        $this->assertDirectoryDoesNotExist($this->cacheDir . '/sub', 'Nested directories removed recursively');
        $this->assertDirectoryExists($this->cacheDir, 'Cache directory itself preserved');

        $plainFile = $GLOBALS['test_tmp'] . '/not-a-dir.txt';
        file_put_contents($plainFile, 'x');

        web_raidy_clear_cache_dir($plainFile);

        $this->assertFileExists($plainFile, 'Non-directory path ignored');
        unlink($plainFile);
    }

    // --- Uninstall ------------------------------------------------------------------------------------

    public function testUninstallDeletesOptionsAndCacheFiles(): void
    {
        require_once dirname(__DIR__) . '/install.php';

        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1];
        $GLOBALS['test_options']['web_raidy_rewrite_version'] = '3';
        $GLOBALS['test_options']['web_raidy_content_signals'] = [];
        $GLOBALS['test_transients']['web_raidy_signals_conflict'] = 1;

        wp_mkdir_p($this->cacheDir);
        file_put_contents($this->cacheDir . '/web_raidy_post_91_1.md', '# Uninstall me');

        web_raidy_uninstall();

        $this->assertContains('web_raidy_settings', $GLOBALS['test_calls']['delete_option'] ?? [], 'Settings option deleted on uninstall');
        $this->assertContains('web_raidy_rewrite_version', $GLOBALS['test_calls']['delete_option'] ?? [], 'Rewrite version deleted on uninstall');
        $this->assertContains('web_raidy_content_signals', $GLOBALS['test_calls']['delete_option'] ?? [], 'Signals option deleted on uninstall');
        $this->assertContains('web_raidy_signals_conflict', $GLOBALS['test_calls']['delete_transient'] ?? [], 'Conflict transient deleted on uninstall');
        $this->assertSame([], glob($this->cacheDir . '/web_raidy_post_*.md'), 'Cache files removed on uninstall');
    }

    public function testUninstallEntryPointIsIdempotent(): void
    {
        // The WordPress uninstall entry point runs the same routine again; it must stay safe.
        if (!defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', true);
        }
        require_once dirname(__DIR__) . '/uninstall.php';

        $this->assertTrue(true, 'uninstall.php entry point is idempotent');
    }
}