<?php
/**
 * Content negotiator for Web-rAIdy plugin.
 */

namespace WebRaidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for handling HTTP content negotiation (Accept header).
 */
class Content_Negotiator {
    
    /**
     * Initialize the content negotiator.
     */
    public function init() {
        // Hook into template_redirect to check Accept header before WordPress renders
        add_action('template_redirect', [$this, 'check_accept_header'], 0);
        
        // Handle the Markdown output
        add_action('web_raidy_output_markdown', [$this, 'output_markdown_content']);
    }
    
    /**
     * Check the Accept header and serve Markdown if requested.
     */
    public function check_accept_header() {
        global $wp_query;
        
        // Only process for main query
        if (!$wp_query->is_main_query()) {
            return;
        }
        
        $settings = web_raidy_get_settings();
        if (empty($settings['enabled'])) {
            return;
        }

        if (!is_singular(web_raidy_get_allowed_post_types()) && !(is_front_page() && is_home())) {
            return;
        }
        
        // Get Accept header
        $accept_header = isset($_SERVER['HTTP_ACCEPT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
        
        // Read-only format negotiation via query string; no state change, so no nonce is required.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only GET flag for format negotiation; WPCS emits this warning for any $_GET read outside a nonce-verified form handler, but nothing here processes form data or changes state.
        $explicit_markdown = isset($_GET['web_raidy_format']) && $_GET['web_raidy_format'] === 'markdown';
        if (!$explicit_markdown && !$this->is_markdown_requested($accept_header)) {
            return;
        }
        
        // Prevent double execution
        remove_action('template_redirect', [$this, 'check_accept_header'], 0);
        
        // Output Markdown
        do_action_ref_array('web_raidy_output_markdown', [&$wp_query]);
        
        exit;
    }
    
    /**
     * Check if text/markdown is requested in Accept header.
     *
     * @param string $accept_header The Accept header value.
     * @return bool True if markdown is requested, false otherwise.
     */
    private function is_markdown_requested($accept_header) {
        // Empty or missing Accept header defaults to HTML
        if (empty($accept_header)) {
            return false;
        }
        
        foreach (explode(',', $accept_header) as $value) {
            $parts = explode(';', $value);
            if (strtolower(trim(array_shift($parts))) !== 'text/markdown') {
                continue;
            }

            $quality = 1.0;
            foreach ($parts as $part) {
                if (preg_match('/^\s*q\s*=/i', $part)) {
                    $quality = preg_match('/^\s*q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?)\s*$/i', $part, $match)
                        ? (float) $match[1] : 0.0;
                    break;
                }
            }
            if ($quality > 0) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Output Markdown content for the requested post.
     */
    public function output_markdown_content() {
        global $post, $wp_query;
        
        if (is_front_page() && is_home()) {
            $this->send_markdown_headers();
            // Plain-text Markdown built from sanitized post data; served as text/markdown.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Intentional raw output for the text/markdown response.
            echo $this->get_home_markdown($wp_query);
            return;
        }

        // Verify we have a valid post
        if (!$post || !isset($post->ID)) {
            status_header(404);
            return;
        }
        
        // Check post permissions
        if (!$this->can_view_post($post->ID)) {
            status_header(403);
            return;
        }
        
        // Get or generate Markdown
        $markdown = $this->get_markdown_content($post->ID);
        
        // Get markdown length for header
        $markdown_length = mb_strlen($markdown, '8bit');
        
        // Send headers
        $this->send_markdown_headers($markdown_length);
        if (!empty($post->post_password)) {
            header('Cache-Control: private, no-store, max-age=0, must-revalidate');
        }
        
        // Output content
        // Markdown content is generated from sanitized post data; served as text/markdown.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Intentional raw output for the text/markdown response.
        echo $markdown;
    }
    
    /**
     * Check if the current user can view the post.
     *
     * @param int $post_id Post ID.
     * @return bool True if can view, false otherwise.
     */
    private function can_view_post($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return false;
        }
        
        // Only published posts are exposed
        if ($post->post_status !== 'publish') {
            return false;
        }
        
        // Check post type visibility
        $allowed_types = web_raidy_get_allowed_post_types();
        if (!in_array($post->post_type, $allowed_types)) {
            return false;
        }
        
        // Private posts require proper authentication
        if (post_password_required($post)) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Get Markdown content (from cache or generate).
     *
     * @param int $post_id Post ID.
     * @return string Markdown content.
     */
    private function get_markdown_content($post_id) {
        require_once __DIR__ . '/class-web-raidy-cacher.php';
        require_once __DIR__ . '/class-web-raidy-converter.php';
        
        $cacher = new Cacher();
        $converter = new Converter();
        
        $settings = web_raidy_get_settings();
        if ($settings['cache_enabled'] && $cacher->has_cache($post_id)) {
            $markdown = $cacher->get_cache($post_id);
            
            if ($markdown) {
                return $markdown;
            }
        }
        
        // Generate Markdown
        $markdown = $converter->convert_to_markdown($post_id);
        
        // Save to cache if enabled
        if ($settings['cache_enabled']) {
            $cacher->save_cache($post_id, $markdown);
        }
        
        return $markdown;
    }

    /**
     * Render the public posts shown on a blog homepage.
     */
    private function get_home_markdown($query) {
        $title = web_raidy_markdown_text(get_bloginfo('name'));
        $description = web_raidy_markdown_text(get_bloginfo('description'));
        $lines = ['# ' . $title];
        if ($description !== '') {
            $lines[] = '> ' . $description;
        }

        foreach ($query->posts as $post) {
            $type = get_post_type_object($post->post_type);
            if ($post->post_status !== 'publish' || !empty($post->post_password) ||
                !$type || !$type->publicly_queryable ||
                !in_array($post->post_type, web_raidy_get_allowed_post_types(), true)) {
                continue;
            }

            $title = web_raidy_markdown_text(get_the_title($post->ID));
            $url = web_raidy_markdown_url(get_permalink($post->ID));
            if ($title !== '' && $url !== '') {
                $lines[] = '- [' . $title . '](' . $url . ')';
            }
        }

        return implode("\n\n", $lines) . "\n";
    }
    
    /**
     * Send appropriate headers for Markdown response.
     */
    private function send_markdown_headers($content_length = null) {
        foreach (['Content-Encoding', 'Content-Range', 'ETag', 'Last-Modified'] as $header) {
            header_remove($header);
        }

        // Content type
        header('Content-Type: text/markdown; charset=UTF-8');
        
        // Vary header - important for caching
        header('Vary: Accept', false);
        
        // Disable caching by default (can be overridden by cache plugins)
        header('Cache-Control: no-cache, must-revalidate');
        header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
        
        // Content length
        if ($content_length !== null) {
            header("Content-Length: {$content_length}");
        }
    }
}

/**
 * Helper function to get allowed post types.
 *
 * @return array Array of allowed post type slugs.
 */
function web_raidy_get_allowed_post_types() {
    $settings = web_raidy_get_settings();
    
    if (isset($settings['post_types']) && is_array($settings['post_types'])) {
        return $settings['post_types'];
    }
    
    // Default: posts and pages
    return ['post', 'page'];
}

/**
 * Helper function to check if user can view password protected post.
 *
 * @param int $post_id Post ID.
 * @return bool True if can view, false otherwise.
 */
function web_raidy_user_can_view_password_protected($post_id) {
    return !post_password_required($post_id);
}

/**
 * Format a single line of text for Markdown.
 */
function web_raidy_markdown_text($text) {
    $text = html_entity_decode(wp_strip_all_tags($text, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', trim($text));
    return str_replace(
        ['\\', '[', ']', '*', '_', '`', '<', '>'],
        ['\\\\', '\\[', '\\]', '\\*', '\\_', '\\`', '\\<', '\\>'],
        $text
    );
}

/**
 * Format a URL for a Markdown link.
 */
function web_raidy_markdown_url($url) {
    $url = esc_url_raw($url, ['http', 'https']);
    if ($url === '') {
        return '';
    }

    return str_replace(['(', ')'], ['%28', '%29'], add_query_arg('web_raidy_format', 'markdown', $url));
}

/**
 * Helper function to get plugin settings.
 *
 * @return array Plugin settings.
 */
function web_raidy_get_settings() {
    $defaults = [
        'enabled' => 1,
        'post_types' => ['post', 'page'],
        'include_inherit' => false,
        'cache_enabled' => true,
        'cache_version' => '1',
    ];
    
    $settings = get_option('web_raidy_settings', false);
    
    if ($settings === false) {
        return $defaults;
    }
    
    // Merge with defaults
    return array_merge($defaults, $settings);
}