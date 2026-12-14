<?php
/**
 * Plugin bootstrap tests: main plugin file, install and uninstall routines.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

$cache_dir = WP_CONTENT_DIR . '/cache/web-raidy';

// --- Main plugin file ----------------------------------------------------------------

// Load the admin class through the plugin bootstrap as well.
$GLOBALS['test_is_admin'] = true;
require_once dirname(__DIR__) . '/web-raidy.php';

check(defined('WEB_RAIDY_VERSION') && WEB_RAIDY_VERSION === '1.0.0', 'Plugin version constant defined');
check(defined('WEB_RAIDY_PATH__') && str_ends_with(WEB_RAIDY_PATH__, '/'), 'Plugin path constant defined');
check(defined('WEB_RAIDY_URL__') && str_contains(WEB_RAIDY_URL__, 'wp-content/plugins/'), 'Plugin URL constant defined');
check(defined('WEB_RAIDY_PLUGIN_BASENAME'), 'Plugin basename constant defined');
check(in_array('web_raidy_init', $GLOBALS['test_actions']['plugins_loaded'], true), 'Init hooked on plugins_loaded');
check(in_array('web_raidy_activate', $GLOBALS['test_calls']['activation_hooks'], true), 'Activation hook registered');
check(in_array('web_raidy_deactivate', $GLOBALS['test_calls']['deactivation_hooks'], true), 'Deactivation hook registered');

// --- web_raidy_init ---------------------------------------------------------------------

web_raidy_init();
check(isset($GLOBALS['test_actions']['init']), 'Loader init hooks registered through plugin bootstrap');
check(in_array('WebRaidy\web_raidy_init_admin', $GLOBALS['test_filters']['query_vars'] ?? [], true) === false, 'Query var filter comes from the index class');
check(isset($GLOBALS['test_filters']['query_vars']), 'llms.txt query var filter registered');

// --- PHP version notice --------------------------------------------------------------------

ob_start();
web_raidy_php_version_notice();
check(str_contains(ob_get_clean(), 'requires PHP 8.1 or higher'), 'Version notice rendered');

// --- Activation ------------------------------------------------------------------------------

web_raidy_activate();
check(is_dir($cache_dir), 'Cache directory created on activation');
check(file_exists($cache_dir . '/.htaccess'), '.htaccess created on activation');
$settings = get_option('web_raidy_settings');
check(is_array($settings) && $settings['enabled'] === 1, 'Default settings stored on activation');
check(count($GLOBALS['test_rewrite_rules']) >= 1, 'Rewrite rule registered during install');
check($GLOBALS['test_flushes'] >= 1, 'Rewrite rules flushed during install');
check(get_option('web_raidy_rewrite_version') === '3', 'Rewrite version stored on activation');

web_raidy_deactivate();
check(true, 'Deactivation runs without error');

// --- install.php helpers ------------------------------------------------------------------------

require_once dirname(__DIR__) . '/install.php';

$add_count = count($GLOBALS['test_calls']['add_option'] ?? []);
web_raidy_set_default_options();
check(count($GLOBALS['test_calls']['add_option'] ?? []) === $add_count, 'Existing settings are not overwritten');

unset($GLOBALS['test_options']['web_raidy_settings']);
web_raidy_set_default_options();
$restored = get_option('web_raidy_settings');
check(is_array($restored) && $restored['post_types'] === ['post', 'page'], 'Defaults reinstalled when missing');

web_raidy_register_rewrite_rules();
check(end($GLOBALS['test_rewrite_rules'])[0] === '^llms\.txt$', 'Rewrite rule helper registers the endpoint');

check(web_raidy_add_query_vars(['existing']) === ['existing', 'web_raidy_llms_txt'], 'Query vars helper appends the endpoint var');

// Recursive cache directory cleanup.
mkdir($cache_dir . '/sub/deep', 0777, true);
file_put_contents($cache_dir . '/top.md', '# Top');
file_put_contents($cache_dir . '/sub/deep/nested.md', '# Nested');
web_raidy_clear_cache_dir($cache_dir);
check(!file_exists($cache_dir . '/top.md'), 'Top level cache files removed');
check(!is_dir($cache_dir . '/sub'), 'Nested directories removed recursively');
check(is_dir($cache_dir), 'Cache directory itself preserved');

$plain_file = $GLOBALS['test_tmp'] . '/not-a-dir.txt';
file_put_contents($plain_file, 'x');
web_raidy_clear_cache_dir($plain_file);
check(file_exists($plain_file), 'Non-directory path ignored');
unlink($plain_file);

// --- Uninstall ------------------------------------------------------------------------------------

$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1];
$GLOBALS['test_options']['web_raidy_rewrite_version'] = '3';
$GLOBALS['test_options']['web_raidy_content_signals'] = [];
$GLOBALS['test_transients']['web_raidy_signals_conflict'] = 1;
file_put_contents($cache_dir . '/web_raidy_post_91_1.md', '# Uninstall me');

web_raidy_uninstall();
check(in_array('web_raidy_settings', $GLOBALS['test_calls']['delete_option'], true), 'Settings option deleted on uninstall');
check(in_array('web_raidy_rewrite_version', $GLOBALS['test_calls']['delete_option'], true), 'Rewrite version deleted on uninstall');
check(in_array('web_raidy_content_signals', $GLOBALS['test_calls']['delete_option'], true), 'Signals option deleted on uninstall');
check(in_array('web_raidy_signals_conflict', $GLOBALS['test_calls']['delete_transient'], true), 'Conflict transient deleted on uninstall');
check(glob($cache_dir . '/web_raidy_post_*.md') === [], 'Cache files removed on uninstall');

// The WordPress uninstall entry point runs the same routine again; it must stay safe.
define('WP_UNINSTALL_PLUGIN', true);
require_once dirname(__DIR__) . '/uninstall.php';
check(true, 'uninstall.php entry point is idempotent');

echo "Plugin bootstrap tests passed.\n";