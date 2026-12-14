<?php
/**
 * llms.txt index tests: query var registration and endpoint handling.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

require_once __DIR__ . '/../includes/class-web-raidy-content-negotiator.php';
require_once __DIR__ . '/../includes/class-web-raidy-llms-index.php';

$index = new WebRaidy\LLMS_Index();

// --- init / add_query_var ------------------------------------------------------

$index->init();
check(in_array([$index, 'add_query_var'], $GLOBALS['test_filters']['query_vars'], true), 'query_vars filter registered');
check(in_array([$index, 'handle_llms_txt'], $GLOBALS['test_actions']['template_redirect'], true), 'template_redirect hook registered');

check($index->add_query_var(['existing']) === ['existing', 'web_raidy_llms_txt'], 'Query var appended');

// --- handle_llms_txt early return -------------------------------------------------

$GLOBALS['wp_query'] = new WP_Query([]);
ob_start();
$index->handle_llms_txt();
check(ob_get_clean() === '' && $GLOBALS['test_status_headers'] === [], 'Endpoint ignored without query var');

// --- get_llms_txt branches ----------------------------------------------------------

$invoke = function ($object, $method, ...$args) {
    $reflection = new ReflectionMethod($object, $method);
    $reflection->setAccessible(true);
    return $reflection->invokeArgs($object, $args);
};

$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => false];

// Empty description is omitted.
$GLOBALS['test_bloginfo']['description'] = '';
$no_description = $invoke($index, 'get_llms_txt');
check(!str_contains($no_description, '> '), 'Empty description omitted');
check(str_starts_with($no_description, "# Example & Co\n"), 'Heading still present without description');
$GLOBALS['test_bloginfo']['description'] = 'A public site';

// No publicly queryable post types: no content section.
$GLOBALS['test_options']['web_raidy_settings']['post_types'] = ['private_book'];
$private_only = $invoke($index, 'get_llms_txt');
check(!str_contains($private_only, '## Content'), 'Private-only site has no content section');

// --- handle_llms_txt full path (calls exit, so run in a child process) ------------------

$negotiator_path = var_export(dirname(__DIR__) . '/includes/class-web-raidy-content-negotiator.php', true);
$llms_path = var_export(dirname(__DIR__) . '/includes/class-web-raidy-llms-index.php', true);
$result = webraidy_test_subprocess(
    "require_once " . $negotiator_path . ";\n"
    . "require_once " . $llms_path . ";\n"
    . "webraidy_test_reset();\n"
    . "\$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => false];\n"
    . "\$GLOBALS['wp_query'] = new WP_Query([]);\n"
    . "\$GLOBALS['wp_query']->query_vars['web_raidy_llms_txt'] = 1;\n"
    . "\$index = new WebRaidy\\LLMS_Index();\n"
    . "\$index->handle_llms_txt();"
);
check($result['status'] === 0, 'Endpoint subprocess exited cleanly');
check(str_contains($result['output'], '# Example & Co'), 'Endpoint outputs index heading');
check(str_contains($result['output'], '## Content'), 'Endpoint outputs content section');

echo "LLMS index tests passed.\n";