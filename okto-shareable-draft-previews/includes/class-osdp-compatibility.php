<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class OSDP_Compatibility {
    public static function init() {
        add_action('admin_notices', [__CLASS__, 'yoast_notice']);
    }

    public static function yoast_notice() {
        if (get_option('yoast_remove_unregistered_url_params') && !in_array('osdp', get_option('wpseo_permalinks', []))) {
            echo '<div class="notice notice-warning"><p>';
            printf(
                /* translators: %1$s: opening code tag, %2$s: closing code tag, %3$s: opening link tag, %4$s: closing link tag */
                esc_html__('Yoast is stripping %1$ssdp%2$s param. %3$sFix now%4$s', 'okto-shareable-draft-previews'),
                '<code>',
                '</code>',
                '<a href="#">',
                '</a>'
            );
            echo '</p></div>';
        }
    }
}