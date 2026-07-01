<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

if (defined('WP_CLI') && WP_CLI) {
    class OSDP_CLI {
        public function create($args, $assoc) {
            $post_id = $args[0];
            $link = OSDP_Link::create($post_id, $assoc['label'] ?? '', $assoc['expires'] ?? null);
            WP_CLI::success("Link: " . home_url('/?osdp=' . $link->token));
        }
    }
    WP_CLI::add_command('osdp', 'OSDP_CLI');
}