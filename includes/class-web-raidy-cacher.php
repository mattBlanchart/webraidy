<?php
/**
 * Cache manager for Web-rAIdy plugin.
 */

namespace WebRaidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for managing Markdown cache files.
 */
class Cacher {
    
    /**
     * Get cache directory path.
     *
     * @return string
     */
    public function get_cache_dir() {
        return WP_CONTENT_DIR . '/cache/web-raidy';
    }
    
    /**
     * Get cache file path for a post.
     *
     * @param int $post_id Post ID.
     * @return string|false Cache file path or false if invalid.
     */
    public function get_cache_path($post_id) {
        $post_id = (int)$post_id;
        
        if ($post_id <= 0) {
            return false;
        }
        
        // Get post modified time for cache key
        $post_modified = get_post_modified_time('U', true, $post_id);
        if ($post_modified === false) {
            return false;
        }
        
        // Build a filesystem-safe cache key from sanitized components.
        $cache_version = sanitize_key((string) get_option('web_raidy_cache_version', '1'));
        if ($cache_version === '') {
            $cache_version = '1';
        }
        
        return $this->get_cache_dir() . "/web_raidy_post_{$post_id}_{$post_modified}_{$cache_version}.md";
    }
    
    /**
     * Check if cache exists for a post.
     *
     * @param int $post_id Post ID.
     * @return bool True if cache exists, false otherwise.
     */
    public function has_cache($post_id) {
        $cache_path = $this->get_cache_path($post_id);
        
        return $cache_path && file_exists($cache_path);
    }
    
    /**
     * Get cached Markdown content.
     *
     * @param int $post_id Post ID.
     * @return string|false Cached content or false if not found.
     */
    public function get_cache($post_id) {
        $cache_path = $this->get_cache_path($post_id);
        
        if (!$cache_path || !file_exists($cache_path)) {
            return false;
        }
        
        return file_get_contents($cache_path);
    }
    
    /**
     * Save Markdown content to cache.
     *
     * @param int   $post_id Post ID.
     * @param string $markdown Markdown content.
     * @return bool True if saved, false otherwise.
     */
    public function save_cache($post_id, $markdown) {
        $cache_path = $this->get_cache_path($post_id);
        
        if (!$cache_path) {
            return false;
        }
        
        // Ensure cache directory exists
        $dir = dirname($cache_path);
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
            
            // Create .htaccess to prevent direct access
            $htaccess_path = $dir . '/.htaccess';
            if (!file_exists($htaccess_path)) {
                $content = "Order Deny,Allow\nDeny from All\n";
                file_put_contents($htaccess_path, $content);
            }
        }
        
        return file_put_contents($cache_path, $markdown) !== false;
    }
    
    /**
     * Delete cache for a post.
     *
     * @param int $post_id Post ID.
     * @return bool True if deleted, false otherwise.
     */
    public function delete_cache($post_id) {
        $post_id = (int)$post_id;
        
        if ($post_id <= 0) {
            return false;
        }
        
        // Delete all cache files for this post
        $cache_dir = $this->get_cache_dir();
        $pattern = "/web_raidy_post_{$post_id}_.*\\.md$/";
        
        if (!file_exists($cache_dir)) {
            return false;
        }
        
        $files = glob($cache_dir . '/*');
        $deleted = 0;
        
        foreach ($files as $file) {
            if (preg_match($pattern, basename($file))) {
                unlink($file);
                $deleted++;
            }
        }
        
        return $deleted > 0 || !glob($cache_dir . "/web_raidy_post_{$post_id}_*.md");
    }
    
    /**
     * Clear all cache.
     */
    public function clear_all_cache() {
        $cache_dir = $this->get_cache_dir();
        
        if (!file_exists($cache_dir)) {
            return;
        }
        
        $files = glob($cache_dir . '/*');
        
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
    
    /**
     * Regenerate cache for a post.
     *
     * @param int $post_id Post ID.
     * @return string|false New cached content or false on error.
     */
    public function regenerate_cache($post_id) {
        $this->delete_cache($post_id);
        
        // Use converter to get markdown
        require_once __DIR__ . '/class-web-raidy-converter.php';
        $converter = new Converter();
        
        return $converter->convert_to_markdown($post_id);
    }
}