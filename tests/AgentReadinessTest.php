<?php
/**
 * Agent readiness tests: content negotiation, llms.txt index generation,
 * robots.txt Content Signals and admin settings sanitization.
 */

use PHPUnit\Framework\TestCase;

final class AgentReadinessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $GLOBALS['test_options']['web_raidy_settings'] = [
            'enabled' => 1,
            'post_types' => ['post', 'book', 'private_book'],
            'cache_enabled' => true,
        ];
    }

    public function testMarkdownAcceptHeaderNegotiation(): void
    {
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
            $this->assertSame($expected, $accept->invoke($negotiator, $header), 'Accept: ' . $header);
        }
    }

    public function testLlmsTxtIndexListsPublicPosts(): void
    {
        $indexGenerator = new WebRaidy\LLMS_Index();
        $indexMethod = new ReflectionMethod($indexGenerator, 'get_llms_txt');
        $indexMethod->setAccessible(true);
        $index = (string) $indexMethod->invoke($indexGenerator);

        $this->assertStringStartsWith("# Example & Co\n\n> A public site\n", $index, 'Invalid index heading');
        $this->assertStringContainsString(
            '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)',
            $index,
            'Public link missing'
        );
        $this->assertStringNotContainsString('Hidden post', $index, 'Index contains non-public content');
        $this->assertSame(['post', 'book'], $GLOBALS['test_query_args']['post_type'] ?? null, 'Private type queried');
        $this->assertFalse($GLOBALS['test_query_args']['has_password'] ?? null, 'Password protection filter missing');
        $this->assertSame(100, $GLOBALS['test_query_args']['posts_per_page'] ?? null, 'Index limit missing');
    }

    public function testLlmsTxtIndexOmitsLinksWhenDisabled(): void
    {
        $indexGenerator = new WebRaidy\LLMS_Index();
        $indexMethod = new ReflectionMethod($indexGenerator, 'get_llms_txt');
        $indexMethod->setAccessible(true);

        $GLOBALS['test_options']['web_raidy_settings']['enabled'] = 0;

        $this->assertStringNotContainsString('](', (string) $indexMethod->invoke($indexGenerator), 'Disabled Markdown still advertised');
    }

    public function testHomeMarkdownListsPublicPosts(): void
    {
        $negotiator = new WebRaidy\Content_Negotiator();
        $homeMethod = new ReflectionMethod($negotiator, 'get_home_markdown');
        $homeMethod->setAccessible(true);

        $GLOBALS['test_options']['web_raidy_settings']['post_types'] = ['post'];
        $home = (string) $homeMethod->invoke($negotiator, (object) ['posts' => $GLOBALS['test_posts']]);

        $this->assertStringContainsString(
            '- [A \[public\] post](https://example.com/post%281%29?web_raidy_format=markdown)',
            $home,
            'Homepage link missing'
        );
        $this->assertStringNotContainsString('Hidden post', $home, 'Homepage contains non-public content');
    }

    public function testLoaderRegistersRobotsTxtFilter(): void
    {
        $loader = new WebRaidy\Loader();
        $loader->register_hooks();

        $this->assertArrayHasKey('robots_txt', $GLOBALS['test_filters'], 'robots.txt filter is not registered');
    }

    public function testAddContentSignalsLeavesDefaultPolicyUntouched(): void
    {
        $loader = new WebRaidy\Loader();
        $robots = "User-agent: *\nDisallow: /wp-admin/\nSitemap: https://example.com/sitemap.xml\n";

        $this->assertSame($robots, $loader->add_content_signals($robots), 'Default policy changed robots.txt');
    }

    public function testAddContentSignalsAppendsConfiguredSignalsAndDetectsConflict(): void
    {
        $loader = new WebRaidy\Loader();
        $robots = "User-agent: *\nDisallow: /wp-admin/\nSitemap: https://example.com/sitemap.xml\n";

        $GLOBALS['test_options']['web_raidy_content_signals'] = ['search' => 'yes', 'ai-input' => '', 'ai-train' => 'no'];
        $expected = rtrim($robots, "\r\n") . "\n\nUser-agent: *\nContent-signal: search=yes, ai-train=no\n";

        $this->assertSame($expected, $loader->add_content_signals($robots), 'Configured signals not added correctly');

        $existing = $robots . "Content-signal: ai-train=yes\n";
        $this->assertSame($existing, $loader->add_content_signals($existing), 'Existing signals were modified');
        $this->assertSame(1, get_transient('web_raidy_signals_conflict'), 'Signal conflict not reported');
    }
}