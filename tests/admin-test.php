<?php
/**
 * Admin tests: settings registration, sanitization, field rendering and cache management.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

require_once __DIR__ . '/../includes/class-web-raidy-content-negotiator.php';
require_once __DIR__ . '/../includes/class-web-raidy-cacher.php';
require_once __DIR__ . '/../includes/class-web-raidy-admin.php';

// The admin class hooks its initialization on plugins_loaded at include time.
check(in_array('WebRaidy\web_raidy_init_admin', $GLOBALS['test_actions']['plugins_loaded'] ?? [], true), 'Admin initialization is hooked on plugins_loaded');

$admin = new WebRaidy\Admin();
$cacher = new WebRaidy\Cacher();
$cache_dir = WP_CONTENT_DIR . '/cache/web-raidy';

// --- init ---------------------------------------------------------------------

$admin->init();
check(in_array([$admin, 'add_admin_menu'], $GLOBALS['test_actions']['admin_menu'], true), 'admin_menu hook registered');
check(count($GLOBALS['test_actions']['admin_init']) === 2, 'Two admin_init hooks registered');
check(in_array([$admin, 'clear_cache_on_save'], $GLOBALS['test_actions']['save_post'], true), 'save_post hook registered');
check(in_array([$admin, 'clear_cache_on_status_change'], $GLOBALS['test_actions']['transition_post_status'], true), 'Status transition hook registered');

// --- add_admin_menu ---------------------------------------------------------------

$admin->add_admin_menu();
check($GLOBALS['test_calls']['options_pages'][0][3] === 'web-raidy-settings', 'Settings page slug registered');

// --- register_settings ----------------------------------------------------------------

$admin->register_settings();
check(in_array('web_raidy_settings', $GLOBALS['test_calls']['register_setting'], true), 'Settings option registered');
check(in_array('web_raidy_content_signals', $GLOBALS['test_calls']['register_setting'], true), 'Signals option registered');
check(count($GLOBALS['test_calls']['settings_sections']) === 2, 'Two settings sections registered');
check(count($GLOBALS['test_calls']['settings_fields']) === 6, 'Six settings fields registered');

// --- get_default_settings ------------------------------------------------------------------

$defaults = $admin->get_default_settings();
check($defaults['enabled'] === 1 && $defaults['post_types'] === ['post', 'page'] && $defaults['cache_enabled'] === true, 'Default settings shape');

// --- sanitize_settings -------------------------------------------------------------------------

$sanitized = $admin->sanitize_settings([]);
check($sanitized['enabled'] === 0 && $sanitized['cache_enabled'] === 0, 'Unchecked boxes disable features');
check($sanitized['post_types'] === ['post', 'page'], 'Default post types kept when input empty');

$sanitized = $admin->sanitize_settings([
    'enabled' => 'on',
    'cache_enabled' => true,
    'post_types' => ['post', 'bogus_type'],
]);
check($sanitized['enabled'] === 1 && $sanitized['cache_enabled'] === 1, 'Boolean-ish values accepted');
check($sanitized['post_types'] === ['post'], 'Unknown post types filtered out');

$sanitized = $admin->sanitize_settings(['post_types' => ['nope', 'also_nope']]);
check($sanitized['post_types'] === ['post', 'page'], 'All-invalid selection falls back to defaults');

$sanitized = $admin->sanitize_settings(['post_types' => 'not-an-array']);
check($sanitized['post_types'] === ['post', 'page'], 'Non-array post types ignored');

// --- sanitize_content_signals --------------------------------------------------------------------

$GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];

$valid = ['search' => 'no', 'ai-input' => 'yes', 'ai-train' => ''];
check($admin->sanitize_content_signals($valid) === $valid, 'Valid signals accepted');

$GLOBALS['test_errors'] = [];
check($admin->sanitize_content_signals(['search' => 'yes']) === $GLOBALS['test_options']['web_raidy_content_signals'], 'Missing keys retain previous values');
check(count($GLOBALS['test_errors']) === 1, 'Missing keys reported as error');

$GLOBALS['test_errors'] = [];
$invalid_value = ['search' => 'maybe', 'ai-input' => '', 'ai-train' => ''];
check($admin->sanitize_content_signals($invalid_value) === $GLOBALS['test_options']['web_raidy_content_signals'], 'Invalid value retains previous values');
check(count($GLOBALS['test_errors']) === 1, 'Invalid value reported as error');

$GLOBALS['test_errors'] = [];
check($admin->sanitize_content_signals('not-an-array') === $GLOBALS['test_options']['web_raidy_content_signals'], 'Non-array input retains previous values');
check(count($GLOBALS['test_errors']) === 1, 'Non-array input reported as error');

// Previous value stored in a broken format is normalized to an empty array.
$GLOBALS['test_options']['web_raidy_content_signals'] = 'corrupted';
check($admin->sanitize_content_signals([]) === [], 'Corrupted previous value normalized');
check($admin->sanitize_content_signals([]) === [], 'Corrupted previous value normalized');

// --- Section and field callbacks ------------------------------------------------------

ob_start();
$admin->signals_section_callback();
$output = ob_get_clean();
check(str_contains($output, 'Choose how automated systems may use your content'), 'Signals section intro rendered');
check(!str_contains($output, 'notice-warning'), 'No conflict notice without transient');

$GLOBALS['test_transients']['web_raidy_signals_conflict'] = 1;
ob_start();
$admin->signals_section_callback();
$output = ob_get_clean();
check(str_contains($output, 'notice-warning'), 'Conflict notice rendered with transient set');
unset($GLOBALS['test_transients']['web_raidy_signals_conflict']);

$GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];

ob_start();
$admin->render_signal_field(['signal' => 'search']);
$output = ob_get_clean();
check(str_contains($output, 'name="web_raidy_content_signals[search]"'), 'Signal field name rendered');
check(preg_match('/value="yes"\s+selected/', $output) === 1, 'Stored signal value pre-selected');

$GLOBALS['test_options']['web_raidy_content_signals'] = 'corrupted';
ob_start();
$admin->render_signal_field(['signal' => 'ai-train']);
$output = ob_get_clean();
check(preg_match('/value=""\s+selected/', $output) === 1, 'Corrupted settings fall back to empty selection');

ob_start();
$admin->section_callback();
check(str_contains(ob_get_clean(), 'Configure how Web-rAIdy exposes your content'), 'Main section callback rendered');

$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => 0];

ob_start();
$admin->render_enabled_field();
$output = ob_get_clean();
check(str_contains($output, "checked='checked'"), 'Enabled checkbox checked when on');

$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;
ob_start();
$admin->render_enabled_field();
check(!str_contains(ob_get_clean(), 'checked'), 'Enabled checkbox unchecked when off');

ob_start();
$admin->render_cache_enabled_field();
$output = ob_get_clean();
check(str_contains($output, 'web_raidy_settings[cache_enabled]'), 'Cache field rendered');

// Post types field: hidden UI types are skipped.
$GLOBALS['test_pto_overrides']['book'] = (object) ['show_ui' => false, 'labels' => (object) ['name' => 'Book']];
ob_start();
$admin->render_post_types_field();
$output = ob_get_clean();
check(str_contains($output, 'value="post"'), 'Public post type rendered');
check(!str_contains($output, 'value="book"'), 'Hidden post type skipped');
check(!str_contains($output, 'value="attachment"'), 'Excluded built-in type not offered');
check(str_contains($output, 'Select which content types should be exposed'), 'Post types description rendered');

// Selected state for the checked type.
$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['page'], 'cache_enabled' => 1];
ob_start();
$admin->render_post_types_field();
$output = ob_get_clean();
check(preg_match('/value="page"\s+checked/', $output) === 1, 'Selected post type marked');
check(preg_match('/value="page"\s+checked/', $output) === 1, 'Selected post type marked');

// --- clear_cache_on_save / clear_cache_on_status_change -------------------------------

$cacher->save_cache(42, '# To be invalidated');

$GLOBALS['test_is_revision'] = true;
$admin->clear_cache_on_save(42, (object) ['ID' => 42]);
check($cacher->has_cache(42) === true, 'Cache kept for revisions');

$GLOBALS['test_is_revision'] = false;
$admin->clear_cache_on_save(42, (object) ['ID' => 42]);
check($cacher->has_cache(42) === false, 'Cache cleared on save');

// The autosave branch needs a constant that cannot be undefined: run in a child process.
$cacher_path = var_export(dirname(__DIR__) . '/includes/class-web-raidy-cacher.php', true);
$admin_path = var_export(dirname(__DIR__) . '/includes/class-web-raidy-admin.php', true);

$result = webraidy_test_subprocess(
    "require_once " . $cacher_path . ";\n"
    . "require_once " . $admin_path . ";\n"
    . "webraidy_test_reset();\n"
    . "\$cacher = new WebRaidy\\Cacher();\n"
    . "\$cacher->save_cache(42, '# Autosaved');\n"
    . "define('DOING_AUTOSAVE', true);\n"
    . "\$admin = new WebRaidy\\Admin();\n"
    . "\$admin->clear_cache_on_save(42, (object) ['ID' => 42]);\n"
    . "echo 'RESULT:' . (\$cacher->has_cache(42) ? 'STILL' : 'GONE');"
);
check($result['status'] === 0, 'Autosave subprocess exited cleanly');
check(str_contains($result['output'], 'RESULT:STILL'), 'Cache kept during autosave');

$cacher->save_cache(43, '# Status cache');
$admin->clear_cache_on_status_change('draft', 'draft', (object) ['ID' => 43]);
check($cacher->has_cache(43) === true, 'Cache kept when status change does not involve publish');
$admin->clear_cache_on_status_change('publish', 'draft', (object) ['ID' => 43]);
check($cacher->has_cache(43) === false, 'Cache cleared on publish transition');

$cacher->save_cache(43, '# Published cache');
$admin->clear_cache_on_status_change('trash', 'publish', (object) ['ID' => 43]);
check($cacher->has_cache(43) === false, 'Cache cleared when leaving publish');

// --- handle_clear_cache --------------------------------------------------------------------

$_POST = [];
$admin->handle_clear_cache();
check($GLOBALS['test_redirects'] === [], 'No redirect without form submission');

$cacher->save_cache(77, '# Keep me');

$_POST['clear_cache'] = '1';
$GLOBALS['test_nonce_valid'] = false;
$admin->handle_clear_cache();
check($cacher->has_cache(77) === true, 'Invalid nonce blocks cache clearing');

$GLOBALS['test_user_can'] = false;
$GLOBALS['test_nonce_valid'] = true;
$admin->handle_clear_cache();
check($cacher->has_cache(77) === true, 'Missing capability blocks cache clearing');
$GLOBALS['test_user_can'] = true;

// A valid submission redirects and exits: run in a child process.
$result = webraidy_test_subprocess(
    "require_once " . $cacher_path . ";\n"
    . "require_once " . $admin_path . ";\n"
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
check($result['status'] === 0, 'Clear-cache subprocess exited cleanly');
check(str_contains($result['output'], 'FILES:0'), 'Valid submission clears every cache file');
$_POST = [];
check(str_contains($result['output'], 'FILES:0'), 'Valid submission clears every cache file');
$_POST = [];

// --- settings_page -------------------------------------------------------------------------

// Remove the cache tree so the "directory missing" branch can be exercised.
foreach (scandir($cache_dir) ?: [] as $entry) {
    if ($entry !== '.' && $entry !== '..') {
        unlink($cache_dir . '/' . $entry);
    }
}
if (is_dir($cache_dir)) {
    rmdir($cache_dir);
}

ob_start();
$admin->settings_page();
$output = ob_get_clean();
check(str_contains($output, 'Cache directory does not exist yet.'), 'Missing cache dir reported');
check(str_contains($output, 'name="clear_cache"'), 'Clear button shown to admins');
check(!str_contains($output, 'notice-success'), 'No success notice by default');

$cacher->save_cache(81, '# One');
$cacher->save_cache(82, '# Two');
$_GET['cache_cleared'] = '1';
ob_start();
$admin->settings_page();
$output = ob_get_clean();
check(str_contains($output, 'notice-success'), 'Success notice rendered after clearing');
check(str_contains($output, '2 cache files'), 'Cache file count rendered');
unset($_GET['cache_cleared']);

$GLOBALS['test_user_can'] = false;
ob_start();
$admin->settings_page();
$output = ob_get_clean();
check(!str_contains($output, 'name="clear_cache"'), 'Clear button hidden from non-admins');
$GLOBALS['test_user_can'] = true;

// The global initializer wires a fresh Admin instance into WordPress.
$admin_menu_before = count($GLOBALS['test_actions']['admin_menu']);
WebRaidy\web_raidy_init_admin();
check(count($GLOBALS['test_actions']['admin_menu']) === $admin_menu_before + 1, 'Global admin initializer registers hooks');

echo "Admin tests passed.\n";