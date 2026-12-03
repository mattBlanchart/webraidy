<?php
/**
 * LLM Manifest generator for rAidy plugin.
 */

namespace Raidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for generating the /llm.txt endpoint.
 */
class LLM_Manifest {
    
    /**
     * Initialize the LLM manifest.
     */
    public function init() {
        // Add query var
        add_filter('query_vars', [$this, 'add_query_var']);
        
        // Handle template redirect for llm.txt
        add_action('template_redirect', [$this, 'handle_llm_manifest'], 0);
    }
    
    /**
     * Add query variable for llm manifest.
     *
     * @param array $vars Query variables.
     * @return array Modified query variables.
     */
    public function add_query_var($vars) {
        $vars[] = 'raidy_llm_manifest';
        return $vars;
    }
    
    /**
     * Handle the llm.txt endpoint.
     */
    public function handle_llm_manifest() {
        global $wp_query;
        
        // Check if we're requesting the llm manifest
        if (!isset($wp_query->query_vars['raidy_llm_manifest'])) {
            return;
        }
        
        // Output JSON manifest
        $this->output_json_manifest();
        
        exit;
    }
    
    /**
     * Output the JSON manifest.
     */
    private function output_json_manifest() {
        // Send headers
        header('Content-Type: application/json; charset=UTF-8');
        header('Vary: Accept');
        
        // Get manifest data
        $manifest = $this->get_manifest_data();
        
        // Output as JSON
        echo wp_json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
    
    /**
     * Get manifest data.
     *
     * @return array Manifest data.
     */
    private function get_manifest_data() {
        $settings = raidy_get_settings();
        
        // Build items list
        $items = [];
        
        foreach ($settings['post_types'] as $post_type) {
            $type_items = $this->get_posts_for_post_type($post_type);
            $items = array_merge($items, $type_items);
        }
        
        return [
            'site_name' => get_bloginfo('name'),
            'site_url' => home_url('/'),
            'description' => get_bloginfo('description'),
            'version' => RAIDY_VERSION,
            'generated_at' => current_time('c'),
            'items_count' => count($items),
            'items' => $items,
        ];
    }
    
    /**
     * Get posts for a specific post type.
     *
     * @param string $post_type Post type slug.
     * @return array Array of post items.
     */
    private function get_posts_for_post_type($post_type) {
        $args = [
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => -1, // Get all posts
            'orderby' => 'date',
            'order' => 'DESC',
        ];
        
        $query = new \WP_Query($args);
        
        $items = [];
        
        if ($query->have_posts()) {
            foreach ($query->posts as $post) {
                $item = $this->format_post_item($post);
                
                // Only add if post has title (basic check)
                if (!empty($item['title'])) {
                    $items[] = $item;
                }
            }
        }
        
        wp_reset_postdata();
        
        return $items;
    }
    
    /**
     * Format a post into manifest item.
     *
     * @param \WP_Post $post Post object.
     * @return array Formatted item.
     */
    private function format_post_item($post) {
        // Get excerpt or generate from content
        $excerpt = $post->post_excerpt;
        
        if (empty($excerpt)) {
            $content = wp_strip_all_tags($post->post_content);
            $excerpt = mb_substr($content, 0, 250);
            
            if (mb_strlen($content) > 250) {
                $excerpt .= '...';
            }
        }
        
        // Get categories
        $categories = get_the_category($post->ID);
        $category_names = [];
        if ($categories) {
            $category_names = array_filter(array_column($categories, 'name'));
        }
        
        // Get tags
        $tags = get_the_tags($post->ID);
        $tag_names = [];
        if ($tags) {
            $tag_names = array_filter(array_column($tags, 'name'));
        }
        
        return [
            'title' => get_the_title($post->ID),
            'url' => get_permalink($post->ID),
            'type' => $post->post_type,
            'published' => get_the_date('c', $post->ID),
            'modified' => get_the_modified_date('c', $post->ID),
            'excerpt' => $excerpt,
            'categories' => $category_names,
            'tags' => $tag_names,
            'author' => get_the_author_meta('display_name', $post->post_author),
        ];
    }
}