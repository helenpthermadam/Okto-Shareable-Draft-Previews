<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class OSDP_Settings {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
    }

    public static function menu() {
        add_options_page(
            'Okto Shareable Draft Previews',
            'OSDP Settings',
            'manage_options',
            'osdp-settings',
            [__CLASS__, 'page']
        );
    }

    public static function register_settings() {
        register_setting('osdp_settings', 'osdp_default_expiry', [
            'sanitize_callback' => 'sanitize_text_field'
        ]);
        register_setting('osdp_settings', 'osdp_allowed_types', [
            'sanitize_callback' => 'sanitize_text_field'
        ]);
    }

    public static function page() {
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Okto Shareable Draft Previews Settings', 'okto-shareable-draft-previews'); ?></h1>
            <form method="post" action="options.php">
                <?php settings_fields('osdp_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e('Default Expiry', 'okto-shareable-draft-previews'); ?></th>
                        <td>
                            <select name="osdp_default_expiry">
                                <?php foreach (OSDP_Utils::get_expiry_options() as $k => $v): ?>
                                    <option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($v); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}