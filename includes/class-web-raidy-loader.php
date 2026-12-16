<?php
/**
 * Loader class for Web-rAIdy plugin.
 */

namespace WebRaidy;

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
        add_action('init', [$this, 'maybe_flush_rewrite_rules'], 20);
        
        // Add link headers to HTML output
        add_action('send_headers', [$this, 'add_link_headers']);
        
        // Add alternate link tag to head
        add_action('wp_head', [$this, 'add_alternate_link_tag'], 99);

        add_filter('robots_txt', [$this, 'add_content_signals'], 20);
    }

    /**
     * Add the configured signals to the WordPress-generated robots.txt.
     */
    public function add_content_signals($output) {
        $settings = get_option('web_raidy_content_signals', []);
        if (!is_array($settings)) {
            Logger::log('Web-rAIdy: invalid Content Signals settings.');
            return $output;
        }

        $signals = [];
        foreach (['search', 'ai-input', 'ai-train'] as $name) {
            if (isset($settings[$name]) && in_array($settings[$name], ['yes', 'no'], true)) {
                $signals[] = $name . '=' . $settings[$name];
            } elseif (isset($settings[$name]) && $settings[$name] !== '') {
                Logger::log('Web-rAIdy: invalid Content Signal value for ' . $name . '.');
                return $output;
            }
        }
        if (!$signals) {
            return $output;
        }

        if (preg_match('/^[ \t]*content-signal[ \t]*:/im', $output)) {
            if (!get_transient('web_raidy_signals_conflict')) {
                Logger::log('Web-rAIdy: existing Content-signal directive; configured signals were not added.');
                set_transient('web_raidy_signals_conflict', 1, 12 * HOUR_IN_SECONDS);
            }
            return $output;
        }

        return rtrim($output, "\r\n") . "\n\nUser-agent: *\nContent-signal: " . implode(', ', $signals) . "\n";
    }
    
    /**
     * Register rewrite routes.
     */
    public function register_routes() {
        add_rewrite_rule(
            '^llms\.txt$',
            'index.php?web_raidy_llms_txt=1',
            'top'
        );
    }

    /**
     * Register the new endpoint on existing installations.
     */
    public function maybe_flush_rewrite_rules() {
        if (get_option('web_raidy_rewrite_version') !== '3') {
            flush_rewrite_rules(false);
            update_option('web_raidy_rewrite_version', '3', false);
        }
    }
    
    /**
     * Add Link header to HTTP response for HTML pages.
     */
    public function add_link_headers() {
        if (!is_main_query() || empty(web_raidy_get_settings()['enabled'])) {
            return;
        }

        $manifest_url = esc_url_raw(home_url('/llms.txt'));
        header('Link: <' . $manifest_url . '>; rel="describedby"; type="text/plain"', false);

        if (is_singular(web_raidy_get_allowed_post_types()) || (is_front_page() && is_home())) {
            header('Vary: Accept', false);
        }

        $url = $this->get_markdown_url();
        if ($url !== '') {
            header('Link: <' . $url . '>; rel="alternate"; type="text/markdown"', false);
        }
    }
    
    /**
     * Add alternate link tag to HTML head.
     */
    public function add_alternate_link_tag() {
        if (empty(web_raidy_get_settings()['enabled'])) {
            return;
        }

        echo "\n<link rel=\"describedby\" type=\"text/plain\" href=\"" . esc_url(home_url('/llms.txt')) . "\">\n";
        $url = $this->get_markdown_url();
        if ($url !== '') {
            echo '<link rel="alternate" type="text/markdown" href="' . esc_url($url) . '">' . "\n";
        }
    }

    private function get_markdown_url() {
        if (is_front_page() && is_home()) {
            return web_raidy_markdown_url(home_url('/'));
        }

        if (!is_singular(web_raidy_get_allowed_post_types())) {
            return '';
        }

        $post = get_queried_object();
        if (!$post || $post->post_status !== 'publish' || !empty($post->post_password)) {
            return '';
        }

        return web_raidy_markdown_url(get_permalink($post->ID));
    }
}