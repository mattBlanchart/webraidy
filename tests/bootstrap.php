<?php
/**
 * Shared PHPUnit bootstrap for Web-rAIdy tests.
 *
 * Provides WordPress function stubs, configurable test state and helpers so
 * that plugin classes can be exercised without a full WordPress install.
 * The whole plugin is loaded once here so every TestCase shares identical
 * class definitions; hooks registered while the plugin files are included
 * are snapshotted in $GLOBALS['test_include_time_hooks'] because
 * webraidy_test_reset() clears live hook state between tests.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

if (!defined('HOUR_IN_SECONDS')) {
    define('HOUR_IN_SECONDS', 3600);
}

// Isolated, disposable content directory used by the Cacher and install code.
$GLOBALS['test_tmp'] = sys_get_temp_dir() . '/web-raidy-test-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($GLOBALS['test_tmp'], 0777, true);
$GLOBALS['test_error_log_path'] = $GLOBALS['test_tmp'] . '/php-error.log';

register_shutdown_function(function () {
    $tmp = $GLOBALS['test_tmp'] ?? null;
    if ($tmp && is_dir($tmp)) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($tmp);
    }
});

define('WP_CONTENT_DIR', $GLOBALS['test_tmp'] . '/content');
// Keep stray PHP warnings out of the PHPUnit output by redirecting them to a
// disposable file. Plugin messages go through WebRaidy\Logger instead, which
// tests capture via webraidy_test_logged_messages().
ini_set('log_errors', '1');
ini_set('error_log', $GLOBALS['test_error_log_path']);

// Keep test output focused on real failures even when a dependency or the
// platform emits deprecation notices (e.g. on newer PHP versions).
error_reporting(E_ALL & ~E_DEPRECATED);

/**
 * Reset the mutable test state to a known baseline.
 */
function webraidy_test_reset() {
    $GLOBALS['test_options'] = [];
    $GLOBALS['test_transients'] = [];
    $GLOBALS['test_actions'] = [];
    $GLOBALS['test_filters'] = [];
    $GLOBALS['test_errors'] = [];
    $GLOBALS['test_logs'] = [];
    $GLOBALS['test_redirects'] = [];
    $GLOBALS['test_rewrite_rules'] = [];
    $GLOBALS['test_flushes'] = 0;
    $GLOBALS['test_status_headers'] = [];
    $GLOBALS['test_calls'] = [];
    $GLOBALS['test_query_args'] = [];
    $GLOBALS['test_titles'] = [];
    $GLOBALS['test_permalinks'] = [];
    $GLOBALS['test_posts'] = [
        (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post'],
        (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret', 'post_type' => 'post'],
        (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => '', 'post_type' => 'post'],
        (object) ['ID' => 4, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'private_book'],
    ];
    $GLOBALS['test_posts_by_id'] = [];
    $GLOBALS['test_post_modified'] = [];
    $GLOBALS['test_bloginfo'] = ['name' => 'Example &amp; Co', 'description' => 'A public site'];
    $GLOBALS['test_pto_overrides'] = [];
    $GLOBALS['test_post_types'] = [
        'post' => 'post',
        'page' => 'page',
        'book' => 'book',
        'attachment' => 'attachment',
    ];
    $GLOBALS['test_author_name'] = 'Jane Author';
    $GLOBALS['test_pub_date'] = '2024-01-01T00:00:00+00:00';
    $GLOBALS['test_mod_date'] = '2024-01-01T00:00:00+00:00';
    $GLOBALS['test_categories'] = [];
    $GLOBALS['test_tags'] = [];
    $GLOBALS['test_is_admin'] = false;
    $GLOBALS['test_is_main_query'] = true;
    $GLOBALS['test_is_singular'] = false;
    $GLOBALS['test_is_front_page'] = false;
    $GLOBALS['test_is_home'] = false;
    $GLOBALS['test_queried_object'] = null;
    $GLOBALS['test_user_can'] = true;
    $GLOBALS['test_nonce_valid'] = false;
    $GLOBALS['test_is_revision'] = false;
    $GLOBALS['test_auth_bypass'] = false;
    $GLOBALS['query_args'] = [];

    // Route plugin logging through the Logger seam so messages are captured
    // deterministically instead of depending on PHP's error_log() routing.
    \WebRaidy\Logger::set_sink(function ($message) {
        $GLOBALS['test_logs'][] = $message;
    });

    // Keep request superglobals pristine between tests.
    $_POST = [];
    $_GET = [];
    unset($_SERVER['HTTP_ACCEPT']);
    $GLOBALS['post'] = null;
    $GLOBALS['wp_query'] = null;

    // Keep the error log clean between test files.
    if (file_exists($GLOBALS['test_error_log_path'])) {
        unlink($GLOBALS['test_error_log_path']);
    }

    // Give every test file a pristine content directory (cache files, etc.).
    if (is_dir(WP_CONTENT_DIR)) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir(WP_CONTENT_DIR);
    }
    mkdir(WP_CONTENT_DIR, 0777, true);
}

/**
 * Return (and optionally clear) the messages captured through the
 * WebRaidy\Logger seam during the current test.
 */
function webraidy_test_logged_messages($clear = true) {
    $messages = $GLOBALS['test_logs'] ?? [];
    if ($clear && $messages !== []) {
        $GLOBALS['test_logs'] = [];
    }
    return $messages;
}

/**
 * Run a snippet of PHP in a child process (for code paths that call exit).
 *
 * The child loads this bootstrap fresh, then executes $code. Returns the
 * combined output and the exit status.
 */
function webraidy_test_subprocess($code) {
    $script = $GLOBALS['test_tmp'] . '/subprocess-' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents(
        $script,
        "<?php\nrequire_once " . var_export(__DIR__ . '/bootstrap.php', true) . ";\n" . $code . "\n"
    );
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script);
    $output = [];
    $status = 0;
    exec($cmd . ' 2>&1', $output, $status);
    return ['output' => implode("\n", $output), 'status' => $status];
}
// ---------------------------------------------------------------------------
// WordPress function stubs. Behaviour is driven by the $GLOBALS state above.
// ---------------------------------------------------------------------------

function get_option($name, $default = false) {
    return array_key_exists($name, $GLOBALS['test_options']) ? $GLOBALS['test_options'][$name] : $default;
}

function update_option($name, $value, $autoload = null) {
    $GLOBALS['test_options'][$name] = $value;
    $GLOBALS['test_calls']['update_option'][] = $name;
    return true;
}

function add_option($name, $value, $deprecated = '', $autoload = 'yes') {
    $GLOBALS['test_options'][$name] = $value;
    $GLOBALS['test_calls']['add_option'][] = $name;
    return true;
}

function delete_option($name) {
    unset($GLOBALS['test_options'][$name]);
    $GLOBALS['test_calls']['delete_option'][] = $name;
    return true;
}

function get_transient($name) {
    return $GLOBALS['test_transients'][$name] ?? false;
}

function set_transient($name, $value, $expiration = 0) {
    $GLOBALS['test_transients'][$name] = $value;
    return true;
}

function delete_transient($name) {
    unset($GLOBALS['test_transients'][$name]);
    $GLOBALS['test_calls']['delete_transient'][] = $name;
    return true;
}

function add_action($tag, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['test_actions'][$tag][] = $callback;
    return true;
}

function remove_action($tag, $callback, $priority = 10) {
    if (!isset($GLOBALS['test_actions'][$tag])) {
        return false;
    }
    foreach ($GLOBALS['test_actions'][$tag] as $i => $registered) {
        if ($registered == $callback) {
            unset($GLOBALS['test_actions'][$tag][$i]);
            return true;
        }
    }
    return false;
}

function add_filter($tag, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['test_filters'][$tag][] = $callback;
    return true;
}

function remove_filter($tag, $callback, $priority = 10) {
    if (!isset($GLOBALS['test_filters'][$tag])) {
        return false;
    }
    foreach ($GLOBALS['test_filters'][$tag] as $i => $registered) {
        if ($registered == $callback) {
            unset($GLOBALS['test_filters'][$tag][$i]);
            return true;
        }
    }
    return false;
}

function apply_filters($tag, $value, ...$args) {
    foreach ($GLOBALS['test_filters'][$tag] ?? [] as $callback) {
        $value = $callback($value, ...$args);
    }
    return $value;
}

function do_action($tag, ...$args) {
    foreach ($GLOBALS['test_actions'][$tag] ?? [] as $callback) {
        $callback(...$args);
    }
}

function do_action_ref_array($tag, $args) {
    foreach ($GLOBALS['test_actions'][$tag] ?? [] as $callback) {
        $callback(...$args);
    }
}
function add_settings_error($setting, $code, $message, $type = 'error') {
    $GLOBALS['test_errors'][] = [$setting, $code, $message, $type];
}

function settings_errors($context = false) {}

function settings_fields($group) {}

function do_settings_sections($page) {}

function submit_button($text = null) {}

function register_setting($group, $name, $args = []) {
    $GLOBALS['test_calls']['register_setting'][] = $name;
}

function add_settings_section($id, $title, $callback, $page) {
    $GLOBALS['test_calls']['settings_sections'][$id] = [$title, $callback, $page];
}

function add_settings_field($id, $title, $callback, $page, $section = 'default', $args = []) {
    $GLOBALS['test_calls']['settings_fields'][$id] = [$title, $callback, $page, $section, $args];
}

function add_options_page($page_title, $menu_title, $capability, $slug, $callback) {
    $GLOBALS['test_calls']['options_pages'][] = [$page_title, $menu_title, $capability, $slug, $callback];
}

function wp_nonce_field($action = -1, $name = -1) {}

function register_activation_hook($file, $callback) {
    $GLOBALS['test_calls']['activation_hooks'][] = $callback;
}

function register_deactivation_hook($file, $callback) {
    $GLOBALS['test_calls']['deactivation_hooks'][] = $callback;
}

function add_rewrite_rule($regex, $query, $after = 'bottom') {
    $GLOBALS['test_rewrite_rules'][] = [$regex, $query, $after];
}

function flush_rewrite_rules($hard = true) {
    $GLOBALS['test_flushes']++;
}

function wp_mkdir_p($dir) {
    return is_dir($dir) || mkdir($dir, 0777, true);
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/', '', (string) $key));
}

function sanitize_text_field($value) {
    return trim(strip_tags((string) $value));
}

function wp_unslash($value) {
    return is_string($value) ? stripslashes($value) : $value;
}

function current_user_can($capability) {
    return (bool) ($GLOBALS['test_user_can'] ?? true);
}

function wp_verify_nonce($nonce, $action = -1) {
    return !empty($GLOBALS['test_nonce_valid']) ? 1 : false;
}

function wp_safe_redirect($location, $status = 302) {
    $GLOBALS['test_redirects'][] = $location;
}

function wp_is_post_revision($post) {
    return (bool) ($GLOBALS['test_is_revision'] ?? false);
}

function is_admin() {
    return (bool) ($GLOBALS['test_is_admin'] ?? false);
}

function is_main_query() {
    return (bool) ($GLOBALS['test_is_main_query'] ?? true);
}

function is_singular($post_types = null) {
    return (bool) ($GLOBALS['test_is_singular'] ?? false);
}

function is_front_page() {
    return (bool) ($GLOBALS['test_is_front_page'] ?? false);
}

function is_home() {
    return (bool) ($GLOBALS['test_is_home'] ?? false);
}

function get_queried_object() {
    return $GLOBALS['test_queried_object'] ?? null;
}

function status_header($code) {
    $GLOBALS['test_status_headers'][] = (int) $code;
}

function plugin_dir_path($file) {
    return rtrim(dirname($file), '/\\') . '/';
}

function plugin_dir_url($file) {
    return 'https://example.com/wp-content/plugins/' . basename(dirname($file)) . '/';
}

function plugin_basename($file) {
    return basename(dirname($file)) . '/' . basename($file);
}

function home_url($path = '/') {
    return 'https://example.com' . ($path !== '' ? $path : '/');
}

function admin_url($path = '') {
    return 'https://example.com/wp-admin/' . ltrim((string) $path, '/');
}
function get_bloginfo($show) {
    return $GLOBALS['test_bloginfo'][$show] ?? 'A public site';
}

function __($message, $domain = '') {
    return $message;
}

function _n($single, $plural, $number, $domain = '') {
    return (int) $number === 1 ? $single : $plural;
}

function esc_html__($text, $domain = 'default') {
    return $text;
}

function esc_html_e($text, $domain = 'default') {
    echo $text;
}

function esc_attr__($text, $domain = 'default') {
    return $text;
}

function esc_attr_e($text, $domain = 'default') {
    echo $text;
}

function esc_html($text) {
    return $text;
}

function esc_attr($text) {
    return $text;
}

function esc_url($url) {
    return $url;
}

function esc_url_raw($url, $protocols = null) {
    return $url;
}

function wp_strip_all_tags($value, $remove_breaks = false) {
    return strip_tags($value);
}

function add_query_arg(...$args) {
    if (is_array($args[0])) {
        $url = $args[1] ?? '';
        $params = $args[0];
    } else {
        $url = $args[2] ?? '';
        $params = [$args[0] => $args[1]];
    }
    foreach ($params as $key => $value) {
        $url .= (str_contains($url, '?') ? '&' : '?') . $key . '=' . $value;
    }
    return $url;
}

function selected($selected, $current = true, $display = true) {
    $result = (string) $selected === (string) $current ? " selected='selected'" : '';
    if ($display) {
        echo $result;
    }
    return $result;
}

function checked($checked, $current = true, $display = true) {
    $result = (string) $checked === (string) $current ? " checked='checked'" : '';
    if ($display) {
        echo $result;
    }
    return $result;
}

function get_post($post_id = null) {
    if ($post_id === null && isset($GLOBALS['post'])) {
        return $GLOBALS['post'];
    }
    return $GLOBALS['test_posts_by_id'][$post_id] ?? false;
}

function get_post_modified_time($format = 'U', $gmt = false, $post_id = 0) {
    if (array_key_exists($post_id, $GLOBALS['test_post_modified'])) {
        return $GLOBALS['test_post_modified'][$post_id];
    }
    return 1700000000;
}

function get_the_title($id = 0) {
    return $GLOBALS['test_titles'][$id] ?? ($id === 1 ? 'A [public] post' : 'Hidden post ' . $id);
}

function get_permalink($post_id = 0) {
    return $GLOBALS['test_permalinks'][$post_id] ?? ('https://example.com/post(' . $post_id . ')');
}

function get_the_author_meta($field, $user_id = 0) {
    return $GLOBALS['test_author_name'];
}

function get_the_date($format = '', $post_id = 0) {
    return $GLOBALS['test_pub_date'];
}

function get_the_modified_date($format = '', $post_id = 0) {
    return $GLOBALS['test_mod_date'];
}

function get_the_category($post_id = 0) {
    return $GLOBALS['test_categories'];
}

function get_the_tags($post_id = 0) {
    return $GLOBALS['test_tags'];
}

function get_post_type_object($post_type) {
    if (isset($GLOBALS['test_pto_overrides'][$post_type])) {
        return $GLOBALS['test_pto_overrides'][$post_type];
    }
    return (object) [
        'publicly_queryable' => $post_type !== 'private_book',
        'show_ui' => true,
        'labels' => (object) ['name' => ucfirst($post_type)],
    ];
}

function get_post_types($args = [], $output = 'names') {
    return $GLOBALS['test_post_types'];
}

function post_password_required($post) {
    if (is_object($post)) {
        $password = $post->post_password ?? '';
    } else {
        $found = get_post((int) $post);
        $password = $found ? ($found->post_password ?? '') : '';
    }
    if ($password === '' || !empty($GLOBALS['test_auth_bypass'])) {
        return false;
    }
    return true;
}

class WP_Query {
    public $posts;
    public $query_vars = [];
    public $post;

    public function __construct($args = []) {
        $GLOBALS['test_query_args'] = $args;
        $this->posts = $GLOBALS['test_posts'];
    }

    public function is_main_query() {
        return (bool) ($GLOBALS['test_is_main_query'] ?? true);
    }
}

// ---------------------------------------------------------------------------
// Plugin bootstrap.
// ---------------------------------------------------------------------------

// Load the whole plugin once so every test shares identical class definitions.
// web-raidy.php only includes the admin class in an admin context, so emulate
// one for the duration of the load.
$GLOBALS['test_is_admin'] = true;
require_once dirname(__DIR__) . '/web-raidy.php';

// Snapshot the hooks registered while the plugin files were included: tests
// assert against this because webraidy_test_reset() clears live hook state.
$GLOBALS['test_include_time_hooks'] = [
    'actions' => $GLOBALS['test_actions'] ?? [],
    'filters' => $GLOBALS['test_filters'] ?? [],
    'calls' => $GLOBALS['test_calls'] ?? [],
];