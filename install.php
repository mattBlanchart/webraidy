<?php
/**
 * Installation script for rAidy plugin.
 */

defined('ABSPATH') || exit;

/**
 * Install rAidy plugin.
 */
function raidy_install() {
    // Create cache directory
    $cache_dir = WP_CONTENT_DIR . '/cache/raidy';
    
    if (!file_exists($cache_dir)) {
        wp_mkdir_p($cache_dir);
        
        // Create .htaccess to prevent direct access
        $htaccess_path = $cache_dir . '/.htaccess';
        $htaccess_content = "Order Deny,Allow\nDeny from All\n";
        file_put_contents($htaccess_path, $htaccess_content);
    }
    
    // Set default options
    raidy_set_default_options();
    
    // Register rewrite rules
    raidy_register_rewrite_rules();
    
    // Flush rewrite rules
    flush_rewrite_rules();
}

/**
 * Uninstall rAidy plugin.
 */
function raidy_uninstall() {
    // Clear cache directory
    $cache_dir = WP_CONTENT_DIR . '/cache/raidy';
    
    if (file_exists($cache_dir)) {
        raidy_clear_cache_dir($cache_dir);
    }
    
    // Delete options
    delete_option('raidy_settings');
}

/**
 * Set default plugin options.
 */
function raidy_set_default_options() {
    $defaults = [
        'enabled' => 1,
        'post_types' => ['post', 'page'],
        'include_inherit' => false,
        'cache_enabled' => true,
        'cache_version' => '1',
    ];
    
    if (!get_option('raidy_settings')) {
        add_option('raidy_settings', $defaults, '', 'no');
    }
}

/**
 * Register rewrite rules for /llm.txt endpoint.
 */
function raidy_register_rewrite_rules() {
    // llm.txt endpoint
    add_rewrite_rule(
        '^llm\.txt$',
        'index.php?raidy_llm_manifest=1',
        'top'
    );
}

// Add query vars for our custom endpoints
add_filter('query_vars', 'raidy_add_query_vars');

/**
 * Add query vars for our custom endpoints.
 */
function raidy_add_query_vars($vars) {
    $vars[] = 'raidy_llm_manifest';
    return $vars;
}

/**
 * Clear cache directory recursively.
 */
function raidy_clear_cache_dir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    
    $files = array_diff(scandir($dir), ['.', '..']);
    
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        
        if (is_dir($path)) {
            raidy_clear_cache_dir($path);
            rmdir($path);
        } else {
            unlink($path);
        }
    }
}