<?php
/**
 * Markdown converter for Web-rAIdy plugin.
 */

namespace WebRaidy;

use DOMDocument;
use DOMXPath;

defined('ABSPATH') || exit;

/**
 * Class responsible for converting HTML to optimized Markdown.
 */
class Converter {

    /**
     * Percentage of visible text loss that is considered implausible.
     *
     * Structural removal (scripts, styles, navigation) accounts for a modest
     * share of a page's characters. Beyond this threshold a cleaning rule is
     * most likely matching content it should not touch.
     */
    private const CONTENT_LOSS_THRESHOLD = 35;

    /**
     * Minimum number of characters lost before the warning is worth logging.
     *
     * Prevents noise on very short posts where an inline script can dominate
     * the character count even though nothing meaningful was removed.
     */
    private const CONTENT_LOSS_MIN_CHARS = 200;

    /**
     * Get the HTML content of a post.
     *
     * @param int $post_id Post ID.
     * @return string HTML content.
     */
    public function get_post_html($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return '';
        }
        
        // Get the post content
        $content = apply_filters('the_content', $post->post_content);
        
        return $content;
    }
    
    /**
     * Convert HTML to Markdown with LLM optimization.
     *
     * @param int $post_id Post ID.
     * @return string Optimized Markdown content.
     */
    public function convert_to_markdown($post_id) {
        $html = $this->get_post_html($post_id);
        
        if (empty($html)) {
            return '';
        }
        
        // Clean HTML for LLM
        $cleaned_html = $this->clean_html_for_llm($html);

        // Surface implausible content loss instead of serving truncated Markdown silently.
        $this->log_content_loss($html, $cleaned_html, $post_id);

        // Convert to Markdown
        $markdown = $this->html_to_markdown_native($cleaned_html);
        
        // Post-process markdown
        $markdown = $this->post_process_markdown($markdown, $post_id);
        
        return trim($markdown);
    }
    
    /**
     * Encode non-ASCII characters as numeric entities before DOM parsing.
     *
     * DOMDocument::loadHTML() assumes ISO-8859-1 unless told otherwise, so raw
     * UTF-8 content would be mangled. Converting every code point above U+007F
     * to a numeric entity (&#233;) lets libxml decode it back correctly while
     * leaving ASCII markup untouched. This replaces the deprecated
     * mb_convert_encoding(..., 'HTML-ENTITIES', ...) usage (deprecated since
     * PHP 8.2, where every call also emitted a notice).
     *
     * @param string $html HTML fragment encoded as UTF-8.
     * @return string HTML with non-ASCII characters encoded as numeric entities.
     */
    private function encode_non_ascii($html) {
        return mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
    }

    /**
     * Clean HTML content by removing unnecessary elements.
     *
     * @param string $html Original HTML.
     * @return string Cleaned HTML.
     */
    private function clean_html_for_llm($html) {
        $dom = new DOMDocument();
        
        // Suppress errors for malformed HTML
        libxml_use_internal_errors(true);
        $dom->loadHTML($this->encode_non_ascii($html));
        libxml_clear_errors();
        
        $xpath = new DOMXPath($dom);
        
        // Remove script tags
        $script_tags = $xpath->query('//script') ?: [];
        foreach ($script_tags as $tag) {
            if ($tag instanceof \DOMElement && $tag->parentNode instanceof \DOMNode) {
                $tag->parentNode->removeChild($tag);
            }
        }
        
        // Remove style tags
        $style_tags = $xpath->query('//style') ?: [];
        foreach ($style_tags as $tag) {
            if ($tag instanceof \DOMElement && $tag->parentNode instanceof \DOMNode) {
                $tag->parentNode->removeChild($tag);
            }
        }
        
        // Remove noscript
        $noscript_tags = $xpath->query('//noscript') ?: [];
        foreach ($noscript_tags as $tag) {
            if ($tag instanceof \DOMElement && $tag->parentNode instanceof \DOMNode) {
                $tag->parentNode->removeChild($tag);
            }
        }
        
        // Remove nav elements (navigation menus)
        $nav_tags = $xpath->query('//nav') ?: [];
        foreach ($nav_tags as $tag) {
            if ($tag instanceof \DOMElement && $tag->parentNode instanceof \DOMNode) {
                $tag->parentNode->removeChild($tag);
            }
        }
        
        // Remove header and footer in main content
        $header_tags = $xpath->query('//header') ?: [];
        foreach ($header_tags as $tag) {
            if (!$tag instanceof \DOMElement || !$tag->parentNode instanceof \DOMNode) {
                continue;
            }
            $parent = $tag->parentNode;
            $classes = $tag->getAttribute('class');
            if (strpos($classes, 'site-header') === false && strpos($classes, 'entry-header') === false) {
                $parent->removeChild($tag);
            }
        }
        
        $footer_tags = $xpath->query('//footer') ?: [];
        foreach ($footer_tags as $tag) {
            if (!$tag instanceof \DOMElement || !$tag->parentNode instanceof \DOMNode) {
                continue;
            }
            $parent = $tag->parentNode;
            $classes = $tag->getAttribute('class');
            if (strpos($classes, 'site-footer') === false && strpos($classes, 'entry-footer') === false) {
                $parent->removeChild($tag);
            }
        }
        
        // Remove aside elements (sidebars)
        $aside_tags = $xpath->query('//aside') ?: [];
        foreach ($aside_tags as $tag) {
            if ($tag instanceof \DOMElement && $tag->parentNode instanceof \DOMNode) {
                $tag->parentNode->removeChild($tag);
            }
        }
        
        // Remove comment-related elements
        $comment_tags = $xpath->query('//*[@id="comments" or @class="comments"]') ?: [];
        foreach ($comment_tags as $tag) {
            if ($tag instanceof \DOMElement && $tag->parentNode instanceof \DOMNode) {
                $tag->parentNode->removeChild($tag);
            }
        }
        
        // NOTE: deliberately no class-name based removal here.
        //
        // Matching elements by their class attribute (ad / tracking / share) is
        // destructive and unreliable: the marker "ad" occurs inside ordinary
        // words such as "heading", "header", "shadow", "loading" and "lazyload".
        // Measured against eight major themes, that rule removed 1904 elements
        // (258 <p>, 175 <h3>, 157 <img>) while catching no genuine ad unit.
        //
        // Removal below is tag-based only, which carries no such risk: scripts
        // and styles are where tracking actually lives, and they are never
        // content. Do not reintroduce name guessing without fixture tests built
        // from real theme markup.

        // Convert <img> tags to Markdown format
        $images = $xpath->query('//img') ?: [];
        foreach ($images as $image) {
            if (!$image instanceof \DOMElement || !$image->parentNode instanceof \DOMNode) {
                continue;
            }
            $parent = $image->parentNode;
            $alt = $image->getAttribute('alt') ?: '';
            $src = $image->getAttribute('src') ?: '';
            
            if (!empty($src)) {
                // Create markdown image tag
                $new_node = $dom->createTextNode("![$alt]($src)");
                $parent->replaceChild($new_node, $image);
            } else {
                $parent->removeChild($image);
            }
        }
        
        // Convert <a> tags (links) to keep href
        $links = $xpath->query('//a[@href]') ?: [];
        foreach ($links as $link) {
            if (!$link instanceof \DOMElement || !$link->parentNode instanceof \DOMNode) {
                continue;
            }
            $parent = $link->parentNode;
            $text = $this->get_element_text($link);
            $href = $link->getAttribute('href');
            
            if (!empty($href)) {
                // Create markdown link tag
                $new_node = $dom->createTextNode("[{$text}]({$href})");
                $parent->replaceChild($new_node, $link);
            } else {
                // Remove links without href but keep text content
                while ($link->hasChildNodes()) {
                    $child = $link->firstChild;
                    if (!$child instanceof \DOMNode) {
                        break;
                    }
                    $parent->insertBefore($child, $link);
                }
                $parent->removeChild($link);
            }
        }
        
        // Return cleaned HTML as string
        return trim($dom->saveHTML());
    }
    
    /**
     * Log a warning when cleaning removes an implausibly large share of the text.
     *
     * Cleaning is destructive by nature, so a rule that matches too broadly can
     * silently truncate the Markdown it serves. Comparing visible characters
     * before and after makes that detectable rather than invisible.
     *
     * @param string $html         Original post HTML.
     * @param string $cleaned_html HTML after cleaning.
     * @param int    $post_id      Post ID, included for diagnosis.
     */
    private function log_content_loss($html, $cleaned_html, $post_id) {
        $before = self::visible_text_length($html);
        if ($before === 0) {
            return;
        }

        $after = self::visible_text_length($cleaned_html);
        $lost = $before - $after;

        if ($lost < self::CONTENT_LOSS_MIN_CHARS) {
            return;
        }

        $loss = (int) round(($lost / $before) * 100);
        if ($loss < self::CONTENT_LOSS_THRESHOLD) {
            return;
        }

        Logger::log(sprintf(
            'Web-rAIdy: cleaning removed %d%% of the text in post #%d (%d -> %d characters). Review the cleaning rules; served Markdown may be truncated.',
            $loss,
            (int) $post_id,
            $before,
            $after
        ));
    }

    /**
     * Count normalised visible characters in an HTML fragment.
     *
     * Whitespace is collapsed so that formatting differences between the two
     * fragments do not skew the comparison.
     *
     * @param string $html HTML fragment.
     * @return int Character count.
     */
    private static function visible_text_length($html) {
        $text = wp_strip_all_tags((string) $html);
        $text = preg_replace('/\s+/u', ' ', (string) $text);

        return mb_strlen(trim((string) $text), '8bit');
    }

    /**
     * Get text content from a DOM element.
     *
     * @param \DOMElement $element DOM element.
     * @return string Text content.
     */
    private function get_element_text(\DOMElement $element) {
        $text = '';
        foreach ($element->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text .= $child->textContent;
            } elseif ($child instanceof \DOMElement) {
                $text .= $this->get_element_text($child);
            }
        }
        return trim($text);
    }
    
    /**
     * Convert HTML to Markdown using native DOM parsing.
     *
     * @param string $html Cleaned HTML.
     * @return string Markdown content.
     */
    private function html_to_markdown_native($html) {
        $dom = new DOMDocument();
        
        libxml_use_internal_errors(true);
        $dom->loadHTML($this->encode_non_ascii($html));
        libxml_clear_errors();
        
        // Get body content
        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }
        
        // Process each child element
        $markdown_parts = [];
        
        foreach ($body->childNodes as $child) {
            $part = $this->process_node($child, 1);
            if (!empty(trim($part))) {
                $markdown_parts[] = trim($part);
            }
        }
        
        return implode("\n\n", $markdown_parts);
    }
    
    /**
     * Process a DOM node and convert to markdown.
     *
     * @param \DOMNode $node The DOM node.
     * @param int      $heading_level Current heading level.
     * @return string Markdown representation.
     */
    private function process_node($node, $heading_level = 1) {
        if ($node->nodeType === XML_TEXT_NODE) {
            return $this->normalize_text($node->textContent);
        }
        
        if (!$node instanceof \DOMElement) {
            return '';
        }
        
        $tag = strtolower($node->tagName);
        $content = '';
        
        switch ($tag) {
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $level = intval(substr($tag, 1));
                $prefix = str_repeat('#', min($level, 6));
                // Use process_children so inline markup (bold, links...) is converted too.
                $content = preg_replace('/\s+/', ' ', trim($this->process_children($node)));
                return "$prefix " . $content;
                
            case 'p':
                $content = $this->process_children($node);
                return $content;
                
            case 'br':
                return "  \n";
                
            case 'hr':
                return "---";
                
            case 'strong':
            case 'b':
                return '**' . $this->process_children($node) . '**';
                
            case 'em':
            case 'i':
                return '_' . $this->process_children($node) . '_';
                
            case 'a':
                $href = $node->getAttribute('href');
                if (empty($href)) {
                    return $this->process_children($node);
                }
                $text = trim($this->process_children($node));
                if (empty($text)) {
                    return $href;
                }
                // Don't wrap links in brackets if they're already markdown links
                if (!preg_match('/^\[.*\]\(.*\)$/', $text)) {
                    return "[{$text}]({$href})";
                }
                return $text;
                
            case 'img':
                $src = $node->getAttribute('src');
                $alt = $node->getAttribute('alt') ?: '';
                if (empty($src)) {
                    return '';
                }
                return "![$alt]($src)";
                
            case 'ul':
            case 'ol':
                $items = [];
                foreach ($node->childNodes as $child) {
                    if ($child instanceof \DOMElement && strtolower($child->tagName) === 'li') {
                        $item_text = trim($this->process_children($child));
                        if (!empty($item_text)) {
                            $items[] = $item_text;
                        }
                    }
                }
                
                if (empty($items)) {
                    return '';
                }
                
                // Respect the <ol start="..."> attribute if present.
                $start = 1;
                if ($tag === 'ol' && $node->hasAttribute('start')) {
                    $start = max(1, (int) $node->getAttribute('start'));
                }
                
                $result = [];
                foreach ($items as $i => $item) {
                    $marker = ($tag === 'ol') ? ($start + $i) . '. ' : '- ';
                    $result[] = $marker . $item;
                }
                
                return implode("\n", $result);
                
            case 'li':
                // Processed within ul/ol
                return $this->process_children($node);
                
            case 'blockquote':
                $content = $this->process_children($node);
                // Quote each line
                $lines = explode("\n", $content);
                $quoted = array_map(function($line) {
                    return !empty(trim($line)) ? "> {$line}" : '';
                }, $lines);
                return implode("\n", $quoted);
                
            case 'pre':
                // Code block: use the raw content.
                $text = $node->textContent;
                // Remove trailing newline if present.
                $text = rtrim($text, "\n\r");
                return "```\n{$text}\n```";
                
            case 'code':
                // Inline code (standalone <code> not inside a <pre>).
                $text = trim($node->textContent);
                if ($text === '') {
                    return '';
                }
                return '`' . str_replace('`', '\\`', $text) . '`';
                
            case 'table':
                return $this->convert_table_to_markdown($node);
                
            default:
                // Block-level containers (div, section, article...): keep each block on its own lines.
                if ($this->contains_block_child($node)) {
                    $parts = [];
                    foreach ($node->childNodes as $child) {
                        if ($child->nodeType === XML_TEXT_NODE) {
                            $text = trim($this->normalize_text($child->textContent));
                            if ($text !== '') {
                                $parts[] = $text;
                            }
                            continue;
                        }
                        
                        if ($child->nodeType !== XML_ELEMENT_NODE) {
                            continue;
                        }
                        
                        $part = trim($this->process_node($child, $heading_level));
                        if ($part !== '') {
                            $parts[] = $part;
                        }
                    }
                    
                    return implode("\n\n", $parts);
                }
                
                // Inline container: join children with spaces.
                return $this->process_children($node);
        }
    }
    
    /**
     * Check whether a tag is block-level.
     *
     * @param string $tag Tag name (lowercase).
     * @return bool True if the tag is block-level.
     */
    private function is_block_tag($tag) {
        return in_array(
            $tag,
            [
                'address', 'article', 'aside', 'blockquote', 'dd', 'details', 'div', 'dl', 'dt',
                'fieldset', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
                'header', 'hr', 'li', 'main', 'nav', 'ol', 'p', 'pre', 'section', 'table', 'ul',
            ],
            true
        );
    }
    
    /**
     * Check whether a node has at least one direct block-level child element.
     *
     * @param \DOMNode $node The parent node.
     * @return bool True if the node contains a direct block-level child.
     */
    private function contains_block_child($node) {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && $this->is_block_tag(strtolower($child->tagName))) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Convert an HTML table to a Markdown (GFM) pipe table.
     *
     * @param \DOMElement $table The table element.
     * @return string Markdown table.
     */
    private function convert_table_to_markdown(\DOMElement $table) {
        $rows = [];
        
        // Collect rows from direct <tr> children and from <thead>/<tbody>/<tfoot> sections.
        foreach ($table->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            
            $tag = strtolower($child->tagName);
            
            if ($tag === 'tr') {
                $row = $this->collect_table_row($child);
                if (!empty($row)) {
                    $rows[] = $row;
                }
            } elseif (in_array($tag, ['thead', 'tbody', 'tfoot'], true)) {
                foreach ($child->childNodes as $section_child) {
                    if ($section_child instanceof \DOMElement && strtolower($section_child->tagName) === 'tr') {
                        $row = $this->collect_table_row($section_child);
                        if (!empty($row)) {
                            $rows[] = $row;
                        }
                    }
                }
            }
        }
        
        if (empty($rows)) {
            return '';
        }
        
        // Pad rows so every row has the same number of columns.
        $col_count = max(array_map('count', $rows));
        
        $lines = [];
        foreach ($rows as $i => $row) {
            while (count($row) < $col_count) {
                $row[] = '';
            }
            
            $lines[] = '| ' . implode(' | ', $row) . ' |';
            
            // Separator line after the header row.
            if ($i === 0) {
                $separator = array_fill(0, $col_count, '---');
                $lines[] = '| ' . implode(' | ', $separator) . ' |';
            }
        }
        
        return implode("\n", $lines);
    }
    
    /**
     * Collect the cells of a table row.
     *
     * @param \DOMElement $tr The row element.
     * @return array Cell texts (pipes escaped).
     */
    private function collect_table_row(\DOMElement $tr) {
        $cells = [];
        
        foreach ($tr->childNodes as $cell_node) {
            if (!$cell_node instanceof \DOMElement) {
                continue;
            }
            
            $cell_tag = strtolower($cell_node->tagName);
            if ($cell_tag === 'td' || $cell_tag === 'th') {
                $text = trim(preg_replace('/\s+/', ' ', $this->process_children($cell_node)));
                // Escape pipes so they don't break the table structure.
                $cells[] = str_replace('|', '\|', $text);
            }
        }
        
        return $cells;
    }
    
    /**
     * Process all child nodes of a DOM element.
     *
     * @param \DOMNode $node The parent node.
     * @return string Markdown content.
     */
    private function process_children($node) {
        $parts = [];
        
        foreach ($node->childNodes as $child) {
            $part = $this->process_node($child);
            if (!empty(trim($part))) {
                $parts[] = trim($part);
            }
        }
        
        return implode(' ', $parts);
    }
    
    /**
     * Normalize text for markdown output.
     *
     * @param string $text Input text.
     * @return string Normalized text.
     */
    private function normalize_text($text) {
        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        
        // Normalize whitespace but preserve some line breaks
        $text = preg_replace('/\s+/', ' ', $text);
        
        return trim($text);
    }
    
    /**
     * Post-process Markdown for better LLM readability.
     *
     * @param string $markdown Raw markdown.
     * @param int    $post_id Post ID.
     * @return string Processed markdown.
     */
    private function post_process_markdown($markdown, $post_id) {
        if (empty($markdown)) {
            return '';
        }
        
        // Get post information
        $post = get_post($post_id);
        if (!$post) {
            return $markdown;
        }
        
        $output = [];
        
        // Title as H1
        $title = get_the_title($post_id);
        
        // Avoid duplicating the title if the content already starts with an identical H1.
        $lines = explode("\n", $markdown);
        if (trim($lines[0]) === '# ' . trim($title)) {
            array_shift($lines);
            while (!empty($lines) && trim($lines[0]) === '') {
                array_shift($lines);
            }
            $markdown = implode("\n", $lines);
        }
        
        $output[] = "# {$title}";
        $output[] = '';
        
        // Author info
        $author_id = (int) $post->post_author;
        $author_name = get_the_author_meta('display_name', $author_id);
        if ($author_name) {
            $output[] = "**Auteur :** {$author_name}";
            $output[] = '';
        }
        
        // Publication date
        $pub_date = get_the_date('Y-m-d\\TH:i:sP', $post_id);
        $output[] = "**Date de publication :** {$pub_date}";
        $output[] = '';
        
        // Modified date if different from publish date
        $modified_date = get_the_modified_date('Y-m-d\\TH:i:sP', $post_id);
        if ($pub_date !== $modified_date) {
            $output[] = "**Date de modification :** {$modified_date}";
            $output[] = '';
        }
        
        // Post type
        $output[] = "**Type :** " . ucfirst($post->post_type);
        $output[] = '';
        
        // Categories and tags
        $categories = get_the_category($post_id);
        if (!empty($categories)) {
            $cat_names = array_column($categories, 'name');
            $output[] = "**Catégories :** " . implode(', ', $cat_names);
            $output[] = '';
        }
        
        $tags = get_the_tags($post_id);
        if ($tags) {
            $tag_names = array_column($tags, 'name');
            $output[] = "**Mots-clés :** " . implode(', ', $tag_names);
            $output[] = '';
        }
        
        // Add the main content
        $output[] = $markdown;
        $output[] = '';
        
        // Canonical URL
        $canonical_url = get_permalink($post_id);
        $output[] = "---";
        $output[] = "**URL canonique :** {$canonical_url}";
        $output[] = '';
        
        return implode("\n", $output);
    }
}