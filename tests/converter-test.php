<?php
/**
 * Converter tests: HTML cleaning and HTML-to-Markdown conversion.
 */

require_once __DIR__ . '/bootstrap.php';

webraidy_test_reset();

require_once __DIR__ . '/../includes/class-web-raidy-converter.php';

$converter = new WebRaidy\Converter();

/**
 * Invoke a private Converter method.
 */
$invoke = function ($object, $method, ...$args) {
    $reflection = new ReflectionMethod($object, $method);
    $reflection->setAccessible(true);
    return $reflection->invokeArgs($object, $args);
};

/**
 * Parse an HTML fragment and return its first element child of <body>.
 */
$element = function ($html) {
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
};

// --- get_post_html ----------------------------------------------------------

check($converter->get_post_html(999) === '', 'Missing post should yield empty HTML');

$GLOBALS['test_posts_by_id'][42] = (object) [
    'ID' => 42,
    'post_content' => '<p>Hello world</p>',
    'post_author' => 7,
    'post_type' => 'book',
    'post_status' => 'publish',
];
check($converter->get_post_html(42) === '<p>Hello world</p>', 'Post content not returned');

// --- convert_to_markdown early return ---------------------------------------

check($converter->convert_to_markdown(999) === '', 'Missing post should yield empty markdown');

// --- html_to_markdown_native --------------------------------------------------

$md = function ($html) use ($invoke, $converter) {
    return trim($invoke($converter, 'html_to_markdown_native', $html));
};

check($md('<h1>One</h1>') === '# One', 'H1 conversion');
check($md('<h2>Two</h2>') === '## Two', 'H2 conversion');
check($md('<h3>Three</h3>') === '### Three', 'H3 conversion');
check($md('<h4>Four</h4>') === '#### Four', 'H4 conversion');
check($md('<h5>Five</h5>') === '##### Five', 'H5 conversion');
check($md('<h6>Six</h6>') === '###### Six', 'H6 conversion');
check($md('<p>Hello <strong>bold</strong> and <em>italic</em></p>') === 'Hello **bold** and _italic_', 'Inline emphasis in paragraph');
check($md('<p><b>b</b> <i>i</i></p>') === '**b** _i_', 'Bold/italic short tags');
check($md('<hr>') === '---', 'Horizontal rule');
check($invoke($converter, 'process_node', $element('<br>')) === "  \n", 'Line break');
check($md('<ul><li>One</li><li>Two</li></ul>') === "- One\n- Two", 'Unordered list');
check($md('<ol start="3"><li>C</li><li>D</li></ol>') === "3. C\n4. D", 'Ordered list with start attribute');
check($md('<ul></ul>') === '', 'Empty list yields nothing');
check($md('<blockquote>quoted</blockquote>') === '> quoted', 'Blockquote');
check($md('<pre><code>' . '$x = 1;' . '</code></pre>') === "```\n" . '$x = 1;' . "\n```", 'Code block');
check(str_contains($md('<p>Use <code>a`b</code> inline</p>'), '`a\`b`'), 'Inline code escapes backticks');
check($invoke($converter, 'process_node', $element('<code></code>')) === '', 'Empty inline code yields nothing');
check($md('<p><a href="/link">Text</a></p>') === '[Text](/link)', 'Link conversion');
check($md('<p><a>plain text</a></p>') === 'plain text', 'Anchor without href keeps text');
check($md('<p><a href="/x"></a></p>') === '/x', 'Empty anchor falls back to href');
check($md('<p><a href="/y">[already](/z)</a></p>') === '[already](/z)', 'Markdown link is not double wrapped');
check($md('<img src="/i.png" alt="Pic">') === '![Pic](/i.png)', 'Image conversion');
check($md('<img alt="no source">') === '', 'Image without src yields nothing');
check(str_contains($md('<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1|2</td><td>3</td></tr></tbody><tfoot><tr><td>f</td><td>g</td></tr></tfoot></table>'), '| A | B |'), 'Table header row');
check(str_contains($md('<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1|2</td><td>3</td></tr></tbody></table>'), '| --- | --- |'), 'Table separator row');
check(str_contains($md('<table><thead><tr><th>A</th><th>B</th></tr></thead><tbody><tr><td>1|2</td><td>3</td></tr></tbody></table>'), '| 1\|2 | 3 |'), 'Table pipes escaped');
check(str_contains($md('<table><tr><th>A</th><th>B</th></tr><tr><td>1</td></tr></table>'), '| 1 |  |'), 'Ragged table rows padded');
check($invoke($converter, 'convert_table_to_markdown', $element('<table></table>')) === '', 'Empty table yields nothing');
check($md('<p>caf&eacute; &amp; cr&egrave;me</p>') === 'café & crème', 'HTML entities decoded');
check($md('<div><span>inline <b>mix</b></span></div>') === 'inline **mix**', 'Inline container joined with spaces');
check($md('<section><p>First</p><p>Second</p></section>') === "First\n\nSecond", 'Block children separated by blank lines');
check($md('<section><p>First</p><p>Second</p></section>') === "First\n\nSecond", 'Block children separated by blank lines');

// --- clean_html_for_llm -------------------------------------------------------

$clean = function ($html) use ($invoke, $converter) {
    return $invoke($converter, 'clean_html_for_llm', $html);
};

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

$cleaned = $clean($dirty);
check(!str_contains($cleaned, 'evil()'), 'Script tags removed');
check(!str_contains($cleaned, 'color:red'), 'Style tags removed');
check(!str_contains($cleaned, 'no-js'), 'Noscript removed');
check(!str_contains($cleaned, 'menu items'), 'Nav removed');
check(!str_contains($cleaned, 'sidebar'), 'Aside removed');
check(!str_contains($cleaned, 'comment list'), 'Comments section removed');
check(!str_contains($cleaned, 'share me'), 'Social share removed');
check(!str_contains($cleaned, 'ADVERT'), 'Ad elements removed');
check(!str_contains($cleaned, 'TRACKED'), 'Tracking elements removed');
check(!str_contains($cleaned, 'ANALYTICS'), 'Analytics elements removed');
check(!str_contains($cleaned, 'page header'), 'Plain header removed');
check(!str_contains($cleaned, 'page footer'), 'Plain footer removed');
check(str_contains($cleaned, 'kept footer'), 'Entry footer preserved');
check(str_contains($cleaned, 'keep me'), 'Content preserved');

$cleaned = $clean('<p><a href="">plain link</a></p>');
check(!str_contains($cleaned, '<a') && str_contains($cleaned, 'plain link'), 'Empty-href anchor unwrapped');

$cleaned = $clean('<p><a>no attribute</a></p>');
check(str_contains($cleaned, 'no attribute'), 'Anchor without href attribute left intact by cleaner');

$cleaned = $clean('<p><a href="/u">Text</a></p>');
check(str_contains($cleaned, '[Text](/u)'), 'Anchor with href converted to markdown text');

$cleaned = $clean('<p><img alt="missing source"></p>');
check(!str_contains($cleaned, '<img'), 'Image without src removed');

$cleaned = $clean('<p><img src="/a.png" alt="A"></p>');
check(str_contains($cleaned, '![A](/a.png)'), 'Image converted to markdown text');

$cleaned = $clean('<p><a href="/u"><strong>Bold</strong> link</a></p>');
check(str_contains($cleaned, '[Bold link](/u)'), 'Nested markup inside anchors is flattened');

// Mixed block containers: direct text, comments and paragraphs.
check($md('<div>loose text<p>para</p><!-- ignore --></div>') === "loose text\n\npara", 'Mixed container content converted');

// Non-element nodes passed directly to process_node yield nothing.
$dom = new DOMDocument();
libxml_use_internal_errors(true);
$dom->loadHTML('<body><!-- comment only --></body>');
libxml_clear_errors();
check($invoke($converter, 'process_node', $dom->getElementsByTagName('body')->item(0)->firstChild) === '', 'Comment nodes ignored');

// --- post_process_markdown ----------------------------------------------------

$postprocess = function ($markdown, $post_id) use ($invoke, $converter) {
    return $invoke($converter, 'post_process_markdown', $markdown, $post_id);
};

check($postprocess('', 42) === '', 'Empty markdown stays empty');
check($postprocess('Keep me', 999) === 'Keep me', 'Missing post leaves markdown untouched');

$GLOBALS['test_titles'][43] = 'Dup';
$GLOBALS['test_posts_by_id'][43] = (object) [
    'ID' => 43,
    'post_content' => '',
    'post_author' => 7,
    'post_type' => 'post',
];
$deduped = $postprocess("# Dup\n\nBody text", 43);
check(substr_count($deduped, '# Dup') === 1, 'Duplicated H1 title removed');
check(str_contains($deduped, 'Body text'), 'Body preserved after dedupe');

$GLOBALS['test_author_name'] = '';
check(!str_contains($postprocess('X', 43), '**Auteur :**'), 'Empty author omitted');
$GLOBALS['test_author_name'] = 'Jane Author';

// --- Full pipeline -------------------------------------------------------------

$GLOBALS['test_titles'][42] = 'Guide Complet';
$GLOBALS['test_permalinks'][42] = 'https://example.com/guide';
$GLOBALS['test_categories'] = [['name' => 'News'], ['name' => 'Tech']];
$GLOBALS['test_tags'] = [['name' => 'php']];
$GLOBALS['test_mod_date'] = '2024-06-01T12:00:00+00:00';
$GLOBALS['test_posts_by_id'][42]->post_content = '<h2>Intro</h2><p>Text with <a href="/go">link</a>.</p><ul><li>Item one</li></ul><script>bad()</script><div class="ad-banner">ADVERT</div>';

$output = $converter->convert_to_markdown(42);
check(str_starts_with($output, "# Guide Complet\n"), 'Pipeline starts with title');
check(str_contains($output, '**Auteur :** Jane Author'), 'Author metadata present');
check(str_contains($output, '**Date de publication :** 2024-01-01T00:00:00+00:00'), 'Publication date present');
check(str_contains($output, '**Date de modification :** 2024-06-01T12:00:00+00:00'), 'Modification date present when different');
check(str_contains($output, '**Type :** Book'), 'Post type present');
check(str_contains($output, '**Catégories :** News, Tech'), 'Categories present');
check(str_contains($output, '**Mots-clés :** php'), 'Tags present');
check(str_contains($output, '## Intro'), 'Heading converted in pipeline');
check(str_contains($output, '[link](/go)'), 'Link converted in pipeline');
check(str_contains($output, '- Item one'), 'List converted in pipeline');
check(!str_contains($output, 'bad()'), 'Script removed in pipeline');
check(!str_contains($output, 'ADVERT'), 'Ads removed in pipeline');
check(str_contains($output, '**URL canonique :** https://example.com/guide'), 'Canonical URL present');

// --- Raw UTF-8 content (regression: HTML-ENTITIES is a no-op on PHP 8.2+) -------

check($md('<p>café crème — naïve</p>') === 'café crème — naïve', 'Accented characters preserved');
check($md('<h2>中文 タイトル 🌍</h2>') === "## 中文 タイトル 🌍", 'CJK and emoji preserved in headings');

// The cleaner re-serializes non-ASCII as HTML entities; decoding must round-trip.
$cleaned_utf8 = $clean('<p>Ça va ? Oui — merci!</p>');
check(str_contains(html_entity_decode($cleaned_utf8, ENT_QUOTES, 'UTF-8'), 'Ça va ? Oui — merci!'), 'Cleaner preserves UTF-8 text');

$GLOBALS['test_posts_by_id'][44] = (object) [
    'ID' => 44,
    'post_content' => '<p>Été 2024 : ça a marché 🎉</p>',
    'post_author' => 7,
    'post_type' => 'post',
];
$GLOBALS['test_titles'][44] = 'Séjour d’été';
$utf8_output = $converter->convert_to_markdown(44);
check(str_contains($utf8_output, '# Séjour d’été'), 'UTF-8 title preserved through the pipeline');
check(str_contains($utf8_output, 'Été 2024 : ça a marché 🎉'), 'UTF-8 content preserved through the pipeline');

$GLOBALS['test_mod_date'] = $GLOBALS['test_pub_date'];
check(!str_contains($converter->convert_to_markdown(42), 'Date de modification'), 'Modification date omitted when identical');

echo "Converter tests passed.\n";