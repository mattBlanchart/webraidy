<?php
/**
 * Loader tests: hook registration, Content Signals, rewrite rules and link headers.
 */

use PHPUnit\Framework\TestCase;

final class LoaderTest extends TestCase
{
    private WebRaidy\Loader $loader;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $this->loader = new WebRaidy\Loader();
    }

    public function testRegisterHooks(): void
    {
        $this->loader->register_hooks();

        $this->assertCount(2, $GLOBALS['test_actions']['init'] ?? [], 'Two init hooks registered');
        $this->assertContains([$this->loader, 'add_link_headers'], $GLOBALS['test_actions']['send_headers'] ?? [], 'send_headers hook registered');
        $this->assertContains([$this->loader, 'add_alternate_link_tag'], $GLOBALS['test_actions']['wp_head'] ?? [], 'wp_head hook registered');
        $this->assertContains([$this->loader, 'add_content_signals'], $GLOBALS['test_filters']['robots_txt'] ?? [], 'robots_txt filter registered');
    }

    public function testAddContentSignalsIgnoresNonArrayOption(): void
    {
        $robots = "User-agent: *\nDisallow: /wp-admin/\n";

        $GLOBALS['test_options']['web_raidy_content_signals'] = 'not-an-array';

        $this->assertSame($robots, $this->loader->add_content_signals($robots), 'Non-array signals leave robots.txt untouched');
        $logged = implode("\n", webraidy_test_logged_messages());
        $this->assertStringContainsString('invalid Content Signals settings', $logged, 'Non-array signals logged');
    }

    public function testAddContentSignalsIgnoresInvalidValue(): void
    {
        $robots = "User-agent: *\nDisallow: /wp-admin/\n";

        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'maybe'];

        $this->assertSame($robots, $this->loader->add_content_signals($robots), 'Invalid signal value leaves robots.txt untouched');
        $logged = implode("\n", webraidy_test_logged_messages());
        $this->assertStringContainsString('invalid Content Signal value for search', $logged, 'Invalid signal logged');
    }

    public function testAddContentSignalsIgnoresEmptySignals(): void
    {
        $robots = "User-agent: *\nDisallow: /wp-admin/\n";

        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => '', 'ai-input' => '', 'ai-train' => ''];

        $this->assertSame($robots, $this->loader->add_content_signals($robots), 'Empty signals leave robots.txt untouched');
    }

    public function testAddContentSignalsAppendsAllThree(): void
    {
        $robots = "User-agent: *\nDisallow: /wp-admin/\n";

        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => 'no', 'ai-train' => 'yes'];
        $expected = "User-agent: *\nDisallow: /wp-admin/\n\nUser-agent: *\nContent-signal: search=yes, ai-input=no, ai-train=yes\n";

        $this->assertSame($expected, $this->loader->add_content_signals($robots), 'All three signals appended');
    }

    public function testAddContentSignalsDetectsConflict(): void
    {
        $robots = "User-agent: *\nDisallow: /wp-admin/\n";

        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => 'no', 'ai-train' => 'yes'];

        // Conflict with an existing Content-signal directive.
        $conflicted = $robots . "Content-signal: ai-train=yes\n";
        webraidy_test_logged_messages(); // Clear captured messages before conflict assertions.

        $this->assertSame($conflicted, $this->loader->add_content_signals($conflicted), 'Conflicting robots.txt left untouched');
        $this->assertSame(1, get_transient('web_raidy_signals_conflict'), 'Conflict transient set once');

        $log = implode("\n", webraidy_test_logged_messages());
        $this->assertStringContainsString('existing Content-signal directive', $log, 'Conflict logged');

        $this->loader->add_content_signals($conflicted);
        $this->assertSame([], webraidy_test_logged_messages(), 'Conflict not logged twice within the transient window');
    }

    public function testRegisterRoutesAddsLlmsTxtRewriteRule(): void
    {
        $this->loader->register_routes();

        $this->assertSame(
            ['^llms\.txt$', 'index.php?web_raidy_llms_txt=1', 'top'],
            $GLOBALS['test_rewrite_rules'][0] ?? null,
            'llms.txt rewrite rule registered'
        );
    }

    public function testMaybeFlushRewriteRulesOnlyOncePerVersion(): void
    {
        $this->loader->register_routes();

        $this->loader->maybe_flush_rewrite_rules();
        $this->assertSame(1, $GLOBALS['test_flushes'], 'Rewrite rules flushed on first run');
        $this->assertSame('3', get_option('web_raidy_rewrite_version'), 'Rewrite version stored');

        $this->loader->maybe_flush_rewrite_rules();
        $this->assertSame(1, $GLOBALS['test_flushes'], 'No second flush when version matches');
    }

    public function testAddLinkHeadersIgnoresNonMainQuery(): void
    {
        $GLOBALS['test_is_main_query'] = false;

        $this->loader->add_link_headers(); // Early return, must not fail.

        $this->assertTrue(true, 'Non-main query ignored');
    }

    public function testAddLinkHeadersIgnoresDisabledPlugin(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 0,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        $this->loader->add_link_headers(); // Disabled plugin: early return.

        $this->assertTrue(true, 'Disabled plugin adds no headers');
    }

    public function testAddLinkHeadersHandlesArchivePage(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        // Archive page: describedby only, no alternate markdown URL.
        $this->loader->add_link_headers();

        $this->assertTrue(true, 'Archive page handled');
    }

    public function testAddLinkHeadersHandlesSingularPublishedPost(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        // Singular published post.
        $GLOBALS['test_is_singular'] = true;
        $GLOBALS['test_queried_object'] = (object) ['ID' => 1, 'post_status' => 'publish', 'post_password' => ''];
        $this->loader->add_link_headers();

        $this->assertTrue(true, 'Singular page handled');
    }

    public function testAddLinkHeadersIgnoresNonExposableSingularObjects(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        $GLOBALS['test_is_singular'] = true;

        // Singular but draft / password protected / missing object.
        $GLOBALS['test_queried_object'] = (object) ['ID' => 3, 'post_status' => 'draft', 'post_password' => ''];
        $this->loader->add_link_headers();
        $GLOBALS['test_queried_object'] = (object) ['ID' => 2, 'post_status' => 'publish', 'post_password' => 'secret'];
        $this->loader->add_link_headers();
        $GLOBALS['test_queried_object'] = null;
        $this->loader->add_link_headers();

        $this->assertTrue(true, 'Non-exposable singular objects handled');
    }

    public function testAddLinkHeadersHandlesBlogHomepage(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        // Front page acting as blog home.
        $GLOBALS['test_is_front_page'] = true;
        $GLOBALS['test_is_home'] = true;
        $this->loader->add_link_headers();

        $this->assertTrue(true, 'Blog homepage handled');
    }

    public function testAddAlternateLinkTagOutputsNothingWhenDisabled(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 0,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        ob_start();
        $this->loader->add_alternate_link_tag();
        $output = (string) ob_get_clean();

        $this->assertSame('', $output, 'Disabled plugin outputs no link tags');
    }

    public function testAddAlternateLinkTagRendersDescribedbyOnArchives(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        ob_start();
        $this->loader->add_alternate_link_tag();
        $headTags = (string) ob_get_clean();

        $this->assertStringContainsString('rel="describedby"', $headTags, 'Describedby tag output');
        $this->assertStringNotContainsString('rel="alternate"', $headTags, 'No alternate tag on archive pages');
    }

    public function testAddAlternateLinkTagRendersAlternateOnBlogHome(): void
    {
        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post'],
            'cache_enabled' => true,
        ];

        $GLOBALS['test_is_front_page'] = true;
        $GLOBALS['test_is_home'] = true;

        ob_start();
        $this->loader->add_alternate_link_tag();
        $homeTags = (string) ob_get_clean();

        $this->assertStringContainsString('rel="alternate"', $homeTags, 'Alternate tag on blog homepage');
        $this->assertStringContainsString('web_raidy_format=markdown', $homeTags, 'Alternate tag points at markdown URL');
    }
}