<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OSDP_Database {
    const DB_VERSION = '1.1';
    const DB_VERSION_OPTION = 'osdp_preview_links_db_version';

    public static function activate() {
        self::create_or_upgrade_table();
        update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
    }

    public static function maybe_upgrade_database() {
        if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
            self::create_or_upgrade_table();
            update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
        }
    }

    private static function create_or_upgrade_table() {
        global $wpdb;
        $table_name      = self::get_table();
        $charset_collate = $wpdb->get_charset_collate();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema change is required during plugin activation/upgrade
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            token VARCHAR(64) NOT NULL,
            preview_url LONGTEXT NULL,
            label VARCHAR(255) NULL,
            status ENUM('active','revoked','expired') NOT NULL DEFAULT 'active',
            created_by BIGINT(20) UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME NULL,
            max_views BIGINT(20) UNSIGNED NULL,
            view_count BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            last_view_at DATETIME NULL,
            lang VARCHAR(10) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_token (token),
            KEY idx_post_id (post_id),
            KEY idx_expires_at (expires_at),
            KEY idx_status (status),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        // Ensure preview_url column exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query required to check column existence during activation/upgrade
        $column = $wpdb->get_var(
            $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table_name, 'preview_url' )
        );
        
        if ( ! $column ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema change required to add missing column during upgrade, caching not applicable for DDL operations
            $wpdb->query(
                $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN preview_url LONGTEXT NULL AFTER token', $table_name )
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange
    }

    public static function get_table() {
        global $wpdb;
        return $wpdb->prefix . 'preview_links';
    }
}