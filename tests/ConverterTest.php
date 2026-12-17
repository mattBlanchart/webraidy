<?php
/**
 * Converter tests: HTML cleaning and HTML-to-Markdown conversion.
 */

use PHPUnit\Framework\TestCase;

final class ConverterTest extends TestCase
{
    private WebRaidy\Converter $converter;

    protected function setUp(): void
    {
        parent::setUp();

        webraidy_test_reset();

        $this->converter = new WebRaidy\Converter();
    }

    /**
     * Invoke a private Converter method.
     */
    private function invoke(string $method, mixed ...$args): mixed
    {
        $reflection = new ReflectionMethod($this->converter, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($this->converter, $args);
    }

    /**
     * Parse an HTML fragment and return its first element child of <body>.
     */
    private function element(string $html): DOMElement
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<body>' . $html . '</body>');
        libxml_clear_errors();

        foreach ($dom->getElementsByTagName('body')->item(0)->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return $child;
            }
        }

        throw new RuntimeException('No element found in fragment: ' . $html);
    }

    private function md(string $html): string
    {
        return trim((string) $this->invoke('html_to_markdown_native', $html));
    }

    private function clean(string $html): string
    {
        return (string) $this->invoke('clean_html_for_llm', $html);
    }

    // --- get_post_html ----------------------------------------------------------

    public function testGetPostHtmlReturnsEmptyForMissingPost(): void
    {
        $this->assertSame('', $this->converter->get_post_html(999));
    }

    public function testGetPostHtmlReturnsContent(): void
    {
        $GLOBALS['test_posts_by_id'][42] = (object) [
            'ID' => 42,
            'post_content' => '<p>Hello world</p>',
            'post_author' => 7,
            'post_type' => 'book',
            'post_status' => 'publish',
        ];

        $this->assertSame('<p>Hello world</p>', $this->converter->get_post_html(42));
    }

    public function testConvertToMarkdownReturnsEmptyForMissingPost(): void
    {
        $this->assertSame('', $this->converter->convert_to_markdown(999));
    }

    // --- html_to_markdown_native --------------------------------------------------

    public function testHeadingConversion(): void
    {
        $this->assertSame('# One', $this->md('<h1>One</h1>'));
        $this->assertSame('## Two', $this->md('<h2>Two</h2>'));
        $this->assertSame('### Three', $this->md('<h3>Three</h3>'));
        $this->assertSame('#### Four', $this->md('<h4>Four</h4>'));
        $this->assertSame('##### Five', $this->md('<h5>Five</h5>'));
        $this->assertSame('###### Six', $this->md('<h6>Six</h6>'));
    }

    public function testInlineEmphasisConversion(): void
    {
        $this->assertSame(
            'Hello **bold** and _italic_',
            $this->md('<p>Hello <strong>bold</strong> and <em>italic</em></p>'),
            'Inline emphasis in paragraph'
        );
        $this->assertSame('**b** _i_', $this->md('<p><b>b</b> <i>i</i></p>'), 'Bold/italic short tags');
    }

    public function testHorizontalRuleAndLineBreaks(): void
    {
        $this->assertSame('---', $this->md('<hr>'), 'Horizontal rule');
        $this->assertSame("  \n", (string) $this->invoke('process_node', $this->element('<br>')), 'Line break');
    }

    public function testListConversion(): void
    {
        $this->assertSame("- One\n- Two", $this->md('<ul><li>One</li><li>Two</li></ul>'), 'Unordered list');
        $this->assertSame("3. C\n4. D", $this->md('<ol start="3"><li>C</li><li>D</li></ol>'), 'Ordered list with start attribute');
        $this->assertSame('', $this->md('<ul></ul>'), 'Empty list yields nothing');
    }

    public function testBlockquoteAndCodeBlocks(): void
    {
        $this->assertSame('> quoted', $this->md('<blockquote>quoted</blockquote>'), 'Blockquote');
        $this->assertSame(
            "```\n" . '$x = 1;' . "\n```",
            $this->md('<pre><code>' . '$x = 1;' . '</code></pre>'),
            'Code block'
        );
        $this->assertStringContainsString('`a\`b`', $this->md('<p>Use <code>a`b</code> inline</p>'), 'Inline code escapes backticks');
        $this->assertSame('', (string) $this->invoke('process_node', $this->element('<code></code>')), 'Empty inline code yields nothing');
    }

    public function testLinkConversion(): void
    {
        $this->assertSame('[Text](/link)', $this->md('<p><a href="/link">Text</a></p>'), 'Link conversion');
        $this->assertSame('plain text', $this->md('<p><a>plain text</a></p>'), 'Anchor without href keeps text');
        $this->assertSame('/x', $this->md('<p><a href="/x"></a></p>'), 'Empty anchor falls back to href');
        $this->assertSame('[already](/z)', $this->md('<p><a href="/y">[already](/z)</a></p>'), 'Markdown link is not double wrapped');
    }

    public function testImageConversion(): void
    {
        $this->assertSame('![Pic](/i.png)', $this->md('<img src="/i.png" alt="Pic">'), 'Image conversion');
        $this->assertSame('', $this->md('<img alt="no source">'), 'Image without src yields nothing');
    }

    public function testTableConversion(): void
    {
        $withFooter = '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1|2</td><td>3</td></tr></tbody><tfoot><tr><td>f</td><td>g</td></tr></tfoot></table>';
        $simple = '<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1|2</td><td>3</td></tr></tbody></table>';

        $this->assertStringContainsString('| A | B |', $this->md($withFooter), 'Table header row');
        $this->assertStringContainsString('| --- | --- |', $this->md($simple), 'Table separator row');
        $this->assertStringContainsString('| 1\|2 | 3 |', $this->md($simple), 'Table pipes escaped');
        $this->assertStringContainsString(
            '| 1 |  |',
            $this->md('<table><tr><th>A</th><th>B</th></tr><tr><td>1</td></tr></table>'),
            'Ragged table rows padded'
        );
        $this->assertSame('', (string) $this->invoke('convert_table_to_markdown', $this->element('<table></table>')), 'Empty table yields nothing');
    }

    public function testHtmlEntitiesDecoded(): void
    {
        $this->assertSame('café & crème', $this->md('<p>caf&eacute; &amp; cr&egrave;me</p>'));
    }

    public function testContainerHandling(): void
    {
        $this->assertSame(
            'inline **mix**',
            $this->md('<div><span>inline <b>mix</b></span></div>'),
            'Inline container joined with spaces'
        );
        $this->assertSame(
            "First\n\nSecond",
            $this->md('<section><p>First</p><p>Second</p></section>'),
            'Block children separated by blank lines'
        );

        // Mixed block containers: direct text, comments and paragraphs.
        $this->assertSame(
            "loose text\n\npara",
            $this->md('<div>loose text<p>para</p><!-- ignore --></div>'),
            'Mixed container content converted'
        );
    }

    public function testCommentNodesIgnored(): void
    {
        // Non-element nodes passed directly to process_node yield nothing.
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<body><!-- comment only --></body>');
        libxml_clear_errors();

        $this->assertSame(
            '',
            (string) $this->invoke('process_node', $dom->getElementsByTagName('body')->item(0)->firstChild),
            'Comment nodes ignored'
        );
    }

    // --- clean_html_for_llm -------------------------------------------------------

    public function testCleanHtmlRemovesJunkElements(): void
    {
        $dirty = '<div>'
            . '<script>evil()</script>'
            . '<style>.x{color:red}</style>'
            . '<noscript>no-js</noscript>'
            . '<nav>menu items</nav>'
            . '<aside>sidebar</aside>'
            . '<p id="comments">comment list</p>'
            . '<div class="social-share">share me</div>'
            . '<div class="ad-banner">ADVERT</div>'
            . '<div class="tracking-pixel">TRACKED</div>'
            . '<div class="analytics-box">ANALYTICS</div>'
            . '<header>page header</header>'
            . '<footer>page footer</footer>'
            . '<footer class="entry-footer">kept footer</footer>'
            . '<p>keep me</p>'
            . '</div>';

        $cleaned = $this->clean($dirty);

        $this->assertStringNotContainsString('evil()', $cleaned, 'Script tags removed');
        $this->assertStringNotContainsString('color:red', $cleaned, 'Style tags removed');
        $this->assertStringNotContainsString('no-js', $cleaned, 'Noscript removed');
        $this->assertStringNotContainsString('menu items', $cleaned, 'Nav removed');
        $this->assertStringNotContainsString('sidebar', $cleaned, 'Aside removed');
        $this->assertStringNotContainsString('comment list', $cleaned, 'Comments section removed');

        // Class-named blocks are intentionally PRESERVED: matching elements by
        // class name destroyed legitimate content ("heADing", "shADow") without
        // catching real ad units. Only structural junk is removed above.
        $this->assertStringContainsString('share me', $cleaned, 'Class-named block kept (no name guessing)');
        $this->assertStringContainsString('ADVERT', $cleaned, 'Class-named block kept (no name guessing)');
        $this->assertStringContainsString('TRACKED', $cleaned, 'Class-named block kept (no name guessing)');
        $this->assertStringContainsString('ANALYTICS', $cleaned, 'Class-named block kept (no name guessing)');

        $this->assertStringNotContainsString('page header', $cleaned, 'Plain header removed');
        $this->assertStringNotContainsString('page footer', $cleaned, 'Plain footer removed');
        $this->assertStringContainsString('kept footer', $cleaned, 'Entry footer preserved');
        $this->assertStringContainsString('keep me', $cleaned, 'Content preserved');
    }

    public function testCleanHtmlPreservesRealThemeMarkup(): void
    {
        // Class names taken from live Avada, Elementor, Kadence and Blocksy pages.
        // Each contains the substring "ad" inside an ordinary word ("heading",
        // "shadow", "lazyload"), which previously caused silent deletion.
        $dirty = '<div>'
            . '<h3 class="elementor-heading-title elementor-size-default">Real heading</h3>'
            . '<p class="subhead">Subheading text that must survive</p>'
            . '<img class="wp-image-1824 lazyload" src="/a.png" alt="A">'
            . '<div class="fusion-column-wrapper fusion-column-has-shadow"><p>Builder column body</p></div>'
            . '<div class="kt-accordion-header-wrap"><p>Kadence accordion text</p></div>'
            . '<script>evil()</script>'
            . '</div>';

        $cleaned = $this->clean($dirty);

        $this->assertStringContainsString('Real heading', $cleaned, 'Elementor heading preserved');
        $this->assertStringContainsString('Subheading text that must survive', $cleaned, 'subhead preserved');
        $this->assertStringContainsString('/a.png', $cleaned, 'lazyload image preserved');
        $this->assertStringContainsString('Builder column body', $cleaned, 'has-shadow wrapper preserved');
        $this->assertStringContainsString('Kadence accordion text', $cleaned, 'accordion header preserved');
        $this->assertStringNotContainsString('evil()', $cleaned, 'Scripts still removed');
    }

    public function testConvertToMarkdownLogsWhenCleaningDestroysContent(): void
    {
        // A large inline script dominates a short post: structural removal takes
        // most characters, so the watchdog must report it.
        $GLOBALS['test_posts_by_id'][77] = (object) [
            'ID' => 77,
            'post_content' => '<p>' . str_repeat('Real content here. ', 8) . '</p>'
                . '<script>var payload = "' . str_repeat('x', 600) . '";</script>',
            'post_author' => 7,
            'post_type' => 'book',
            'post_status' => 'publish',
        ];

        $this->converter->convert_to_markdown(77);

        $warnings = array_values(array_filter(
            webraidy_test_logged_messages(),
            fn ($message) => str_contains($message, 'cleaning removed')
        ));

        $this->assertCount(1, $warnings, 'Content-loss warning logged');
        $this->assertStringContainsString('post #77', $warnings[0], 'Warning identifies the post');
    }

    public function testConvertToMarkdownStaysQuietForNormalContent(): void
    {
        $GLOBALS['test_posts_by_id'][78] = (object) [
            'ID' => 78,
            'post_content' => '<p>' . str_repeat('Meaningful article text. ', 20) . '</p>',
            'post_author' => 7,
            'post_type' => 'book',
            'post_status' => 'publish',
        ];

        $this->converter->convert_to_markdown(78);

        $warnings = array_filter(
            webraidy_test_logged_messages(),
            fn ($message) => str_contains($message, 'cleaning removed')
        );

        $this->assertSame([], $warnings, 'No warning for ordinary content');
    }

    public function testCleanHtmlHandlesAnchorsAndImages(): void
    {
        $cleaned = $this->clean('<p><a href="">plain link</a></p>');
        $this->assertStringNotContainsString('<a', $cleaned, 'Empty-href anchor unwrapped');
        $this->assertStringContainsString('plain link', $cleaned);

        $cleaned = $this->clean('<p><a>no attribute</a></p>');
        $this->assertStringContainsString('no attribute', $cleaned, 'Anchor without href attribute left intact by cleaner');

        $cleaned = $this->clean('<p><a href="/u">Text</a></p>');
        $this->assertStringContainsString('[Text](/u)', $cleaned, 'Anchor with href converted to markdown text');

        $cleaned = $this->clean('<p><img alt="missing source"></p>');
        $this->assertStringNotContainsString('<img', $cleaned, 'Image without src removed');

        $cleaned = $this->clean('<p><img src="/a.png" alt="A"></p>');
        $this->assertStringContainsString('![A](/a.png)', $cleaned, 'Image converted to markdown text');

        $cleaned = $this->clean('<p><a href="/u"><strong>Bold</strong> link</a></p>');
        $this->assertStringContainsString('[Bold link](/u)', $cleaned, 'Nested markup inside anchors is flattened');
    }

    // --- post_process_markdown ----------------------------------------------------

    public function testPostProcessMarkdownEdgeCases(): void
    {
        $postprocess = function (string $markdown, int $postId): string {
            return (string) $this->invoke('post_process_markdown', $markdown, $postId);
        };

        $this->assertSame('', $postprocess('', 42), 'Empty markdown stays empty');
        $this->assertSame('Keep me', $postprocess('Keep me', 999), 'Missing post leaves markdown untouched');
    }

    public function testPostProcessMarkdownDeduplicatesTitle(): void
    {
        $GLOBALS['test_titles'][43] = 'Dup';
        $GLOBALS['test_posts_by_id'][43] = (object) [
            'ID' => 43,
            'post_content' => '',
            'post_author' => 7,
            'post_type' => 'post',
        ];

        $deduped = (string) $this->invoke('post_process_markdown', "# Dup\n\nBody text", 43);

        $this->assertSame(1, substr_count($deduped, '# Dup'), 'Duplicated H1 title removed');
        $this->assertStringContainsString('Body text', $deduped, 'Body preserved after dedupe');

        $GLOBALS['test_author_name'] = '';
        $this->assertStringNotContainsString(
            '**Auteur :**',
            (string) $this->invoke('post_process_markdown', 'X', 43),
            'Empty author omitted'
        );
    }

    // --- Full pipeline -------------------------------------------------------------

    public function testFullPipeline(): void
    {
        $GLOBALS['test_titles'][42] = 'Guide Complet';
        $GLOBALS['test_permalinks'][42] = 'https://example.com/guide';
        $GLOBALS['test_categories'] = [['name' => 'News'], ['name' => 'Tech']];
        $GLOBALS['test_tags'] = [['name' => 'php']];
        $GLOBALS['test_mod_date'] = '2024-06-01T12:00:00+00:00';
        $GLOBALS['test_posts_by_id'][42] = (object) [
            'ID' => 42,
            'post_content' => '<h2>Intro</h2><p>Text with <a href="/go">link</a>.</p><ul><li>Item one</li></ul><script>bad()</script>',
            'post_author' => 7,
            // The pipeline asserts a "**Type :** Book" metadata line, so the
            // fixture must use a book post (as the pre-PHPUnit suite did).
            'post_type' => 'book',
        ];

        $output = $this->converter->convert_to_markdown(42);

        $this->assertStringStartsWith("# Guide Complet\n", $output, 'Pipeline starts with title');
        $this->assertStringContainsString('**Auteur :** Jane Author', $output, 'Author metadata present');
        $this->assertStringContainsString('**Date de publication :** 2024-01-01T00:00:00+00:00', $output, 'Publication date present');
        $this->assertStringContainsString('**Date de modification :** 2024-06-01T12:00:00+00:00', $output, 'Modification date present when different');
        $this->assertStringContainsString('**Type :** Book', $output, 'Post type present');
        $this->assertStringContainsString('**Catégories :** News, Tech', $output, 'Categories present');
        $this->assertStringContainsString('**Mots-clés :** php', $output, 'Tags present');
        $this->assertStringContainsString('## Intro', $output, 'Heading converted in pipeline');
        $this->assertStringContainsString('[link](/go)', $output, 'Link converted in pipeline');
        $this->assertStringContainsString('- Item one', $output, 'List converted in pipeline');
        $this->assertStringNotContainsString('bad()', $output, 'Script removed in pipeline');
        $this->assertStringContainsString('**URL canonique :** https://example.com/guide', $output, 'Canonical URL present');

        // Modification date is omitted when identical to the publication date.
        $GLOBALS['test_mod_date'] = $GLOBALS['test_pub_date'];
        $this->assertStringNotContainsString(
            'Date de modification',
            $this->converter->convert_to_markdown(42),
            'Modification date omitted when identical'
        );
    }

    // --- Raw UTF-8 content (regression: HTML-ENTITIES is a no-op on PHP 8.2+) -------

    public function testUtf8ContentPreservedInMarkdown(): void
    {
        $this->assertSame('café crème — naïve', $this->md('<p>café crème — naïve</p>'), 'Accented characters preserved');
        $this->assertSame("## 中文 タイトル 🌍", $this->md('<h2>中文 タイトル 🌍</h2>'), 'CJK and emoji preserved in headings');
    }

    public function testCleanerPreservesUtf8Text(): void
    {
        // The cleaner re-serializes non-ASCII as HTML entities; decoding must round-trip.
        $cleaned = $this->clean('<p>Ça va ? Oui — merci!</p>');

        $this->assertStringContainsString(
            'Ça va ? Oui — merci!',
            html_entity_decode($cleaned, ENT_QUOTES, 'UTF-8'),
            'Cleaner preserves UTF-8 text'
        );
    }

    public function testPipelinePreservesUtf8Content(): void
    {
        $GLOBALS['test_posts_by_id'][44] = (object) [
            'ID' => 44,
            'post_content' => '<p>Été 2024 : ça a marché 🎉</p>',
            'post_author' => 7,
            'post_type' => 'post',
        ];
        $GLOBALS['test_titles'][44] = 'Séjour d’été';

        $output = $this->converter->convert_to_markdown(44);

        $this->assertStringContainsString('# Séjour d’été', $output, 'UTF-8 title preserved through the pipeline');
        $this->assertStringContainsString('Été 2024 : ça a marché 🎉', $output, 'UTF-8 content preserved through the pipeline');
    }
}