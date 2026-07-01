<?php
/**
 * Plugin Name: Okto Shareable Draft Previews
 * Plugin URI:  https://oktohut.com/plugins/okto-shareable-draft-previews/
 * Description: Let clients and team members preview draft posts privately with secure, time-limited links — no login required.
 * Version:     1.0.0
 * Author:      Oktohut
 * Author URI:  https://oktohut.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: okto-shareable-draft-previews
 * Domain Path: /languages
 * Requires at least: 6.2
 * Tested up to: 6.9
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'OSDP_VERSION', '1.0.0' );
define( 'OSDP_PLUGIN_FILE', __FILE__ );
define( 'OSDP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OSDP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/* --------------------------------------------------------------
   1. LOAD THE DATABASE CLASS FIRST – THIS IS CRITICAL!
   -------------------------------------------------------------- */
require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-database.php';

/* --------------------------------------------------------------
   2. NOW IT'S SAFE TO REGISTER ACTIVATION & UPGRADE HOOKS
   -------------------------------------------------------------- */
register_activation_hook( __FILE__, [ 'OSDP_Database', 'activate' ] );
add_action( 'admin_init', [ 'OSDP_Database', 'maybe_upgrade_database' ] );

/* --------------------------------------------------------------
   3. Main plugin class – loads everything else on init
   -------------------------------------------------------------- */
class OSDP_Plugin {
    public function __construct() {
        add_action( 'init', [ $this, 'init' ] );
    }

    public function init() {
        // Note: load_plugin_textdomain() is not needed since WordPress 4.6
        // WordPress automatically loads translations for plugins with 'Text Domain' header
        // when hosted on WordPress.org or using proper translation files in /languages/

        // Load remaining classes
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-link.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-utils.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-preview-handler.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-metabox.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-settings.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-expiry-admin.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-rest-api.php';
        require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-compatibility.php';

        // Initialize components
        OSDP_Preview_Handler::init();
        OSDP_Metabox::init();
        OSDP_Settings::init();
        OSDP_Expiry_Admin::init();
        OSDP_REST_API::init();
        OSDP_Compatibility::init();

        // Optional WP-CLI command
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            require_once OSDP_PLUGIN_DIR . 'includes/class-osdp-cli.php';
            WP_CLI::add_command( 'osdp', 'OSDP_CLI' );
        }
    }
}

// Start the plugin
new OSDP_Plugin();