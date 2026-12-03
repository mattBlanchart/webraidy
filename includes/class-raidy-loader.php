<?php
/**
 * Loader class for rAidy plugin.
 */

namespace Raidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for loading and registering WordPress hooks.
 */
class Loader {
    
     /**
      * Register WordPress hooks.
      */
    public function register_hooks() {
        // Register rewrite rules on init hook (not directly here)
        add_action('init', [$this, 'register_routes']);
        
        // Add link headers to HTML output
        add_action('send_headers', [$this, 'add_link_headers']);
        
        // Add alternate link tag to head
        add_action('wp_head', [$this, 'add_alternate_link_tag'], 99);
    }
    
    /**
     * Register rewrite routes.
     */
    public function register_routes() {
        add_rewrite_rule(
            '^llm\.txt$',
            'index.php?raidy_llm_manifest=1',
            'top'
        );
    }
    
    /**
     * Add Link header to HTTP response for HTML pages.
     */
    public function add_link_headers() {
        global $post;
        
        if (!$post) {
            return;
        }
        
        // Check if we're in the main query
        if (!is_main_query()) {
            return;
        }
        
        // Only add header on singular posts/pages
        if (!is_singular(['post', 'page'])) {
            return;
        }
        
        $url = get_permalink($post->ID);
        header("Link: <{$url}>; rel=\"alternate\"; type=\"text/markdown\"");
    }
    
    /**
     * Add alternate link tag to HTML head.
     */
    public function add_alternate_link_tag() {
        global $post;
        
        if (!$post) {
            return;
        }
        
        // Only on singular posts/pages
        if (!is_singular(['post', 'page'])) {
            return;
        }
        
        $url = get_permalink($post->ID);
        echo "\n<link rel=\"alternate\" type=\"text/markdown\" href=\"{$url}\">\n";
    }
}