<?php
/**
 * Admin tests: settings registration, sanitization, field rendering and cache management.
 */

use PHPUnit\Framework\TestCase;

final class AdminTest extends TestCase
{
    private WebRaidy\Admin $admin;
    private WebRaidy\Cacher $cacher;
    private string $cacheDir;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $this->admin = new WebRaidy\Admin();
        $this->cacher = new WebRaidy\Cacher();
        $this->cacheDir = WP_CONTENT_DIR . '/cache/web-raidy';
    }

    public function testAdminInitializationHookedOnPluginsLoaded(): void
    {
        // The admin class hooks its initialization on plugins_loaded at include time.
        $this->assertContains(
            'WebRaidy\web_raidy_init_admin',
            $GLOBALS['test_include_time_hooks']['actions']['plugins_loaded'] ?? [],
            'Admin initialization is hooked on plugins_loaded'
        );
    }

    public function testInitRegistersHooks(): void
    {
        $this->admin->init();

        $this->assertContains([$this->admin, 'add_admin_menu'], $GLOBALS['test_actions']['admin_menu'] ?? [], 'admin_menu hook registered');
        $this->assertCount(2, $GLOBALS['test_actions']['admin_init'] ?? [], 'Two admin_init hooks registered');
        $this->assertContains([$this->admin, 'clear_cache_on_save'], $GLOBALS['test_actions']['save_post'] ?? [], 'save_post hook registered');
        $this->assertContains(
            [$this->admin, 'clear_cache_on_status_change'],
            $GLOBALS['test_actions']['transition_post_status'] ?? [],
            'Status transition hook registered'
        );
    }

    public function testAddAdminMenuRegistersSettingsPage(): void
    {
        $this->admin->add_admin_menu();

        $this->assertSame('web-raidy-settings', $GLOBALS['test_calls']['options_pages'][0][3] ?? null, 'Settings page slug registered');
    }

    public function testRegisterSettings(): void
    {
        $this->admin->register_settings();

        $this->assertContains('web_raidy_settings', $GLOBALS['test_calls']['register_setting'] ?? [], 'Settings option registered');
        $this->assertContains('web_raidy_content_signals', $GLOBALS['test_calls']['register_setting'] ?? [], 'Signals option registered');
        $this->assertCount(2, $GLOBALS['test_calls']['settings_sections'] ?? [], 'Two settings sections registered');
        $this->assertCount(6, $GLOBALS['test_calls']['settings_fields'] ?? [], 'Six settings fields registered');
    }

    public function testGetDefaultSettings(): void
    {
        $defaults = $this->admin->get_default_settings();

        $this->assertSame(1, $defaults['enabled']);
        $this->assertSame(['post', 'page'], $defaults['post_types']);
        $this->assertTrue($defaults['cache_enabled'], 'Default settings shape');
    }

    public function testSanitizeSettingsEmptyInputDisablesFeatures(): void
    {
        $sanitized = $this->admin->sanitize_settings([]);

        $this->assertSame(0, $sanitized['enabled'], 'Unchecked boxes disable features');
        $this->assertSame(0, $sanitized['cache_enabled']);
        $this->assertSame(['post', 'page'], $sanitized['post_types'], 'Default post types kept when input empty');
    }

    public function testSanitizeSettingsAcceptsBooleanishValuesAndFiltersPostTypes(): void
    {
        $sanitized = $this->admin->sanitize_settings([
            'enabled' => 'on',
            'cache_enabled' => true,
            'post_types' => ['post', 'bogus_type'],
        ]);

        $this->assertSame(1, $sanitized['enabled'], 'Boolean-ish values accepted');
        $this->assertSame(1, $sanitized['cache_enabled']);
        $this->assertSame(['post'], $sanitized['post_types'], 'Unknown post types filtered out');
    }

    public function testSanitizeSettingsFallsBackToDefaultPostTypes(): void
    {
        $sanitized = $this->admin->sanitize_settings(['post_types' => ['nope', 'also_nope']]);
        $this->assertSame(['post', 'page'], $sanitized['post_types'], 'All-invalid selection falls back to defaults');

        $sanitized = $this->admin->sanitize_settings(['post_types' => 'not-an-array']);
        $this->assertSame(['post', 'page'], $sanitized['post_types'], 'Non-array post types ignored');
    }

    public function testSanitizeContentSignalsAcceptsValidValues(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];

        $valid = ['search' => 'no', 'ai-input' => 'yes', 'ai-train' => ''];
        $this->assertSame($valid, $this->admin->sanitize_content_signals($valid), 'Valid signals accepted');
    }

    public function testSanitizeContentSignalsRetainsPreviousValuesOnMissingKeys(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];
        $GLOBALS['test_errors'] = [];

        $this->assertSame(
            $GLOBALS['test_options']['web_raidy_content_signals'],
            $this->admin->sanitize_content_signals(['search' => 'yes']),
            'Missing keys retain previous values'
        );
        $this->assertCount(1, $GLOBALS['test_errors'], 'Missing keys reported as error');
    }

    public function testSanitizeContentSignalsRetainsPreviousValuesOnInvalidValue(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];
        $GLOBALS['test_errors'] = [];

        $invalidValue = ['search' => 'maybe', 'ai-input' => '', 'ai-train' => ''];
        $this->assertSame(
            $GLOBALS['test_options']['web_raidy_content_signals'],
            $this->admin->sanitize_content_signals($invalidValue),
            'Invalid value retains previous values'
        );
        $this->assertCount(1, $GLOBALS['test_errors'], 'Invalid value reported as error');
    }

    public function testSanitizeContentSignalsRetainsPreviousValuesOnNonArrayInput(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];
        $GLOBALS['test_errors'] = [];

        $this->assertSame(
            $GLOBALS['test_options']['web_raidy_content_signals'],
            $this->admin->sanitize_content_signals('not-an-array'),
            'Non-array input retains previous values'
        );
        $this->assertCount(1, $GLOBALS['test_errors'], 'Non-array input reported as error');
    }

    public function testSanitizeContentSignalsNormalizesCorruptedPreviousValue(): void
    {
        // Previous value stored in a broken format is normalized to an empty array.
        $GLOBALS['test_options']['web_raidy_content_signals'] = 'corrupted';

        $this->assertSame([], $this->admin->sanitize_content_signals([]), 'Corrupted previous value normalized');
    }

    // --- Section and field callbacks ------------------------------------------------------

    public function testSignalsSectionCallbackRendersIntro(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];

        ob_start();
        $this->admin->signals_section_callback();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Choose how automated systems may use your content', $output, 'Signals section intro rendered');
        $this->assertStringNotContainsString('notice-warning', $output, 'No conflict notice without transient');
    }

    public function testSignalsSectionCallbackRendersConflictNoticeWithTransient(): void
    {
        $GLOBALS['test_transients']['web_raidy_signals_conflict'] = 1;

        ob_start();
        $this->admin->signals_section_callback();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('notice-warning', $output, 'Conflict notice rendered with transient set');
    }

    public function testRenderSignalFieldPreSelectsStoredValue(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];

        ob_start();
        $this->admin->render_signal_field(['signal' => 'search']);
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('name="web_raidy_content_signals[search]"', $output, 'Signal field name rendered');
        $this->assertSame(1, preg_match('/value="yes"\s+selected/', $output), 'Stored signal value pre-selected');
    }

    public function testRenderSignalFieldFallsBackToEmptySelectionOnCorruptedSettings(): void
    {
        $GLOBALS['test_options']['web_raidy_content_signals'] = 'corrupted';

        ob_start();
        $this->admin->render_signal_field(['signal' => 'ai-train']);
        $output = (string) ob_get_clean();

        $this->assertSame(1, preg_match('/value=""\s+selected/', $output), 'Corrupted settings fall back to empty selection');
    }

    public function testSectionCallbackRendersMainDescription(): void
    {
        ob_start();
        $this->admin->section_callback();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Configure how Web-rAIdy exposes your content', $output, 'Main section callback rendered');
    }

    public function testRenderEnabledFieldReflectsSetting(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => 0];

        ob_start();
        $this->admin->render_enabled_field();
        $output = (string) ob_get_clean();
        $this->assertStringContainsString("checked='checked'", $output, 'Enabled checkbox checked when on');

        $GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;
        ob_start();
        $this->admin->render_enabled_field();
        $output = (string) ob_get_clean();
        $this->assertStringNotContainsString('checked', $output, 'Enabled checkbox unchecked when off');
    }

    public function testRenderCacheEnabledField(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => 0];

        ob_start();
        $this->admin->render_cache_enabled_field();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('web_raidy_settings[cache_enabled]', $output, 'Cache field rendered');
    }

    public function testRenderPostTypesFieldSkipsHiddenAndExcludedTypes(): void
    {
        // Post types field: hidden UI types are skipped.
        $GLOBALS['test_pto_overrides']['book'] = (object) ['show_ui' => false, 'labels' => (object) ['name' => 'Book']];

        ob_start();
        $this->admin->render_post_types_field();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('value="post"', $output, 'Public post type rendered');
        $this->assertStringNotContainsString('value="book"', $output, 'Hidden post type skipped');
        $this->assertStringNotContainsString('value="attachment"', $output, 'Excluded built-in type not offered');
        $this->assertStringContainsString('Select which content types should be exposed', $output, 'Post types description rendered');

        // Selected state for the checked type.
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['page'], 'cache_enabled' => 1];

        ob_start();
        $this->admin->render_post_types_field();
        $output = (string) ob_get_clean();

        $this->assertSame(1, preg_match('/value="page"\s+checked/', $output), 'Selected post type marked');
    }

    // --- clear_cache_on_save / clear_cache_on_status_change -------------------------------

    public function testClearCacheOnSaveKeepsRevisionCachesAndClearsOtherwise(): void
    {
        $this->cacher->save_cache(42, '# To be invalidated');

        $GLOBALS['test_is_revision'] = true;
        $this->admin->clear_cache_on_save(42, (object) ['ID' => 42]);
        $this->assertTrue($this->cacher->has_cache(42), 'Cache kept for revisions');

        $GLOBALS['test_is_revision'] = false;
        $this->admin->clear_cache_on_save(42, (object) ['ID' => 42]);
        $this->assertFalse($this->cacher->has_cache(42), 'Cache cleared on save');
    }

    public function testClearCacheOnSaveDuringAutosave(): void
    {
        // The autosave branch needs a constant that cannot be undefined: run in a child process.
        $cacherPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-cacher.php', true);
        $adminPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-admin.php', true);

        $result = webraidy_test_subprocess(
            "require_once " . $cacherPath . ";\n"
            . "require_once " . $adminPath . ";\n"
            . "webraidy_test_reset();\n"
            . "\$cacher = new WebRaidy\\Cacher();\n"
            . "\$cacher->save_cache(42, '# Autosaved');\n"
            . "define('DOING_AUTOSAVE', true);\n"
            . "\$admin = new WebRaidy\\Admin();\n"
            . "\$admin->clear_cache_on_save(42, (object) ['ID' => 42]);\n"
            . "echo 'RESULT:' . (\$cacher->has_cache(42) ? 'STILL' : 'GONE');"
        );

        $this->assertSame(0, $result['status'], 'Autosave subprocess exited cleanly');
        $this->assertStringContainsString('RESULT:STILL', $result['output'], 'Cache kept during autosave');
    }

    public function testClearCacheOnStatusChange(): void
    {
        $this->cacher->save_cache(43, '# Status cache');

        $this->admin->clear_cache_on_status_change('draft', 'draft', (object) ['ID' => 43]);
        $this->assertTrue($this->cacher->has_cache(43), 'Cache kept when status change does not involve publish');

        $this->admin->clear_cache_on_status_change('publish', 'draft', (object) ['ID' => 43]);
        $this->assertFalse($this->cacher->has_cache(43), 'Cache cleared on publish transition');

        $this->cacher->save_cache(43, '# Published cache');
        $this->admin->clear_cache_on_status_change('trash', 'publish', (object) ['ID' => 43]);
        $this->assertFalse($this->cacher->has_cache(43), 'Cache cleared when leaving publish');
    }

    // --- handle_clear_cache --------------------------------------------------------------------

    public function testHandleClearCacheRequiresValidSubmission(): void
    {
        $_POST = [];
        $this->admin->handle_clear_cache();
        $this->assertSame([], $GLOBALS['test_redirects'], 'No redirect without form submission');

        $this->cacher->save_cache(77, '# Keep me');

        $_POST['clear_cache'] = '1';
        $GLOBALS['test_nonce_valid'] = false;
        $this->admin->handle_clear_cache();
        $this->assertTrue($this->cacher->has_cache(77), 'Invalid nonce blocks cache clearing');

        $GLOBALS['test_user_can'] = false;
        $GLOBALS['test_nonce_valid'] = true;
        $this->admin->handle_clear_cache();
        $this->assertTrue($this->cacher->has_cache(77), 'Missing capability blocks cache clearing');
    }

    public function testHandleClearCacheRedirectsAndClearsFiles(): void
    {
        // A valid submission redirects and exits: run in a child process.
        $cacherPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-cacher.php', true);
        $adminPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-admin.php', true);

        $result = webraidy_test_subprocess(
            "require_once " . $cacherPath . ";\n"
            . "require_once " . $adminPath . ";\n"
            . "webraidy_test_reset();\n"
            . "\$cacher = new WebRaidy\\Cacher();\n"
            . "\$cacher->save_cache(77, '# Cleared soon');\n"
            . "register_shutdown_function(function () {\n"
            . "    echo 'FILES:' . count(glob(WP_CONTENT_DIR . '/cache/web-raidy/web_raidy_post_*.md'));\n"
            . "});\n"
            . "\$_POST['clear_cache'] = '1';\n"
            . "\$GLOBALS['test_user_can'] = true;\n"
            . "\$GLOBALS['test_nonce_valid'] = true;\n"
            . "\$admin = new WebRaidy\\Admin();\n"
            . "\$admin->handle_clear_cache();"
        );

        $this->assertSame(0, $result['status'], 'Clear-cache subprocess exited cleanly');
        $this->assertStringContainsString('FILES:0', $result['output'], 'Valid submission clears every cache file');
    }

    // --- settings_page -------------------------------------------------------------------------

    public function testSettingsPageReportsMissingCacheDir(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => 0];

        ob_start();
        $this->admin->settings_page();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Cache directory does not exist yet.', $output, 'Missing cache dir reported');
        $this->assertStringContainsString('name="clear_cache"', $output, 'Clear button shown to admins');
        $this->assertStringNotContainsString('notice-success', $output, 'No success notice by default');
    }

    public function testSettingsPageShowsSuccessNoticeAfterClearing(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => 0];

        $this->cacher->save_cache(81, '# One');
        $this->cacher->save_cache(82, '# Two');
        $_GET['cache_cleared'] = '1';

        ob_start();
        $this->admin->settings_page();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('notice-success', $output, 'Success notice rendered after clearing');
        $this->assertStringContainsString('2 cache files', $output, 'Cache file count rendered');
    }

    public function testSettingsPageHidesClearButtonFromNonAdmins(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => 0];
        $GLOBALS['test_user_can'] = false;

        ob_start();
        $this->admin->settings_page();
        $output = (string) ob_get_clean();

        $this->assertStringNotContainsString('name="clear_cache"', $output, 'Clear button hidden from non-admins');
    }

    public function testGlobalAdminInitializerRegistersHooks(): void
    {
        // The global initializer wires a fresh Admin instance into WordPress.
        $adminMenuBefore = count($GLOBALS['test_actions']['admin_menu'] ?? []);

        WebRaidy\web_raidy_init_admin();

        $this->assertSame(
            $adminMenuBefore + 1,
            count($GLOBALS['test_actions']['admin_menu'] ?? []),
            'Global admin initializer registers hooks'
        );
    }
}