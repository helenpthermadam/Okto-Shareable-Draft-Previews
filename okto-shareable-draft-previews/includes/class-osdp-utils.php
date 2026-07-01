<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class OSDP_Utils {
    public static function generate_token() {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode(random_bytes(32)));
    }

    public static function get_expiry_options() {
        return [
            '24h' => __('24 hours', 'okto-shareable-draft-previews'),
            '48h' => __('48 hours', 'okto-shareable-draft-previews'),
            '7d' => __('7 days', 'okto-shareable-draft-previews'),
            '30d' => __('30 days', 'okto-shareable-draft-previews'),
            'custom' => __('Custom datetime', 'okto-shareable-draft-previews'),
            'none' => __('No expiry', 'okto-shareable-draft-previews'),
        ];
    }

    public static function format_expiry($expires_at) {
        if (!$expires_at) return __('No expiry', 'okto-shareable-draft-previews');
        $diff = strtotime($expires_at) - time();
        if ($diff <= 0) return __('Expired', 'okto-shareable-draft-previews');
        return human_time_diff(time(), strtotime($expires_at)) . ' ' . __('remaining', 'okto-shareable-draft-previews');
    }

    public static function add_preview_headers() {
        header('X-Robots-Tag: noindex, noarchive, noimageindex');
        header('Cache-Control: private, no-store');
        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- DONOTCACHEPAGE is a WordPress standard constant used by caching plugins
            define('DONOTCACHEPAGE', true);
        }
        add_action('wp_head', function() {
            echo '<meta name="robots" content="noindex, noarchive, noimageindex">';
        }, 1);
    }
    
    public static function get_default_expiry() {
        return get_option('osdp_default_expiry', '48h');
    }

    /**
     * Calculate expiry datetime based on setting and optional custom datetime
     * 
     * @param string $expiry_setting One of: '24h', '48h', '7d', '30d', 'custom', 'none'
     * @param string|null $custom_datetime Custom datetime in format YYYY-MM-DDTHH:mm or YYYY-MM-DD HH:mm:ss
     * @return string|null MySQL datetime format (UTC) or null for no expiry
     */
    public static function calculate_expiry($expiry_setting, $custom_datetime = null) {
        if ($expiry_setting === 'none' || empty($expiry_setting)) {
            return null;
        }
    
        if ($expiry_setting === 'custom') {
            if (empty($custom_datetime)) {
                return null;
            }
            
            // Handle datetime-local format (YYYY-MM-DDTHH:mm)
            if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $custom_datetime)) {
                // Browser sends local time, convert to UTC for database
                $local_datetime = str_replace('T', ' ', $custom_datetime) . ':00';
                return get_gmt_from_date($local_datetime);
            }
            
            // If already in another format
            $timestamp = strtotime($custom_datetime);
            return $timestamp ? gmdate('Y-m-d H:i:s', $timestamp) : null;
        }
    
        // For preset times: get current local time, add duration, convert to UTC
        $current_local = current_time('mysql'); // Gets current time in WP timezone as MySQL format
        $expiry_timestamp = strtotime($current_local);
    
        switch ($expiry_setting) {
            case '24h':
                $expiry_timestamp += (24 * HOUR_IN_SECONDS);
                break;
            case '48h':
                $expiry_timestamp += (48 * HOUR_IN_SECONDS);
                break;
            case '7d':
                $expiry_timestamp += (7 * DAY_IN_SECONDS);
                break;
            case '30d':
                $expiry_timestamp += (30 * DAY_IN_SECONDS);
                break;
            default:
                return null;
        }
    
        // Convert the local expiry timestamp to MySQL datetime format, then to UTC
        // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Intentional use of date() to format local timestamp before GMT conversion
        $local_expiry = date('Y-m-d H:i:s', $expiry_timestamp);
        return get_gmt_from_date($local_expiry);
    }
}