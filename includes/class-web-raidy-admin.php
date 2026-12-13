<?php
/**
 * Admin class for Web-rAIdy plugin.
 */

namespace WebRaidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for admin interface and settings.
 */
class Admin {
    
    /**
     * Initialize admin functionality.
     */
    public function init() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('save_post', [$this, 'clear_cache_on_save'], 10, 2);
        add_action('transition_post_status', [$this, 'clear_cache_on_status_change'], 10, 3);
        add_action('admin_init', [$this, 'handle_clear_cache']);
    }
    
    /**
     * Add admin menu.
     */
    public function add_admin_menu() {
        add_options_page(
            __('Web-rAIdy Settings', 'web-raidy'),
            __('Web-rAIdy', 'web-raidy'),
            'manage_options',
            'web-raidy-settings',
            [$this, 'settings_page']
        );
    }
    
    /**
     * Register plugin settings.
     */
    public function register_settings() {
        register_setting(
            'web_raidy_settings_group',
            'web_raidy_settings',
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default' => $this->get_default_settings(),
            ]
        );
        register_setting(
            'web_raidy_settings_group',
            'web_raidy_content_signals',
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitize_content_signals'],
                'default' => [],
            ]
        );
        
        // Add settings sections
        add_settings_section(
            'web_raidy_main_section',
            __('General Settings', 'web-raidy'),
            [$this, 'section_callback'],
            'web-raidy-settings'
        );
        
        // Enabled setting
        add_settings_field(
            'web_raidy_enabled',
            __('Enable Markdown Exposition', 'web-raidy'),
            [$this, 'render_enabled_field'],
            'web-raidy-settings',
            'web_raidy_main_section'
        );
        
        // Post types setting
        add_settings_field(
            'web_raidy_post_types',
            __('Content Types to Expose', 'web-raidy'),
            [$this, 'render_post_types_field'],
            'web-raidy-settings',
            'web_raidy_main_section'
        );
        
        // Cache enabled setting
        add_settings_field(
            'web_raidy_cache_enabled',
            __('Enable Markdown Cache', 'web-raidy'),
            [$this, 'render_cache_enabled_field'],
            'web-raidy-settings',
            'web_raidy_main_section'
        );

        add_settings_section(
            'web_raidy_signals_section',
            __('Content Signals for AI', 'web-raidy'),
            [$this, 'signals_section_callback'],
            'web-raidy-settings'
        );
        foreach ([
            'search' => __('Search indexing', 'web-raidy'),
            'ai-input' => __('Content used for AI answers', 'web-raidy'),
            'ai-train' => __('AI model training', 'web-raidy'),
        ] as $signal => $label) {
            add_settings_field(
                'web_raidy_signal_' . $signal,
                $label,
                [$this, 'render_signal_field'],
                'web-raidy-settings',
                'web_raidy_signals_section',
                ['label_for' => 'web_raidy_signal_' . $signal, 'signal' => $signal]
            );
        }
    }
    
    /**
     * Get default settings.
     *
     * @return array Default settings.
     */
    public function get_default_settings() {
        return [
            'enabled' => 1,
            'post_types' => ['post', 'page'],
            'include_inherit' => false,
            'cache_enabled' => true,
            'cache_version' => '1',
        ];
    }
    
    /**
     * Sanitize settings input.
     *
     * @param array $input Settings input.
     * @return array Sanitized settings.
     */
    public function sanitize_settings($input) {
        $output = $this->get_default_settings();
        
        $output['enabled'] = isset($input['enabled']) && filter_var($input['enabled'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        
        // Post types
        if (isset($input['post_types']) && is_array($input['post_types'])) {
            $allowed_types = $this->get_available_post_types();
            $output['post_types'] = array_values(array_intersect($input['post_types'], $allowed_types));
            
            // Ensure at least one type is selected
            if (empty($output['post_types'])) {
                $output['post_types'] = ['post', 'page'];
            }
        }
        
        $output['cache_enabled'] = isset($input['cache_enabled']) && filter_var($input['cache_enabled'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        
        return $output;
    }

    /**
     * Validate the three independent Content Signals.
     */
    public function sanitize_content_signals($input) {
        $previous = get_option('web_raidy_content_signals', []);
        if (!is_array($previous)) {
            $previous = [];
        }

        $output = [];
        foreach (['search', 'ai-input', 'ai-train'] as $signal) {
            if (!is_array($input) || !isset($input[$signal]) ||
                !in_array($input[$signal], ['', 'yes', 'no'], true)) {
                add_settings_error(
                    'web_raidy_content_signals',
                    'web_raidy_invalid_content_signal',
                    __('Invalid Content Signals. The previous choices were retained.', 'web-raidy')
                );
                return $previous;
            }
            $output[$signal] = $input[$signal];
        }
        return $output;
    }

    public function signals_section_callback() {
        echo '<p>' . esc_html__('Choose how automated systems may use your content. These preferences are voluntary and do not block access.', 'web-raidy') . '</p>';
        echo '<p>' . esc_html__('Signals are added only to WordPress-generated robots.txt. A physical file or another Content-signal directive may prevent publication. Check your public robots.txt after saving; clear any site or server cache if needed.', 'web-raidy') . '</p>';
        if (get_transient('web_raidy_signals_conflict')) {
            echo '<p class="notice notice-warning inline">' . esc_html__('An existing Content-signal was detected in the last 12 hours. Web-rAIdy did not add its own signals to that response.', 'web-raidy') . '</p>';
        }
    }

    public function render_signal_field($args) {
        $settings = get_option('web_raidy_content_signals', []);
        $signal = $args['signal'];
        $value = is_array($settings) && isset($settings[$signal]) ? $settings[$signal] : '';
        ?>
        <select id="<?php echo esc_attr('web_raidy_signal_' . $signal); ?>" name="<?php echo esc_attr('web_raidy_content_signals[' . $signal . ']'); ?>">
            <option value="" <?php selected($value, ''); ?>><?php esc_html_e('No preference', 'web-raidy'); ?></option>
            <option value="yes" <?php selected($value, 'yes'); ?>><?php esc_html_e('Allow', 'web-raidy'); ?></option>
            <option value="no" <?php selected($value, 'no'); ?>><?php esc_html_e('Disallow', 'web-raidy'); ?></option>
        </select>
        <?php
    }
    
    /**
     * Get available post types.
     *
     * @return array Available post type slugs.
     */
    private function get_available_post_types() {
        $post_types = get_post_types(['public' => true], 'names');
        
        // Remove built-in types we don't want to expose by default
        $exclude = ['attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset'];
        
        return array_diff(array_keys($post_types), $exclude);
    }
    
    /**
     * Section callback.
     */
    public function section_callback() {
        echo '<p>' . esc_html__('Configure how Web-rAIdy exposes your content to LLMs and AI agents.', 'web-raidy') . '</p>';
    }
    
    /**
     * Render enabled field.
     */
    public function render_enabled_field() {
        $settings = web_raidy_get_settings();
        ?>
        <label>
            <input type="checkbox" name="web_raidy_settings[enabled]" value="1" <?php checked($settings['enabled'], 1); ?> />
            <?php esc_html_e('Enable Markdown content negotiation via Accept header.', 'web-raidy'); ?>
        </label>
        <?php
    }
    
    /**
     * Render post types field.
     */
    public function render_post_types_field() {
        $settings = web_raidy_get_settings();
        $available_types = $this->get_available_post_types();
        
        foreach ($available_types as $type) {
            $post_type_obj = get_post_type_object($type);
            
            if (!$post_type_obj || !$post_type_obj->show_ui) {
                continue;
            }
            
            $is_selected = in_array($type, $settings['post_types']);
            
            ?>
            <label style="display: block; margin-bottom: 5px;">
                <input type="checkbox" name="web_raidy_settings[post_types][]" value="<?php echo esc_attr($type); ?>" <?php checked($is_selected); ?> />
                <?php echo esc_html($post_type_obj->labels->name); ?>
            </label>
            <?php
        }
        
        echo '<p class="description">' . esc_html__('Select which content types should be exposed via Markdown.', 'web-raidy') . '</p>';
    }
    
    /**
     * Render cache enabled field.
     */
    public function render_cache_enabled_field() {
        $settings = web_raidy_get_settings();
        ?>
        <label>
            <input type="checkbox" name="web_raidy_settings[cache_enabled]" value="1" <?php checked($settings['cache_enabled'], 1); ?> />
            <?php esc_html_e('Enable caching of generated Markdown content.', 'web-raidy'); ?>
        </label>
        <?php
    }
    
    /**
     * Clear cache when post is saved.
     *
     * @param int     $post_id Post ID.
     * @param \WP_Post $post Post object.
     */
    public function clear_cache_on_save($post_id, $post) {
        // Don't clear on autosave or revision
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        if (wp_is_post_revision($post_id)) {
            return;
        }
        
        // Clear cache for this post
        require_once __DIR__ . '/class-web-raidy-cacher.php';
        $cacher = new Cacher();
        $cacher->delete_cache($post_id);
    }
    
    /**
     * Clear cache when post status changes.
     *
     * @param string  $new_status New status.
     * @param string  $old_status Old status.
     * @param \WP_Post $post Post object.
     */
    public function clear_cache_on_status_change($new_status, $old_status, $post) {
        // Only for publish transitions
        if ($new_status === 'publish' || $old_status === 'publish') {
            require_once __DIR__ . '/class-web-raidy-cacher.php';
            $cacher = new Cacher();
            $cacher->delete_cache($post->ID);
        }
    }
    
    /**
     * Handle "Clear Cache" form submission (PRG pattern).
     */
    public function handle_clear_cache() {
        if (!isset($_POST['clear_cache'])) {
            return;
        }
        
        $nonce = isset($_POST['web_raidy_clear_cache_nonce']) ? sanitize_text_field(wp_unslash($_POST['web_raidy_clear_cache_nonce'])) : '';
        
        if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, 'web_raidy_clear_cache')) {
            return;
        }
        
        require_once __DIR__ . '/class-web-raidy-cacher.php';
        $cacher = new Cacher();
        $cacher->clear_all_cache();
        
        wp_safe_redirect(add_query_arg('cache_cleared', '1', admin_url('options-general.php?page=web-raidy-settings')));
        exit;
    }

    /**
     * Settings page HTML.
     */
    public function settings_page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Web-rAIdy - LLM Markdown Exposer', 'web-raidy'); ?></h1>
            
            <?php settings_errors(); ?>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('web_raidy_settings_group');
                do_settings_sections('web-raidy-settings');
                submit_button();
                ?>
            </form>
            
            <hr>
            
            <h2><?php esc_html_e('Cache Management', 'web-raidy'); ?></h2>
            
            <p><?php esc_html_e('Clear the Markdown cache to force regeneration of all content.', 'web-raidy'); ?></p>
            
            <?php
            $cache_dir = WP_CONTENT_DIR . '/cache/web-raidy';
            $cache_count = 0;
            if (file_exists($cache_dir)) {
                $cache_files = glob($cache_dir . '/*');
                if ($cache_files !== false) {
                    $cache_count = count(array_filter($cache_files, 'is_file'));
                }
                
                echo '<p><strong>' . esc_html(sprintf(_n('%d cache file', '%d cache files', $cache_count, 'web-raidy'), $cache_count)) . '</strong></p>';
            } else {
                echo '<p>' . esc_html__('Cache directory does not exist yet.', 'web-raidy') . '</p>';
            }
            
            // Clear cache button
            if (current_user_can('manage_options')) {
                ?>
                <?php
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success flag set by a redirect; WPCS warns on any $_GET read outside a nonce-verified form handler, but no form data is processed here.
                $cache_cleared = isset($_GET['cache_cleared']);
                ?>
                <?php if ($cache_cleared) : ?>
                    <div class="notice notice-success is-dismissible" style="margin-top: 10px;">
                        <p><?php esc_html_e('Cache cleared successfully.', 'web-raidy'); ?></p>
                    </div>
                <?php endif; ?>
                <form method="post" style="margin-top: 10px;">
                    <?php wp_nonce_field('web_raidy_clear_cache', 'web_raidy_clear_cache_nonce'); ?>
                    <button type="submit" name="clear_cache" class="button button-secondary">
                        <?php esc_html_e('Clear Cache', 'web-raidy'); ?>
                    </button>
                </form>
                <?php
            }
            
            // Info box
            echo '<div class="notice notice-info" style="margin-top: 20px;">';
            echo '<h3>' . esc_html__('How to Use', 'web-raidy') . '</h3>';
            echo '<ul>';
            echo '<li><strong>' . esc_html__('URL canonique', 'web-raidy') . ':</strong> ' . esc_html__('Les contenus restent à leur URL habituelle (ex: /articles/mon-article)', 'web-raidy') . '</li>';
            echo '<li><strong>' . esc_html__('Markdown via Accept header', 'web-raidy') . ':</strong> ' . esc_html__('Envoyez l’en-tête Accept: text/markdown pour obtenir le contenu en Markdown', 'web-raidy') . '</li>';
            echo '<li><strong>' . esc_html__('Index', 'web-raidy') . ':</strong> <a href="' . esc_url(home_url('/llms.txt')) . '" target="_blank">' . esc_html__('/llms.txt', 'web-raidy') . '</a></li>';
            echo '</ul>';
            echo '</div>';
        }
    }

/**
 * Initialize admin class if in admin area.
 */
function web_raidy_init_admin() {
    $admin = new Admin();
    $admin->init();
}
add_action('plugins_loaded', 'WebRaidy\web_raidy_init_admin');