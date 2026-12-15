<?php
/**
 * Content negotiator tests: Accept header handling, markdown output and helpers.
 */

use PHPUnit\Framework\TestCase;

final class NegotiatorTest extends TestCase
{
    private WebRaidy\Content_Negotiator $negotiator;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        // Baseline settings active for most negotiator tests.
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => false,
        ];

        $this->negotiator = new WebRaidy\Content_Negotiator();
        $GLOBALS['wp_query'] = new WP_Query([]);
    }

    /**
     * Invoke a private Content_Negotiator method.
     */
    private function invoke(string $method, mixed ...$args): mixed
    {
        $reflection = new ReflectionMethod($this->negotiator, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($this->negotiator, $args);
    }

    public function testInitRegistersHooks(): void
    {
        $this->negotiator->init();

        $this->assertContains(
            [$this->negotiator, 'check_accept_header'],
            $GLOBALS['test_actions']['template_redirect'] ?? [],
            'template_redirect hook registered'
        );
        $this->assertContains(
            [$this->negotiator, 'output_markdown_content'],
            $GLOBALS['test_actions']['web_raidy_output_markdown'] ?? [],
            'Output action registered'
        );
    }

    public function testCheckAcceptHeaderIgnoresNonMainQuery(): void
    {
        // Not the main query.
        $GLOBALS['test_is_main_query'] = false;

        ob_start();
        $this->negotiator->check_accept_header();
        $output = (string) ob_get_clean();

        $this->assertSame('', $output, 'Non-main query ignored');
        $this->assertSame([], $GLOBALS['test_status_headers'], 'No status header for non-main query');
    }

    public function testCheckAcceptHeaderIgnoresDisabledPlugin(): void
    {
        // Plugin disabled.
        $GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;

        ob_start();
        $this->negotiator->check_accept_header();

        $this->assertSame('', (string) ob_get_clean(), 'Disabled plugin serves nothing');
    }

    public function testCheckAcceptHeaderIgnoresNonSingularPages(): void
    {
        // Not a singular page and not the blog home.
        $_SERVER['HTTP_ACCEPT'] = 'text/markdown';

        ob_start();
        $this->negotiator->check_accept_header();

        $this->assertSame('', (string) ob_get_clean(), 'Non-singular pages ignored');
    }

    public function testCheckAcceptHeaderIgnoresHtmlOnlyAcceptHeader(): void
    {
        // Singular but no markdown requested.
        $GLOBALS['test_is_singular'] = true;
        $_SERVER['HTTP_ACCEPT'] = 'text/html';

        ob_start();
        $this->negotiator->check_accept_header();

        $this->assertSame('', (string) ob_get_clean(), 'HTML-only Accept header serves nothing');
    }

    public function testServesMarkdownViaGetFlag(): void
    {
        // The full paths call exit, so run in a child process.
        $negotiatorPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-content-negotiator.php', true);

        $subprocessBody = <<<'PHP'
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
            "require_once " . $negotiatorPath . ";\n" . $subprocessBody . "\n\$_GET['web_raidy_format'] = 'markdown';\n\$negotiator->check_accept_header();"
        );

        $this->assertSame(0, $result['status'], 'Subprocess exited cleanly for GET flag');
        $this->assertStringContainsString('MARKDOWN-SERVED', $result['output'], 'Markdown served via GET flag');
        $this->assertStringContainsString('CHECK-REGISTERED:0', $result['output'], 'Hook removed before serving (GET flag)');
    }

    public function testServesMarkdownViaAcceptHeader(): void
    {
        $negotiatorPath = var_export(dirname(__DIR__) . '/includes/class-web-raidy-content-negotiator.php', true);

        $subprocessBody = <<<'PHP'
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

        // Accept header negotiation.
        $result = webraidy_test_subprocess(
            "require_once " . $negotiatorPath . ";\n" . $subprocessBody . "\n\$_SERVER['HTTP_ACCEPT'] = 'text/markdown;q=0.9';\n\$negotiator->check_accept_header();"
        );

        $this->assertSame(0, $result['status'], 'Subprocess exited cleanly for Accept header');
        $this->assertStringContainsString('MARKDOWN-SERVED', $result['output'], 'Markdown served via Accept header');
        $this->assertStringContainsString('CHECK-REGISTERED:0', $result['output'], 'Hook removed before serving (Accept)');
    }

    public function testOutputMarkdownContentRendersBlogHomepage(): void
    {
        $GLOBALS['test_is_front_page'] = true;
        $GLOBALS['test_is_home'] = true;

        ob_start();
        $this->negotiator->output_markdown_content();
        $homeOutput = (string) ob_get_clean();

        $this->assertStringStartsWith("# Example & Co\n", $homeOutput, 'Homepage markdown heading');
        $this->assertStringContainsString(
            '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)',
            $homeOutput,
            'Homepage lists public posts'
        );
        $this->assertStringNotContainsString('Hidden post', $homeOutput, 'Homepage hides non-public posts');
    }

    public function testOutputMarkdownContentReturns404ForMissingPost(): void
    {
        // Missing global post.
        $GLOBALS['post'] = null;
        $this->negotiator->output_markdown_content();

        $this->assertSame(404, end($GLOBALS['test_status_headers']), 'Missing post returns 404');
    }

    public function testOutputMarkdownContentReturns403ForDraftPost(): void
    {
        // Post the visitor cannot view (draft).
        $GLOBALS['test_posts_by_id'][3] = (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => '', 'post_type' => 'post'];
        $GLOBALS['post'] = (object) ['ID' => 3];

        $this->negotiator->output_markdown_content();

        $this->assertSame(403, end($GLOBALS['test_status_headers']), 'Draft post returns 403');
    }

    public function testOutputMarkdownContentRendersPublishedPost(): void
    {
        // Published post: generated through the converter.
        $GLOBALS['test_posts_by_id'][1] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>Hi from markdown</p>', 'post_author' => 7];
        $GLOBALS['test_titles'][1] = 'Public Post';
        $GLOBALS['post'] = (object) ['ID' => 1, 'post_password' => ''];

        ob_start();
        $this->negotiator->output_markdown_content();
        $postOutput = (string) ob_get_clean();

        $this->assertStringContainsString('# Public Post', $postOutput, 'Post title rendered');
        $this->assertStringContainsString('Hi from markdown', $postOutput, 'Post content rendered');
    }

    public function testOutputMarkdownContentServesProtectedPostToAuthenticatedVisitor(): void
    {
        // Password protected post seen by an authenticated visitor.
        $GLOBALS['test_posts_by_id'][2] = (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret', 'post_type' => 'post', 'post_content' => '<p>Secret body</p>', 'post_author' => 7];
        $GLOBALS['test_auth_bypass'] = true;
        $GLOBALS['post'] = (object) ['ID' => 2, 'post_password' => 'secret'];

        ob_start();
        $this->negotiator->output_markdown_content();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('Secret body', $output, 'Authenticated visitor receives protected post');
    }

    public function testCanViewPostRules(): void
    {
        $GLOBALS['test_posts_by_id'][1] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post'];
        $GLOBALS['test_posts_by_id'][2] = (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret', 'post_type' => 'post'];
        $GLOBALS['test_posts_by_id'][3] = (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => '', 'post_type' => 'post'];
        $GLOBALS['test_posts_by_id'][4] = (object) ['ID' => 4, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'private_book'];

        $this->assertFalse($this->invoke('can_view_post', 999), 'Missing post not viewable');
        $this->assertFalse($this->invoke('can_view_post', 3), 'Draft not viewable');
        $this->assertFalse($this->invoke('can_view_post', 4), 'Disallowed post type not viewable');
        $this->assertFalse($this->invoke('can_view_post', 2), 'Password protected post not viewable without authentication');
        $this->assertTrue($this->invoke('can_view_post', 1), 'Published public post viewable');
    }

    public function testGetMarkdownContentServesCachedContent(): void
    {
        $GLOBALS['test_options']['web_raidy_settings']['cache_enabled'] = true;
        $GLOBALS['test_posts_by_id'][1] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>Hi from markdown</p>', 'post_author' => 7];
        $GLOBALS['test_titles'][1] = 'Public Post';

        $cacher = new WebRaidy\Cacher();
        $cacher->save_cache(1, '# Cached markdown');

        $this->assertSame('# Cached markdown', $this->invoke('get_markdown_content', 1), 'Cached content served');
    }

    public function testGetMarkdownContentGeneratesAndStoresOnCacheMiss(): void
    {
        $GLOBALS['test_options']['web_raidy_settings']['cache_enabled'] = true;
        $GLOBALS['test_posts_by_id'][5] = (object) ['ID' => 5, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>Fresh body</p>', 'post_author' => 7];
        $GLOBALS['test_titles'][5] = 'Fresh Post';

        $fresh = (string) $this->invoke('get_markdown_content', 5);

        $this->assertStringContainsString('Fresh body', $fresh, 'Uncached content generated');

        $cacher = new WebRaidy\Cacher();
        $this->assertTrue($cacher->has_cache(5), 'Generated content stored in cache');
    }

    public function testGetMarkdownContentSkipsStorageWhenCachingDisabled(): void
    {
        $GLOBALS['test_options']['web_raidy_settings']['cache_enabled'] = false;
        $GLOBALS['test_posts_by_id'][6] = (object) ['ID' => 6, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post', 'post_content' => '<p>No cache</p>', 'post_author' => 7];

        $uncached = (string) $this->invoke('get_markdown_content', 6);

        $this->assertStringContainsString('No cache', $uncached, 'Content generated without caching');

        $cacher = new WebRaidy\Cacher();
        $this->assertFalse($cacher->has_cache(6), 'Nothing stored when caching disabled');
    }

    public function testSendMarkdownHeadersDoesNotError(): void
    {
        $this->invoke('send_markdown_headers');
        $this->invoke('send_markdown_headers', 1234);

        $this->assertTrue(true, 'Headers sent without error');
    }

    // --- Helper functions -------------------------------------------------------------------------

    public function testSettingsHelperFunctions(): void
    {
        unset($GLOBALS['test_options']['web_raidy_settings']);

        $defaults = WebRaidy\web_raidy_get_settings();
        $this->assertSame(1, $defaults['enabled']);
        $this->assertSame(['post', 'page'], $defaults['post_types']);
        $this->assertTrue($defaults['cache_enabled'], 'Default settings returned when option missing');

        $GLOBALS['test_options']['web_raidy_settings'] = ['enabled' => 0];
        $merged = WebRaidy\web_raidy_get_settings();
        $this->assertSame(0, $merged['enabled']);
        $this->assertSame(['post', 'page'], $merged['post_types'], 'Settings merged with defaults');

        $GLOBALS['test_options']['web_raidy_settings'] = ['post_types' => 'not-an-array'];
        $this->assertSame(['post', 'page'], WebRaidy\web_raidy_get_allowed_post_types(), 'Invalid post types fall back to default');

        $GLOBALS['test_options']['web_raidy_settings'] = ['post_types' => ['book']];
        $this->assertSame(['book'], WebRaidy\web_raidy_get_allowed_post_types(), 'Configured post types returned');
    }

    public function testPasswordProtectionHelper(): void
    {
        $GLOBALS['test_posts_by_id'][1] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => '', 'post_type' => 'post'];
        $GLOBALS['test_posts_by_id'][2] = (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret', 'post_type' => 'post'];

        $this->assertTrue(WebRaidy\web_raidy_user_can_view_password_protected(1), 'Public post needs no password');
        $this->assertFalse(WebRaidy\web_raidy_user_can_view_password_protected(2), 'Protected post requires password');
    }

    public function testMarkdownTextEscaping(): void
    {
        $text = WebRaidy\web_raidy_markdown_text('x [y] *z* `w` &lt;v&gt; &amp; u');

        $this->assertStringContainsString('\[y\]', $text, 'Brackets escaped: ' . $text);
        $this->assertStringContainsString('\*z\*', $text, 'Asterisks escaped');
        $this->assertStringContainsString('\\<v\\>', $text, 'Angle brackets escaped');
        $this->assertStringContainsString('& u', $text, 'Entities decoded');
    }

    public function testMarkdownUrlEncoding(): void
    {
        $this->assertSame('', WebRaidy\web_raidy_markdown_url(''), 'Empty URL yields empty string');

        $url = WebRaidy\web_raidy_markdown_url('https://example.com/a(b)');
        $this->assertStringContainsString('web_raidy_format=markdown', $url, 'Markdown flag appended');
        $this->assertStringContainsString('%28b%29', $url, 'Parentheses encoded');
    }
}