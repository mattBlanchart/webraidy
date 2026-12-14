<?php
/**
 * Agent readiness tests: content negotiation, llms.txt index generation,
 * robots.txt Content Signals and admin settings sanitization.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

$GLOBALS['test_options']['web_raidy_settings'] = [
    'enabled' => 1,
    'post_types' => ['post', 'book', 'private_book'],
    'cache_enabled' => true,
];

require_once __DIR__ . '/../includes/class-web-raidy-content-negotiator.php';
require_once __DIR__ . '/../includes/class-web-raidy-llms-index.php';
require_once __DIR__ . '/../includes/class-web-raidy-loader.php';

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
check($GLOBALS['test_query_args']['post_type'] === ['post', 'book'], 'Private type queried');
check($GLOBALS['test_query_args']['has_password'] === false, 'Password protection filter missing');
check($GLOBALS['test_query_args']['posts_per_page'] === 100, 'Index limit missing');

$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;
check(!str_contains($index_method->invoke($index_generator), ']('), 'Disabled Markdown still advertised');
$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 1;

$home_method = new ReflectionMethod($negotiator, 'get_home_markdown');
$home_method->setAccessible(true);
$GLOBALS['test_options']['web_raidy_settings']['post_types'] = ['post'];
$home = $home_method->invoke($negotiator, (object) ['posts' => $GLOBALS['test_posts']]);
check(str_contains($home, '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)'), 'Homepage link missing');
check(!str_contains($home, 'Hidden post'), 'Homepage contains non-public content');

$loader = new WebRaidy\Loader();
$loader->register_hooks();
check(isset($GLOBALS['test_filters']['robots_txt']), 'robots.txt filter is not registered');
$robots = "User-agent: *\nDisallow: /wp-admin/\nSitemap: https://example.com/sitemap.xml\n";
check($loader->add_content_signals($robots) === $robots, 'Default policy changed robots.txt');

$GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];
$expected = rtrim($robots, "\r\n") . "\n\nUser-agent: *\nContent-signal: search=yes, ai-train=no\n";
check($loader->add_content_signals($robots) === $expected, 'Configured signals not added correctly');
$existing = $robots . "Content-signal: ai-train=yes\n";
check($loader->add_content_signals($existing) === $existing, 'Existing signals were modified');
check(get_transient('web_raidy_signals_conflict') === 1, 'Signal conflict not reported');

echo "Agent readiness tests passed.\n";