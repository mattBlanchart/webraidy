<?php
/**
 * Installation script for Web-rAIdy plugin.
 */

defined('ABSPATH') || exit;

/**
 * Install Web-rAIdy plugin.
 */
function web_raidy_install() {
    // Create cache directory
    $cache_dir = WP_CONTENT_DIR . '/cache/web-raidy';
    
    if (!file_exists($cache_dir)) {
        wp_mkdir_p($cache_dir);
        
        // Create .htaccess to prevent direct access
        $htaccess_path = $cache_dir . '/.htaccess';
        $htaccess_content = "Order Deny,Allow\nDeny from All\n";
        file_put_contents($htaccess_path, $htaccess_content);
    }
    
    // Set default options
    web_raidy_set_default_options();
    
    // Register rewrite rules
    web_raidy_register_rewrite_rules();
    
    // Flush rewrite rules
    flush_rewrite_rules();
    update_option('web_raidy_rewrite_version', '3', false);
}

/**
 * Uninstall Web-rAIdy plugin.
 */
function web_raidy_uninstall() {
    // Clear cache directory
    $cache_dir = WP_CONTENT_DIR . '/cache/web-raidy';
    
    if (file_exists($cache_dir)) {
        web_raidy_clear_cache_dir($cache_dir);
    }
    
    // Delete options
    delete_option('web_raidy_settings');
    delete_option('web_raidy_rewrite_version');
    delete_option('web_raidy_content_signals');
    delete_transient('web_raidy_signals_conflict');
}

/**
 * Set default plugin options.
 */
function web_raidy_set_default_options() {
    $defaults = [
        'enabled' => 1,
        'post_types' => ['post', 'page'],
        'include_inherit' => false,
        'cache_enabled' => true,
        'cache_version' => '1',
    ];
    
    if (!get_option('web_raidy_settings')) {
        add_option('web_raidy_settings', $defaults, '', false);
    }
}

/**
 * Register rewrite rules for the /llms.txt endpoint.
 */
function web_raidy_register_rewrite_rules() {
    add_rewrite_rule(
        '^llms\.txt$',
        'index.php?web_raidy_llms_txt=1',
        'top'
    );
}

// Add query vars for our custom endpoints
add_filter('query_vars', 'web_raidy_add_query_vars');

/**
 * Add query vars for our custom endpoints.
 */
function web_raidy_add_query_vars($vars) {
    $vars[] = 'web_raidy_llms_txt';
    return $vars;
}

/**
 * Clear cache directory recursively.
 */
function web_raidy_clear_cache_dir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    
    $files = array_diff(scandir($dir), ['.', '..']);
    
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        
        if (is_dir($path)) {
            web_raidy_clear_cache_dir($path);
            rmdir($path);
        } else {
            unlink($path);
        }
    }
}