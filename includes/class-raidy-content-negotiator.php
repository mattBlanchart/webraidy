<?php
/**
 * Content negotiator for rAidy plugin.
 */

namespace Raidy;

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
        add_action('raidy_output_markdown', [$this, 'output_markdown_content']);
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
        
        // Only for singular posts/pages
        if (!is_singular(['post', 'page'])) {
            return;
        }
        
        // Get Accept header
        $accept_header = isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '';
        
        // Check if text/markdown is requested
        if (!$this->is_markdown_requested($accept_header)) {
            return;
        }
        
        // Prevent double execution
        remove_action('template_redirect', [$this, 'check_accept_header'], 0);
        
        // Output Markdown
        do_action_ref_array('raidy_output_markdown', [&$wp_query]);
        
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
        
        // Check for text/markdown in Accept header
        $accept_values = explode(',', $accept_header);
        
        foreach ($accept_values as $value) {
            $value = trim($value);
            
            // Check for exact match or wildcard
            if (strpos($value, 'text/markdown') !== false) {
                return true;
            }
            
            // Handle q-values (quality values) to prioritize preferred types
            $parts = explode(';', $value);
            $mime_type = trim($parts[0]);
            
            if ($mime_type === 'text/markdown') {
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
        
        // Output content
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
        $allowed_types = raidy_get_allowed_post_types();
        if (!in_array($post->post_type, $allowed_types)) {
            return false;
        }
        
        // Private posts require proper authentication
        if ($post->post_password && !raidy_user_can_view_password_protected($post_id)) {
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
        require_once __DIR__ . '/class-raidy-cacher.php';
        require_once __DIR__ . '/class-raidy-converter.php';
        
        $cacher = new Cacher();
        $converter = new Converter();
        
        // Check cache
        if ($cacher->has_cache($post_id)) {
            $markdown = $cacher->get_cache($post_id);
            
            if ($markdown) {
                return $markdown;
            }
        }
        
        // Generate Markdown
        $markdown = $converter->convert_to_markdown($post_id);
        
        // Save to cache if enabled
        $settings = raidy_get_settings();
        if ($settings['cache_enabled']) {
            $cacher->save_cache($post_id, $markdown);
        }
        
        return $markdown;
    }
    
    /**
     * Send appropriate headers for Markdown response.
     */
    private function send_markdown_headers($content_length = null) {
        // Content type
        header('Content-Type: text/markdown; charset=UTF-8');
        
        // Vary header - important for caching
        header('Vary: Accept');
        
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
function raidy_get_allowed_post_types() {
    $settings = raidy_get_settings();
    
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
function raidy_user_can_view_password_protected($post_id) {
    return isset($_COOKIE['wp-postpass_' . COOKIEHASH]) &&
           $_COOKIE['wp-postpass_' . COOKIEHASH] === $post_id;
}

/**
 * Helper function to get plugin settings.
 *
 * @return array Plugin settings.
 */
function raidy_get_settings() {
    $defaults = [
        'enabled' => 1,
        'post_types' => ['post', 'page'],
        'include_inherit' => false,
        'cache_enabled' => true,
        'cache_version' => '1',
    ];
    
    $settings = get_option('raidy_settings', false);
    
    if ($settings === false) {
        return $defaults;
    }
    
    // Merge with defaults
    return array_merge($defaults, $settings);
}