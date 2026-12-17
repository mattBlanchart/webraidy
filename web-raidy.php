<?php
/**
 * Plugin Name: Web-rAIdy - LLM Markdown Exposer
 * Description: Expose WordPress content as optimized Markdown for LLMs and AI agents, via HTTP Content Negotiation.
 * Version: 1.0.1
 * Author: Matthieu Blanchart
 * Author URI: https://www.linkedin.com/in/matthieublanchart/
 * Text Domain: web-raidy
 * Requires PHP: 8.1
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;

// Plugin version
define('WEB_RAIDY_VERSION', '1.0.1');

// File path
define('WEB_RAIDY_FILE__', __FILE__);
define('WEB_RAIDY_PATH__', plugin_dir_path(WEB_RAIDY_FILE__));

// URL path
define('WEB_RAIDY_URL__', plugin_dir_url(WEB_RAIDY_FILE__));
define('WEB_RAIDY_PLUGIN_BASENAME', plugin_basename(WEB_RAIDY_FILE__));

// Check PHP version
if (version_compare(PHP_VERSION, '8.1', '<')) {
    add_action('admin_notices', 'web_raidy_php_version_notice');
    return;
}

/**
 * Admin notice for PHP version requirement.
 */
function web_raidy_php_version_notice() {
    ?>
    <div class="notice error">
        <p><?php esc_html_e('Web-rAIdy plugin requires PHP 8.1 or higher.', 'web-raidy'); ?></p>
    </div>
    <?php
}

// Include core classes - order matters due to dependencies
require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-logger.php';
require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-loader.php';
require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-cacher.php';
require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-converter.php';
require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-content-negotiator.php';
require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-llms-index.php';

// Include admin interface (settings page, cache management) - admin area only
if (is_admin()) {
    require_once WEB_RAIDY_PATH__ . 'includes/class-web-raidy-admin.php';
}

// Initialize the plugin
function web_raidy_init() {
    $loader = new \WebRaidy\Loader();
    
    // Register hooks (routes are registered inside)
    $loader->register_hooks();
    
    // Content negotiation
    $negotiator = new \WebRaidy\Content_Negotiator();
    $negotiator->init();
    
    // Agent discovery index
    $llms_index = new \WebRaidy\LLMS_Index();
    $llms_index->init();
}

add_action('plugins_loaded', 'web_raidy_init');

// Activation hook
register_activation_hook(WEB_RAIDY_FILE__, 'web_raidy_activate');
function web_raidy_activate() {
    require_once WEB_RAIDY_PATH__ . 'install.php';
    web_raidy_install();
}

// Deactivation hook
register_deactivation_hook(WEB_RAIDY_FILE__, 'web_raidy_deactivate');
function web_raidy_deactivate() {
    // Cleanup on deactivation if needed
}