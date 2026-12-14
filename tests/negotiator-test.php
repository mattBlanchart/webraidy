<?php
/**
 * Content negotiator tests: Accept header handling, markdown output and helpers.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

require_once __DIR__ . '/../includes/class-web-raidy-content-negotiator.php';
require_once __DIR__ . '/../includes/class-web-raidy-cacher.php';

$negotiator = new WebRaidy\Content_Negotiator();

// --- init ---------------------------------------------------------------------

$negotiator->init();
check(in_array([$negotiator, 'check_accept_header'], $GLOBALS['test_actions']['template_redirect'], true), 'template_redirect hook registered');
check(in_array([$negotiator, 'output_markdown_content'], $GLOBALS['test_actions']['web_raidy_output_markdown'], true), 'Output action registered');

// --- check_accept_header early returns -------------------------------------------

$GLOBALS['test_options']['web_raidy_settings'] = [
    'enabled' => 1,
    'post_types' => ['post'],
    'cache_enabled' => false,
];

$GLOBALS['wp_query'] = new WP_Query([]);

// Not the main query.
$GLOBALS['test_is_main_query'] = false;
ob_start();
$negotiator->check_accept_header();
check(ob_get_clean() === '' && $GLOBALS['test_status_headers'] === [], 'Non-main query ignored');
$GLOBALS['test_is_main_query'] = true;

// Plugin disabled.
$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;
ob_start();
$negotiator->check_accept_header();
check(ob_get_clean() === '', 'Disabled plugin serves nothing');
$GLOBALS['test_options']['web_raidy_settings']['enabled'] = 1;

// Not a singular page and not the blog home.
ob_start();
$_SERVER['HTTP_ACCEPT'] = 'text/markdown';
$negotiator->check_accept_header();
check(ob_get_clean() === '', 'Non-singular pages ignored');

// Singular but no markdown requested.
$GLOBALS['test_is_singular'] = true;
$_SERVER['HTTP_ACCEPT'] = 'text/html';
ob_start();
$negotiator->check_accept_header();
check(ob_get_clean() === '', 'HTML-only Accept header serves nothing');
unset($_SERVER['HTTP_ACCEPT']);

// --- check_accept_header full paths (they call exit, so run in a child process) ----

$negotiator_path = var_export(dirname(__DIR__) . '/includes/class-web-raidy-content-negotiator.php', true);

$subprocess_body = <<<'PHP'
webraidy_test_reset();
$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 1, 'post_types' => ['post'], 'cache_enabled' => false];
$GLOBALS['test_is_singular'] = true;
$GLOBALS['wp_query'] = new WP_Query([]);
add_action('web_raidy_output_markdown', function () {
    echo 'MARKDOWN-SERVED';
});
register_shutdown_function(function () {
    $count = 0;
    foreach ($GLOBALS['test_actions']['template_redirect'] ?? [] as $callback) {
        if (is_array($callback) && $callback[1] === 'check_accept_header') {
            $count++;
        }
    }
    echo 'CHECK-REGISTERED:' . $count;
});
$negotiator = new WebRaidy\Content_Negotiator();
$negotiator->init();
PHP;

// Explicit ?web_raidy_format=markdown flag.
$result = webraidy_test_subprocess(
    "require_once " . $negotiator_path . ";\n" . $subprocess_body . "\n\$_GET['web_raidy_format'] = 'markdown';\n\$negotiator->check_accept_header();"
);
check($result['status'] === 0, 'Subprocess exited cleanly for GET flag');
check(str_contains($result['output'], 'MARKDOWN-SERVED'), 'Markdown served via GET flag');
check(str_contains($result['output'], 'CHECK-REGISTERED:0'), 'Hook removed before serving (GET flag)');

// Accept header negotiation.
$result = webraidy_test_subprocess(
    "require_once " . $negotiator_path . ";\n" . $subprocess_body . "\n\$_SERVER['HTTP_ACCEPT'] = 'text/markdown;q=0.9';\n\$negotiator->check_accept_header();"
);
check($result['status'] === 0, 'Subprocess exited cleanly for Accept header');
check(str_contains($result['output'], 'MARKDOWN-SERVED'), 'Markdown served via Accept header');
check(str_contains($result['output'], 'CHECK-REGISTERED:0'), 'Hook removed before serving (Accept)');
check(str_contains($result['output'], 'CHECK-REGISTERED:0'), 'Hook removed before serving (Accept)');

// --- output_markdown_content ------------------------------------------------------

$invoke = function ($object, $method, ...$args) {
    $reflection = new ReflectionMethod($object, $method);
    $reflection->setAccessible(true);
    return $reflection->invokeArgs($object, $args);
};

// Blog homepage listing.
$GLOBALS['test_is_front_page'] = true;
$GLOBALS['test_is_home'] = true;
$GLOBALS['wp_query'] = new WP_Query([]);
ob_start();
$negotiator->output_markdown_content();
$home_output = ob_get_clean();
check(str_starts_with($home_output, "# Example & Co\n"), 'Homepage markdown heading');
check(str_contains($home_output, '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)'), 'Homepage lists public posts');
check(!str_contains($home_output, 'Hidden post'), 'Homepage hides non-public posts');
$GLOBALS['test_is_front_page'] = false;
$GLOBALS['test_is_home'] = false;

// Missing global post.
$GLOBALS['post'] = null;
$negotiator->output_markdown_content();
check(end($GLOBALS['test_status_headers']) === 404, 'Missing post returns 404');

// Post the visitor cannot view (draft).
$GLOBALS['test_posts_by_id'][3] = (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => '', 'post_type' => 'post'];
$GLOBALS['test_posts_by_id'][4] = (object) ['ID' => 4, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'private_book'];
$GLOBALS['post'] = (object) ['ID' => 3];
$negotiator->output_markdown_content();
check(end($GLOBALS['test_status_headers']) === 403, 'Draft post returns 403');

// Published post: generated through the converter.
$GLOBALS['test_posts_by_id'][1] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>Hi from markdown</p>', 'post_author' => 7];
$GLOBALS['test_titles'][1] = 'Public Post';
$GLOBALS['post'] = (object) ['ID' => 1, 'post_password' => ''];
ob_start();
$negotiator->output_markdown_content();
$post_output = ob_get_clean();
check(str_contains($post_output, '# Public Post'), 'Post title rendered');
check(str_contains($post_output, 'Hi from markdown'), 'Post content rendered');

// Password protected post seen by an authenticated visitor.
$GLOBALS['test_posts_by_id'][2] = (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret', 'post_type' => 'post', 'post_content' => '<p>Secret body</p>', 'post_author' => 7];
$GLOBALS['test_auth_bypass'] = true;
$GLOBALS['post'] = (object) ['ID' => 2, 'post_password' => 'secret'];
ob_start();
$negotiator->output_markdown_content();
check(str_contains(ob_get_clean(), 'Secret body'), 'Authenticated visitor receives protected post');
$GLOBALS['test_auth_bypass'] = false;

// --- can_view_post -------------------------------------------------------------------

check($invoke($negotiator, 'can_view_post', 999) === false, 'Missing post not viewable');
check($invoke($negotiator, 'can_view_post', 3) === false, 'Draft not viewable');
$GLOBALS['test_options']['web_raidy_settings']['post_types'] = ['post'];
check($invoke($negotiator, 'can_view_post', 4) === false, 'Disallowed post type not viewable');
check($invoke($negotiator, 'can_view_post', 2) === false, 'Password protected post not viewable without authentication');
check($invoke($negotiator, 'can_view_post', 1) === true, 'Published public post viewable');

// --- get_markdown_content ---------------------------------------------------------------

$cacher = new WebRaidy\Cacher();

// Cache hit.
$GLOBALS['test_options']['web_raidy_settings']['cache_enabled'] = true;
$cacher->save_cache(1, '# Cached markdown');
check($invoke($negotiator, 'get_markdown_content', 1) === '# Cached markdown', 'Cached content served');

// Cache miss: generated and stored.
$GLOBALS['test_posts_by_id'][5] = (object) ['ID' => 5, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>Fresh body</p>', 'post_author' => 7];
$GLOBALS['test_titles'][5] = 'Fresh Post';
$fresh = $invoke($negotiator, 'get_markdown_content', 5);
check(str_contains($fresh, 'Fresh body'), 'Uncached content generated');
check($cacher->has_cache(5) === true, 'Generated content stored in cache');

// Caching disabled: nothing is stored.
$GLOBALS['test_options']['web_raidy_settings']['cache_enabled'] = false;
$GLOBALS['test_posts_by_id'][6] = (object) ['ID' => 6, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>No cache</p>', 'post_author' => 7];
$uncached = $invoke($negotiator, 'get_markdown_content', 6);
check(str_contains($uncached, 'No cache'), 'Content generated without caching');
check($cacher->has_cache(6) === false, 'Nothing stored when caching disabled');
// --- send_markdown_headers -----------------------------------------------------------------

$invoke($negotiator, 'send_markdown_headers');
$invoke($negotiator, 'send_markdown_headers', 1234);
check(true, 'Headers sent without error');

// --- Helper functions -------------------------------------------------------------------------

unset($GLOBALS['test_options']['web_raidy_settings']);
$defaults = WebRaidy\web_raidy_get_settings();
check($defaults['enabled'] === 1 && $defaults['post_types'] === ['post', 'page'] && $defaults['cache_enabled'] === true, 'Default settings returned when option missing');

$GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 0];
$merged = WebRaidy\web_raidy_get_settings();
check($merged['enabled'] === 0 && $merged['post_types'] === ['post', 'page'], 'Settings merged with defaults');

$GLOBALS['test_options']['web_raidy_settings'] = ['post_types' => 'not-an-array'];
check(WebRaidy\web_raidy_get_allowed_post_types() === ['post', 'page'], 'Invalid post types fall back to default');
$GLOBALS['test_options']['web_raidy_settings'] = ['post_types' => ['book']];
check(WebRaidy\web_raidy_get_allowed_post_types() === ['book'], 'Configured post types returned');

check(WebRaidy\web_raidy_user_can_view_password_protected(1) === true, 'Public post needs no password');
check(WebRaidy\web_raidy_user_can_view_password_protected(2) === false, 'Protected post requires password');

$text = WebRaidy\web_raidy_markdown_text('x [y] *z* `w` &lt;v&gt; &amp; u');
check(str_contains($text, '\[y\]'), 'Brackets escaped: ' . $text);
check(str_contains($text, '\*z\*'), 'Asterisks escaped');
check(str_contains($text, '\<v\>'), 'Angle brackets escaped');
check(str_contains($text, '& u'), 'Entities decoded');

check(WebRaidy\web_raidy_markdown_url('') === '', 'Empty URL yields empty string');
$url = WebRaidy\web_raidy_markdown_url('https://example.com/a(b)');
check(str_contains($url, 'web_raidy_format=markdown'), 'Markdown flag appended');
check(str_contains($url, '%28b%29'), 'Parentheses encoded');

echo "Negotiator tests passed.\n";