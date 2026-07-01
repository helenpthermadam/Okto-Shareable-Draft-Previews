<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Preview Handler – Renders draft via ?sdp=token
 */
class OSDP_Preview_Handler {
    public static function init() {
        add_filter('query_vars', fn($vars) => array_merge($vars, ['osdp']));
        
        // THIS IS THE FIX: Use template_redirect, NOT parse_request
        add_action('template_redirect', [__CLASS__, 'handle_preview']);
    }

    public static function handle_preview() {
        if (empty(get_query_var('osdp'))) return;

        $token = sanitize_text_field(get_query_var('osdp'));
        $link = OSDP_Link::find_by_token($token);

        if (!$link || $link->status !== 'active') {
            wp_die(esc_html__('This preview link is no longer active.', 'okto-shareable-draft-previews'), '', ['response' => 404]);
        }

        // === Expiry ===
        if ($link->expires_at && strtotime($link->expires_at) < time()) {
            $link->update(['status' => 'expired']);
            wp_die(esc_html__('This preview link has expired.', 'okto-shareable-draft-previews'), '', ['response' => 410]);
        }

        // === Max Views ===
        if ($link->max_views && $link->view_count >= $link->max_views) {
            $link->update(['status' => 'expired']);
            wp_die(esc_html__('View limit reached.', 'okto-shareable-draft-previews'), '', ['response' => 403]);
        }

        // === Update View Count ===
        $last = $link->last_view_at ? strtotime($link->last_view_at) : 0;
        if (time() - $last > 60) {
            $link->update([
                'view_count' => $link->view_count + 1,
                'last_view_at' => current_time('mysql')
            ]);
        }

        // === GET DRAFT POST ===
        $post = get_post($link->post_id);
        if (!$post) {
            wp_die(esc_html__('Unable to load preview.', 'okto-shareable-draft-previews'), '', ['response' => 404]);
        }

        if (!in_array($post->post_status, ['draft', 'pending', 'future'], true)) {
            wp_safe_redirect(get_permalink($post->ID));
            exit;
        }

        $preview_query = new WP_Query([
            'p' => $post->ID,
            'post_type' => $post->post_type,
            'post_status' => ['draft', 'pending', 'future', 'publish'],
            'posts_per_page' => 1,
            'preview' => true,
            'no_found_rows' => true,
        ]);

        if (!$preview_query->have_posts()) {
            wp_die(esc_html__('Unable to load preview.', 'okto-shareable-draft-previews'), '', ['response' => 404]);
        }

        global $wp_query;
        $wp_query = $preview_query;
        $wp_query->is_preview = true;
        $wp_query->is_singular = true;
        $wp_query->is_single = ('post' === $post->post_type);
        $wp_query->is_page = ('page' === $post->post_type);
        $wp_query->is_home = false;
        $wp_query->is_front_page = false;
        $wp_query->is_archive = false;
        $wp_query->is_date = false;
        $wp_query->is_404 = false;

        status_header(200);

        if (!empty($wp_query->posts)) {
            $post = $wp_query->posts[0];
            $GLOBALS['post'] = $post;
            setup_postdata($post);
        }

        // === SEO Headers ===
        OSDP_Utils::add_preview_headers();

        // === Canonical ===
        add_action('wp_head', function() use ($post) {
            echo '<link rel="canonical" href="' . esc_url(get_permalink($post->ID)) . '" />';
        }, 1);

        // === Elementor Fix (Critical!) ===
        if (class_exists('\Elementor\Plugin') && \Elementor\Plugin::$instance) {
            add_action('wp_enqueue_scripts', function() use ($post) {
                $config = wp_json_encode([
                    'settings' => ['post' => ['id' => $post->ID]],
                    'isEditMode' => false,
                    'isPreviewMode' => true,
                ]);
                wp_add_inline_script('elementor-frontend', 'window.elementorFrontendConfig = ' . $config . ';', 'before');
            }, 0);
        }

        // === DO NOT CALL template-loader.php ===
        // WordPress will now load the theme template normally
        // single.php, page.php, etc. will run
        // Title, content, image, Elementor — EVERYTHING WORKS
        return; // Let WordPress continue
    }
}
