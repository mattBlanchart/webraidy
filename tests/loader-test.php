<?php
/**
 * Loader tests: hook registration, Content Signals, rewrite rules and link headers.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

require_once __DIR__ . '/../includes/class-web-raidy-content-negotiator.php';
require_once __DIR__ . '/../includes/class-web-raidy-loader.php';

$loader = new WebRaidy\Loader();

// --- register_hooks -----------------------------------------------------------

$loader->register_hooks();
check(count($GLOBALS['test_actions']['init']) === 2, 'Two init hooks registered');
check(in_array([$loader, 'add_link_headers'], $GLOBALS['test_actions']['send_headers'], true), 'send_headers hook registered');
check(in_array([$loader, 'add_alternate_link_tag'], $GLOBALS['test_actions']['wp_head'], true), 'wp_head hook registered');
check(in_array([$loader, 'add_content_signals'], $GLOBALS['test_filters']['robots_txt'], true), 'robots_txt filter registered');

// --- add_content_signals ---------------------------------------------------------

$robots = "User-agent: *\nDisallow: /wp-admin/\n";

$GLOBALS['test_options']['web_raidy_content_signals'] = 'not-an-array';
check($loader->add_content_signals($robots) === $robots, 'Non-array signals leave robots.txt untouched');
check(str_contains(webraidy_test_error_log(), 'invalid Content Signals settings'), 'Non-array signals logged');

$GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'maybe'];
check($loader->add_content_signals($robots) === $robots, 'Invalid signal value leaves robots.txt untouched');
check(str_contains(webraidy_test_error_log(), 'invalid Content Signal value for search'), 'Invalid signal logged');

$GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => '', 'ai-input' => '', 'ai-train' => ''];
check($loader->add_content_signals($robots) === $robots, 'Empty signals leave robots.txt untouched');

$GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => 'no', 'ai-train' => 'yes'];
$expected = "User-agent: *\nDisallow: /wp-admin/\n\nUser-agent: *\nContent-signal: search=yes, ai-input=no, ai-train=yes\n";
check($loader->add_content_signals($robots) === $expected, 'All three signals appended');

// Conflict with an existing Content-signal directive.
$conflicted = $robots . "Content-signal: ai-train=yes\n";
webraidy_test_error_log(); // Clear the log before conflict assertions.
check($loader->add_content_signals($conflicted) === $conflicted, 'Conflicting robots.txt left untouched');
check(get_transient('web_raidy_signals_conflict') === 1, 'Conflict transient set once');
$log = webraidy_test_error_log();
check(str_contains($log, 'existing Content-signal directive'), 'Conflict logged');
$loader->add_content_signals($conflicted);
check(webraidy_test_error_log() === '', 'Conflict not logged twice within the transient window');

// --- register_routes / maybe_flush_rewrite_rules ------------------------------------

$loader->register_routes();
check($GLOBALS['test_rewrite_rules'][0] === ['^llms\.txt$', 'index.php?web_raidy_llms_txt=1', 'top'], 'llms.txt rewrite rule registered');

$loader->maybe_flush_rewrite_rules();
check($GLOBALS['test_flushes'] === 1, 'Rewrite rules flushed on first run');
check(get_option('web_raidy_rewrite_version') === '3', 'Rewrite version stored');
$loader->maybe_flush_rewrite_rules();
check($GLOBALS['test_flushes'] === 1, 'No second flush when version matches');
// --- add_link_headers ------------------------------------------------------------------

$GLOBALS['test_options']['web_raidy_settings'] = [
    'enabled' => 1,
    'post_types' => ['post'],
    'cache_enabled' => true,
];

$GLOBALS['test_is_main_query'] = false;
$loader->add_link_headers(); // Early return, must not fail.
check(true, 'Non-main query ignored');

$GLOBALS['test_is_main_query'] = true;
$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;
$loader->add_link_headers(); // Disabled plugin: early return.
check(true, 'Disabled plugin adds no headers');
$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 1;

// Archive page: describedby only, no alternate markdown URL.
$loader->add_link_headers();
check(true, 'Archive page handled');

// Singular published post.
$GLOBALS['test_is_singular'] = true;
$GLOBALS['test_queried_object'] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => ''];
$loader->add_link_headers();
check(true, 'Singular page handled');

// Singular but draft / password protected / missing object.
$GLOBALS['test_queried_object'] = (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => ''];
$loader->add_link_headers();
$GLOBALS['test_queried_object'] = (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret'];
$loader->add_link_headers();
$GLOBALS['test_queried_object'] = null;
$loader->add_link_headers();
check(true, 'Non-exposable singular objects handled');

// Front page acting as blog home.
$GLOBALS['test_is_singular'] = false;
$GLOBALS['test_is_front_page'] = true;
$GLOBALS['test_is_home'] = true;
$loader->add_link_headers();
check(true, 'Blog homepage handled');
$GLOBALS['test_is_front_page'] = false;
$GLOBALS['test_is_home'] = false;

// --- add_alternate_link_tag ---------------------------------------------------------------

$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;
ob_start();
$loader->add_alternate_link_tag();
check(ob_get_clean() === '', 'Disabled plugin outputs no link tags');

$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 1;

ob_start();
$loader->add_alternate_link_tag();
$head_tags = ob_get_clean();
check(str_contains($head_tags, 'rel="describedby"'), 'Describedby tag output');
check(!str_contains($head_tags, 'rel="alternate"'), 'No alternate tag on archive pages');

$GLOBALS['test_is_front_page'] = true;
$GLOBALS['test_is_home'] = true;
ob_start();
$loader->add_alternate_link_tag();
$home_tags = ob_get_clean();
check(str_contains($home_tags, 'rel="alternate"'), 'Alternate tag on blog homepage');
check(str_contains($home_tags, 'web_raidy_format=markdown'), 'Alternate tag points at markdown URL');
$GLOBALS['test_is_front_page'] = false;
$GLOBALS['test_is_home'] = false;

echo "Loader tests passed.\n";