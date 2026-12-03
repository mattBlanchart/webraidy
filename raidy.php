<?php
/**
 * Plugin Name: rAidy - LLM Markdown Exposer
 * Description: Expose WordPress content as optimized Markdown for LLMs and AI agents, via HTTP Content Negotiation.
 * Version: 1.0.0
 * Author: Matthieu Blanchart
 * Author URI: https://www.linkedin.com/in/matthieublanchart/
 * Text Domain: raidy
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;

// Plugin version
define('RAIDY_VERSION', '1.0.0');

// File path
define('RAIDY_FILE__', __FILE__);
define('RAIDY_PATH__', plugin_dir_path(RAIDY_FILE__));

// URL path
define('RAIDY_URL__', plugin_dir_url(RAIDY_FILE__));
define('RAIDY_PLUGIN_BASENAME', plugin_basename(RAIDY_FILE__));

// Check PHP version
if (version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', 'raidy_php_version_notice');
    return;
}

/**
 * Admin notice for PHP version requirement.
 */
function raidy_php_version_notice() {
    ?>
    <div class="notice error">
        <p><?php esc_html_e('rAidy plugin requires PHP 8.1 or higher.', 'raidy'); ?></p>
    </div>
    <?php
}

// Include core classes - order matters due to dependencies
require_once RAIDY_PATH__ . 'includes/class-raidy-loader.php';
require_once RAIDY_PATH__ . 'includes/class-raidy-cacher.php';
require_once RAIDY_PATH__ . 'includes/class-raidy-converter.php';
require_once RAIDY_PATH__ . 'includes/class-raidy-content-negotiator.php';
require_once RAIDY_PATH__ . 'includes/class-raidy-llm-manifest.php';

// Include admin interface (settings page, cache management) - admin area only
if (is_admin()) {
    require_once RAIDY_PATH__ . 'includes/class-raidy-admin.php';
}

// Initialize the plugin
function raidy_init() {
    $loader = new \Raidy\Loader();
    
    // Register hooks (routes are registered inside)
    $loader->register_hooks();
    
    // Content negotiation
    $negotiator = new \Raidy\Content_Negotiator();
    $negotiator->init();
    
    // LLM Manifest
    $manifest = new \Raidy\LLM_Manifest();
    $manifest->init();
}

add_action('plugins_loaded', 'raidy_init');

// Activation hook
register_activation_hook(RAIDY_FILE__, 'raidy_activate');
function raidy_activate() {
    require_once RAIDY_PATH__ . 'install.php';
    raidy_install();
}

// Deactivation hook
register_deactivation_hook(RAIDY_FILE__, 'raidy_deactivate');
function raidy_deactivate() {
    // Cleanup on deactivation if needed
}