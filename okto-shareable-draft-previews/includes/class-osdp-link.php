<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class SDP_Link
 * Represents a single shareable preview link.
 */
class OSDP_Link {

    // All properties explicitly declared — REQUIRED in PHP 8.2+
    public int     $id           = 0;
    public int     $post_id      = 0;
    public string  $token        = '';
    public ?string $label        = null;
    public string  $status       = 'active';
    public int     $created_by   = 0;
    public string  $created_at   = '';
    public ?string $expires_at   = null;
    public ?int    $max_views    = null;
    public int     $view_count   = 0;
    public ?string $last_view_at = null;
    public ?string $lang         = null;

    // Fixed: Allow null temporarily during construction, but always end up with a string
    public string  $preview_url  = '';

    /**
     * Cache group for WordPress object cache
     */
    private const CACHE_GROUP = 'osdp_links';

    /**
     * Constructor – safely hydrate from DB row or array
     */
    public function __construct( array $data = [] ) {
        // Safely assign known properties
        foreach ( $data as $key => $value ) {
            if ( property_exists( $this, $key ) ) {
                // Special handling: never assign null to string-typed properties
                if ( $key === 'preview_url' && $value === null ) {
                    continue; // Skip — we'll generate it below
                }
                if ( $key === 'token' || $key === 'created_at' ) {
                    $this->{$key} = (string) $value;
                } else {
                    $this->{$key} = $value;
                }
            }
        }

        // Always ensure preview_url is a valid string
        if ( empty( $this->preview_url ) && $this->post_id && $this->token ) {
            $this->preview_url = $this->generate_preview_url();
        }

        // Final fallback — should never be empty in practice
        if ( empty( $this->preview_url ) ) {
            $this->preview_url = '';
        }
    }

    /**
     * Generate the full preview URL
     */
    private function generate_preview_url(): string {
        if ( ! $this->post_id || ! $this->token ) {
            return '';
        }

        $base = get_preview_post_link( $this->post_id );
        if ( ! $base ) {
            $base = get_permalink( $this->post_id );
        }

        return add_query_arg( 'osdp_preview', $this->token, $base );
    }

    /**
     * Public accessor — always returns a valid URL string
     */
    public function get_preview_url(): string {
        if ( ! empty( $this->preview_url ) ) {
            return $this->preview_url;
        }

        $this->preview_url = $this->generate_preview_url();
        return $this->preview_url;
    }

    // ===================================================================
    // Static Methods
    // ===================================================================

    public static function create( int $post_id, string $label = '', ?string $expires_at = null, ?int $max_views = null ): self|false {
        global $wpdb;
        $table = OSDP_Database::get_table();
        $token = OSDP_Utils::generate_token();

        $data = [
            'post_id'     => $post_id,
            'token'       => $token,
            'label'       => sanitize_text_field( $label ),
            'created_by'  => get_current_user_id(),
            'created_at'  => current_time( 'mysql' ),
            'expires_at'  => $expires_at ? gmdate( 'Y-m-d H:i:s', strtotime( $expires_at ) ) : null,
            'max_views'   => $max_views,
            'lang'        => function_exists( 'pll_current_language' ) ? pll_current_language() : null,
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        if ( false === $wpdb->insert( $table, $data ) ) {
            return false;
        }

        $data['id'] = $wpdb->insert_id;
        
        // Cache the newly created link
        wp_cache_set( 'token_' . $token, $data, self::CACHE_GROUP );
        wp_cache_delete( 'post_' . $post_id, self::CACHE_GROUP );
        
        return new self( $data );
    }

    public static function find_by_token( string $token ): ?self {
        global $wpdb;
        
        // Try cache first
        $cached = wp_cache_get( 'token_' . $token, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return new self( $cached );
        }

        $table = OSDP_Database::get_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM %i WHERE token = %s", $table, $token ),
            ARRAY_A
        );

        if ( ! $row ) {
            return null;
        }

        // Cache the result
        wp_cache_set( 'token_' . $token, $row, self::CACHE_GROUP );

        return new self( $row );
    }

    public static function find_by_post( int $post_id ): array {
        global $wpdb;
        
        // Try cache first
        $cached = wp_cache_get( 'post_' . $post_id, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return array_map( fn( $row ) => new self( $row ), $cached );
        }

        $table = OSDP_Database::get_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM %i WHERE post_id = %d ORDER BY created_at DESC", $table, $post_id ),
            ARRAY_A
        );

        // Cache the results
        wp_cache_set( 'post_' . $post_id, $rows, self::CACHE_GROUP );

        return array_map( fn( $row ) => new self( $row ), $rows );
    }

    // ===================================================================
    // Instance Methods
    // ===================================================================

    public function update( array $data ): bool {
        global $wpdb;
        $table = OSDP_Database::get_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->update( $table, $data, [ 'id' => $this->id ] );

        if ( $updated !== false ) {
            foreach ( $data as $key => $value ) {
                if ( property_exists( $this, $key ) ) {
                    if ( $key === 'preview_url' && $value === null ) {
                        continue;
                    }
                    $this->{$key} = $value;
                }
            }

            // Regenerate preview URL if token or post_id changed
            if ( isset( $data['token'] ) || isset( $data['post_id'] ) ) {
                $this->preview_url = $this->generate_preview_url();
            }

            // Invalidate cache
            wp_cache_delete( 'token_' . $this->token, self::CACHE_GROUP );
            wp_cache_delete( 'post_' . $this->post_id, self::CACHE_GROUP );
        }

        return $updated !== false;
    }

    public function revoke(): void {
        $this->update( [ 'status' => 'revoked' ] );
    }

    public function delete(): bool {
        global $wpdb;
        $table = OSDP_Database::get_table();
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $deleted = (bool) $wpdb->delete( $table, [ 'id' => $this->id ] );
        
        if ( $deleted ) {
            // Invalidate cache
            wp_cache_delete( 'token_' . $this->token, self::CACHE_GROUP );
            wp_cache_delete( 'post_' . $this->post_id, self::CACHE_GROUP );
        }
        
        return $deleted;
    }

    public function rotate(): string {
        $new_token = OSDP_Utils::generate_token();
        $this->update( [ 'token' => $new_token ] );
        return $new_token;
    }
}