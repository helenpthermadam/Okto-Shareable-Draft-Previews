<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class OSDP_REST_API {
    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        register_rest_route('osdp/v1', '/links', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'create_link'],
            'permission_callback' => function( WP_REST_Request $request ) {
                if ( ! current_user_can( 'edit_posts' ) ) {
                    return false;
                }
                $post_id = (int) $request->get_param( 'post_id' );
                if ( $post_id <= 0 ) {
                    return false;
                }
                return current_user_can( 'edit_post', $post_id );
            }
        ]);
    }

    public static function create_link($request) {
        $post_id = $request->get_param('post_id');
        $link = OSDP_Link::create($post_id);
        return rest_ensure_response(['success' => !!$link, 'link' => $link]);
    }
}