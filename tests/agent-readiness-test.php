<?php

define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);

$GLOBALS['test_settings'] = [
    'enabled' => 1,
    'post_types' => ['post', 'book', 'private_book'],
    'cache_enabled' => true,
];
$GLOBALS['test_signals'] = [];
$GLOBALS['test_errors'] = [];
$GLOBALS['test_actions'] = [];
$GLOBALS['test_filters'] = [];
$GLOBALS['test_transients'] = [];
$GLOBALS['test_posts'] = [
    (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post'],
    (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret', 'post_type' => 'post'],
    (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => '', 'post_type' => 'post'],
    (object) ['ID' => 4, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'private_book'],
];

function get_option($name, $default = false) {
    if ($name === 'web_raidy_settings') {
        return $GLOBALS['test_settings'];
    }
    if ($name === 'web_raidy_content_signals') {
        return $GLOBALS['test_signals'];
    }
    return $default;
}

function add_action($name, $callback, ...$args) {
    $GLOBALS['test_actions'][$name][] = $callback;
}

function add_filter($name, $callback, ...$args) {
    $GLOBALS['test_filters'][$name][] = $callback;
}

function add_settings_error($setting, $code, $message, $type = 'error') {
    $GLOBALS['test_errors'][] = [$setting, $code, $message, $type];
}

function get_transient($name) {
    return $GLOBALS['test_transients'][$name] ?? false;
}

function set_transient($name, $value, $expiration) {
    $GLOBALS['test_transients'][$name] = $value;
}

function __($message, $domain = '') {
    return $message;
}

function get_bloginfo($field) {
    return $field === 'name' ? 'Example &amp; Co' : 'A public site';
}

function wp_strip_all_tags($value, $remove_breaks = false) {
    return strip_tags($value);
}

function esc_url_raw($url, $protocols = null) {
    return $url;
}

function add_query_arg($key, $value, $url) {
    return $url . (str_contains($url, '?') ? '&' : '?') . $key . '=' . $value;
}

function get_post_type_object($type) {
    return (object) ['publicly_queryable' => $type !== 'private_book'];
}

function get_the_title($id) {
    return $id === 1 ? 'A [public] post' : 'Hidden post ' . $id;
}

function get_permalink($id) {
    return 'https://example.com/post(' . $id . ')';
}

class WP_Query {
    public $posts;

    public function __construct($args) {
        $GLOBALS['query_args'] = $args;
        $this->posts = $GLOBALS['test_posts'];
    }
}

require_once __DIR__ . '/../includes/class-web-raidy-content-negotiator.php';
require_once __DIR__ . '/../includes/class-web-raidy-llms-index.php';
require_once __DIR__ . '/../includes/class-web-raidy-loader.php';
require_once __DIR__ . '/../includes/class-web-raidy-admin.php';

function check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$negotiator = new WebRaidy\Content_Negotiator();
$accept = new ReflectionMethod($negotiator, 'is_markdown_requested');
$accept->setAccessible(true);
foreach ([
    '' => false,
    'text/html' => false,
    'text/markdown' => true,
    'TEXT/MARKDOWN; charset=utf-8' => true,
    'text/html, text/markdown;q=0.5' => true,
    'text/markdown;q=0' => false,
    'text/markdown;q=1.5' => false,
    'application/text/markdown' => false,
] as $header => $expected) {
    check($accept->invoke($negotiator, $header) === $expected, 'Accept: ' . $header);
}

$index_generator = new WebRaidy\LLMS_Index();
$index_method = new ReflectionMethod($index_generator, 'get_llms_txt');
$index_method->setAccessible(true);
$index = $index_method->invoke($index_generator);
check(str_starts_with($index, "# Example & Co\n\n> A public site\n"), 'Invalid index heading');
check(str_contains($index, '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)'), 'Public link missing');
check(!str_contains($index, 'Hidden post'), 'Index contains non-public content');
check($GLOBALS['query_args']['post_type'] === ['post', 'book'], 'Private type queried');
check($GLOBALS['query_args']['has_password'] === false, 'Password protection filter missing');
check($GLOBALS['query_args']['posts_per_page'] === 100, 'Index limit missing');

$GLOBALS['test_settings']['enabled'] = 0;
check(!str_contains($index_method->invoke($index_generator), ']('), 'Disabled Markdown still advertised');
$GLOBALS['test_settings']['enabled'] = 1;

$home_method = new ReflectionMethod($negotiator, 'get_home_markdown');
$home_method->setAccessible(true);
$GLOBALS['test_settings']['post_types'] = ['post'];
$home = $home_method->invoke($negotiator, (object) ['posts' => $GLOBALS['test_posts']]);
check(str_contains($home, '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)'), 'Homepage link missing');
check(!str_contains($home, 'Hidden post'), 'Homepage contains non-public content');

$admin = new WebRaidy\Admin();
$settings = $admin->sanitize_settings([]);
check($settings['enabled'] === 0 && $settings['cache_enabled'] === 0, 'Unchecked settings not disabled');

check(in_array('WebRaidy\web_raidy_init_admin', $GLOBALS['test_actions']['plugins_loaded'], true), 'Admin initialization is too late');
WebRaidy\web_raidy_init_admin();
check(isset($GLOBALS['test_actions']['admin_init']), 'Admin settings hooks are not registered');

$loader = new WebRaidy\Loader();
$loader->register_hooks();
check(isset($GLOBALS['test_filters']['robots_txt']), 'robots.txt filter is not registered');
$robots = "User-agent: *\nDisallow: /wp-admin/\nSitemap: https://example.com/sitemap.xml\n";
check($loader->add_content_signals($robots) === $robots, 'Default policy changed robots.txt');

$GLOBALS['test_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];
$expected = rtrim($robots, "\r\n") . "\n\nUser-agent: *\nContent-signal: search=yes, ai-train=no\n";
check($loader->add_content_signals($robots) === $expected, 'Configured signals not added correctly');
$existing = $robots . "Content-signal: ai-train=yes\n";
check($loader->add_content_signals($existing) === $existing, 'Existing signals were modified');
check(get_transient('web_raidy_signals_conflict') === 1, 'Signal conflict not reported');

$selected = ['search' => 'yes', 'ai-input' => 'no', 'ai-train' => ''];
check($admin->sanitize_content_signals($selected) === $selected, 'Valid settings rejected');
$invalid = ['search' => "yes\nAllow: /", 'ai-input' => 'no', 'ai-train' => ''];
check($admin->sanitize_content_signals($invalid) === $GLOBALS['test_signals'], 'Invalid settings were not rejected');
check(count($GLOBALS['test_errors']) === 1, 'Invalid settings did not report an error');

echo "Agent readiness tests passed.\n";
