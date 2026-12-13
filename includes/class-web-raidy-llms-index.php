<?php
/**
 * llms.txt index generator for Web-rAIdy.
 */

namespace WebRaidy;

defined('ABSPATH') || exit;

/**
 * Class responsible for generating the llms.txt index.
 */
class LLMS_Index {
    
    /**
     * Initialize the index.
     */
    public function init() {
        // Add query var
        add_filter('query_vars', [$this, 'add_query_var']);
        
        // Handle template redirect for llms.txt
        add_action('template_redirect', [$this, 'handle_llms_txt'], 0);
    }
    
    /**
     * Add the index query variable.
     *
     * @param array $vars Query variables.
     * @return array Modified query variables.
     */
    public function add_query_var($vars) {
        $vars[] = 'web_raidy_llms_txt';
        return $vars;
    }
    
    /**
     * Handle the llms.txt endpoint.
     */
    public function handle_llms_txt() {
        global $wp_query;
        
        if (!isset($wp_query->query_vars['web_raidy_llms_txt'])) {
            return;
        }

        status_header(200);
        header('Content-Type: text/plain; charset=UTF-8');
        // Plain-text endpoint; content is built from sanitized post data (tags stripped, URLs validated).
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Intentional raw output for the text/plain response.
        echo $this->get_llms_txt();
        exit;
    }

    /**
     * Generate a concise index of public, unprotected content.
     */
    private function get_llms_txt() {
        $lines = ['# ' . web_raidy_markdown_text(get_bloginfo('name'))];
        $description = web_raidy_markdown_text(get_bloginfo('description'));
        if ($description !== '') {
            $lines[] = '> ' . $description;
        }
        if (empty(web_raidy_get_settings()['enabled'])) {
            return implode("\n\n", $lines) . "\n";
        }

        $types = [];
        foreach (web_raidy_get_allowed_post_types() as $type) {
            $object = get_post_type_object($type);
            if ($object && $object->publicly_queryable) {
                $types[] = $type;
            }
        }

        if ($types) {
            $query = new \WP_Query([
                'post_type' => $types,
                'post_status' => 'publish',
                'has_password' => false,
                'posts_per_page' => 100,
                'orderby' => 'date',
                'order' => 'DESC',
                'no_found_rows' => true,
            ]);
            $links = [];
            foreach ($query->posts as $post) {
                if ($post->post_status !== 'publish' || !empty($post->post_password) ||
                    !in_array($post->post_type, $types, true)) {
                    continue;
                }

                $title = web_raidy_markdown_text(get_the_title($post->ID));
                $url = web_raidy_markdown_url(get_permalink($post->ID));
                if ($title !== '' && $url !== '') {
                    $links[] = '- [' . $title . '](' . $url . ')';
                }
            }
            if ($links) {
                $lines[] = '## Content';
                $lines[] = implode("\n", $links);
            }
        }

        return implode("\n\n", $lines) . "\n";
    }
}