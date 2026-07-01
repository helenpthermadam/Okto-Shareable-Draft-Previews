<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Admin page for managing global expiry settings and viewing/modifying individual link expiries
 */
class OSDP_Expiry_Admin {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_scripts']);
        add_action('wp_ajax_osdp_update_link_expiry', [__CLASS__, 'ajax_update_link_expiry']);
        add_action('wp_ajax_osdp_quick_edit_save', [__CLASS__, 'ajax_quick_edit_save']);
    }

    public static function add_menu() {
        add_menu_page(
            esc_html__('Preview Link Expiry', 'okto-shareable-draft-previews'),
            esc_html__('OSDP', 'okto-shareable-draft-previews'),
            'manage_options',
            'osdp-expiry',
            [__CLASS__, 'render_page'],
            'dashicons-clock',
            30
        );
    }

    public static function register_settings() {
        register_setting('osdp_expiry_settings', 'osdp_default_expiry', [
            'sanitize_callback' => 'sanitize_text_field',
            'default' => '48h'
        ]);
        register_setting('osdp_expiry_settings', 'osdp_default_expiry_custom', [
            'sanitize_callback' => [__CLASS__, 'sanitize_custom_datetime'],
            'default' => ''
        ]);
    }

    public static function sanitize_custom_datetime($value) {
        if (empty($value)) {
            return '';
        }
 
        // Normalise the 'T' separator produced by datetime-local inputs
        $normalised = str_replace('T', ' ', trim($value));
 
        // Append seconds if input is 'YYYY-MM-DD HH:MM' (no seconds)
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalised)) {
            $normalised .= ':00';
        }
 
        // Strict parse — only accept exact 'YYYY-MM-DD HH:MM:SS' format
        $dt = DateTime::createFromFormat('Y-m-d H:i:s', $normalised);
        if (!$dt) {
            return '';
        }
 
        // Cross-check calendar validity (e.g. rejects Feb 30)
        [$y, $m, $d] = explode('-', $dt->format('Y-m-d'));
        if (!wp_checkdate((int) $m, (int) $d, (int) $y, $normalised)) {
            return '';
        }
 
        return $dt->format('Y-m-d H:i:s');
    }

    public static function enqueue_scripts($hook) {
        if ($hook !== 'toplevel_page_osdp-expiry') {
            return;
        }
        wp_enqueue_script('jquery');
        wp_enqueue_script('osdp-expiry-admin', OSDP_PLUGIN_URL . 'assets/js/osdp-expiry-admin.js', ['jquery'], OSDP_VERSION, true);
        wp_localize_script('osdp-expiry-admin', 'osdp_expiry_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('osdp_expiry_ajax')
        ]);
        wp_register_style('osdp-expiry-admin', false, [], OSDP_VERSION);
        wp_enqueue_style('osdp-expiry-admin');
        wp_add_inline_style('osdp-expiry-admin', '
            .status-active  { color: #00a32a; font-weight: 600; }
            .status-revoked { color: #d63638; font-weight: 600; }
            .status-expired { color: #d63638; font-weight: 600; }
            .osdp-expiry-admin-container { max-width: 1400px; }
            @media (max-width: 1200px) {
                .osdp-expiry-admin-container { grid-template-columns: 1fr !important; }
            }
            .pagination-links a,
            .pagination-links span.current {
                padding: 5px 10px;
                margin: 0 2px;
                border: 1px solid #ddd;
                text-decoration: none;
                display: inline-block;
                border-radius: 3px;
            }
            .pagination-links a:hover { background: #f0f0f0; }
            .pagination-links span.current {
                background: #2271b1;
                color: white;
                border-color: #2271b1;
                font-weight: bold;
            }
        ');
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'okto-shareable-draft-previews'));
        }

        $current_expiry = get_option('osdp_default_expiry', '48h');
        $current_custom = get_option('osdp_default_expiry_custom', '');
        
        // Convert MySQL datetime to datetime-local format for input
        $custom_datetime_local = '';
        if (!empty($current_custom)) {
            if (preg_match('/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2}):\d{2}$/', $current_custom, $matches)) {
                $custom_datetime_local = $matches[1] . 'T' . $matches[2];
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/', $current_custom)) {
                $custom_datetime_local = substr($current_custom, 0, 16);
            } else {
                $timestamp = strtotime($current_custom);
                if ($timestamp) {
                    $custom_datetime_local = gmdate('Y-m-d\TH:i', $timestamp);
                }
            }
        }

        // Get all links for management (NO LIMIT - fetch everything for search)
        global $wpdb;
        $table = OSDP_Database::get_table();
        
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $all_links = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT l.*, p.post_title, p.post_type 
                 FROM %i l 
                 LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID 
                 ORDER BY l.created_at DESC",
                $table
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Preview Link Expiry Management', 'okto-shareable-draft-previews'); ?></h1>
            
            <div class="osdp-expiry-admin-container" style="display: grid; grid-template-columns: 1fr 2fr; gap: 20px; margin-top: 20px;">
                
                <!-- Global Settings Panel -->
                <div class="osdp-global-settings" style="background: #fff; padding: 20px; border: 1px solid #c3c4c7; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2><?php esc_html_e('Global Default Expiry', 'okto-shareable-draft-previews'); ?></h2>
                    <p class="description">
                        <?php esc_html_e('Set the default expiry time for all new preview links. This can be overridden for individual links.', 'okto-shareable-draft-previews'); ?>
                    </p>
                    
                    <form method="post" action="options.php" style="margin-top: 20px;">
                        <?php settings_fields('osdp_expiry_settings'); ?>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="osdp_default_expiry"><?php esc_html_e('Default Expiry', 'okto-shareable-draft-previews'); ?></label>
                                </th>
                                <td>
                                    <select name="osdp_default_expiry" id="osdp_default_expiry" style="width: 100%;">
                                        <?php foreach (OSDP_Utils::get_expiry_options() as $k => $v): ?>
                                            <option value="<?php echo esc_attr($k); ?>" <?php selected($current_expiry, $k); ?>>
                                                <?php echo esc_html($v); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr id="osdp-custom-expiry-row" style="<?php echo $current_expiry !== 'custom' ? 'display:none;' : ''; ?>">
                                <th scope="row">
                                    <label for="osdp_default_expiry_custom"><?php esc_html_e('Custom Date & Time', 'okto-shareable-draft-previews'); ?></label>
                                </th>
                                <td>
                                    <input 
                                        type="datetime-local" 
                                        name="osdp_default_expiry_custom" 
                                        id="osdp_default_expiry_custom" 
                                        value="<?php echo esc_attr($custom_datetime_local); ?>"
                                        style="width: 100%;"
                                    />
                                </td>
                            </tr>
                            
                        </table>
                        <?php submit_button(esc_html__('Save Global Settings', 'okto-shareable-draft-previews')); ?>
                    </form>
                </div>

                <!-- Individual Links Panel -->
                <div class="osdp-links-management" style="background: #fff; padding: 20px; border: 1px solid #c3c4c7; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2><?php esc_html_e('Individual Link Expiry', 'okto-shareable-draft-previews'); ?></h2>
                    
                    <!-- Description and Search Box on Same Line -->
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 20px; margin-bottom: 20px;">
                        <p class="description" style="margin: 0;">
                            <?php esc_html_e('View and modify expiry settings for individual preview links.', 'okto-shareable-draft-previews'); ?>
                        </p>
                        
                        <div style="flex-shrink: 0; min-width: 300px;">
                            <input 
                                type="text" 
                                id="osdp-links-search" 
                                placeholder="<?php esc_attr_e('Search by title or label...', 'okto-shareable-draft-previews'); ?>" 
                                style="
                                    width: 100%;
                                    padding: 8px 12px;
                                    font-size: 13px;
                                    border: 1px solid #ddd;
                                    border-radius: 4px;
                                    box-shadow: inset 0 1px 2px rgba(0,0,0,0.07);
                                "
                            />
                        </div>
                    </div>

                    <?php if (empty($all_links)): ?>
                        <p><?php esc_html_e('No preview links found.', 'okto-shareable-draft-previews'); ?></p>
                    <?php else: ?>

                        <div class="osdp-links-table">
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Title', 'okto-shareable-draft-previews'); ?></th>
                                        <th><?php esc_html_e('Preview Link', 'okto-shareable-draft-previews'); ?></th>
                                        <th><?php esc_html_e('Current Expiry', 'okto-shareable-draft-previews'); ?></th>
                                        <th><?php esc_html_e('Actions', 'okto-shareable-draft-previews'); ?></th>
                                    </tr>
                                </thead>
                                <tbody id="osdp-links-tbody">
                                    <?php foreach ($all_links as $link): ?>
                                        <tr 
                                            class="osdp-link-row"
                                            data-link-id="<?php echo esc_attr($link->id); ?>"
                                            data-search="<?php echo esc_attr( strtolower( ($link->post_title ?: '') . ' ' . ($link->label ?: '') ) ); ?>">
                                            <td class="osdp-title-cell" data-link-id="<?php echo esc_attr($link->id); ?>">
                                                <!-- Normal Display Mode -->
                                                <div class="osdp-title-display">
                                                    <strong class="osdp-post-title">
                                                        <?php echo esc_html($link->post_title ?: esc_html__('(No title)', 'okto-shareable-draft-previews')); ?>
                                                    </strong>
                                                    <?php if (!empty($link->label)): ?>
                                                        <br>
                                                        <small class="osdp-link-label" style="color:#646970;">
                                                            <?php echo esc_html($link->label); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                    <div style="margin-top:8px;">
                                                        <a href="#" class="osdp-quick-edit-trigger" 
                                                        style="color:#2271b1; font-size:12px; text-decoration:underline;">
                                                            <?php esc_html_e('Quick Edit', 'okto-shareable-draft-previews'); ?>
                                                        </a>
                                                    </div>
                                                </div>

                                                <!-- Inline Edit Mode (hidden by default) -->
                                                <div class="osdp-inline-edit" style="display:none; margin-top:12px; padding:12px; background:#fcfcfc; border:1px solid #ddd; border-radius:4px;">
                                                    <div style="margin-bottom:10px;">
                                                        <label style="display:block; font-weight:600; margin-bottom:4px; color:#1d2327;">
                                                            <?php esc_html_e('Post Title:', 'okto-shareable-draft-previews'); ?>
                                                        </label>
                                                        <input type="text" 
                                                            class="osdp-edit-title widefat" 
                                                            value="<?php echo esc_attr($link->post_title ?: ''); ?>" 
                                                            style="width:100%;">
                                                    </div>

                                                    <div style="margin-bottom:12px;">
                                                        <label style="display:block; font-weight:600; margin-bottom:4px; color:#1d2327;">
                                                            <?php esc_html_e('Link Label:', 'okto-shareable-draft-previews'); ?>
                                                        </label>
                                                        <input type="text" 
                                                            class="osdp-edit-label widefat" 
                                                            value="<?php echo esc_attr($link->label ?: ''); ?>" 
                                                            placeholder="<?php esc_attr_e('Optional – e.g. Client Review', 'okto-shareable-draft-previews'); ?>"
                                                            style="width:100%;">
                                                    </div>

                                                    <div>
                                                        <button type="button" class="button button-primary button-small osdp-save-inline">
                                                            <?php esc_html_e('Save', 'okto-shareable-draft-previews'); ?>
                                                        </button>
                                                        <button type="button" class="button button-small osdp-cancel-inline">
                                                            <?php esc_html_e('Cancel', 'okto-shareable-draft-previews'); ?>
                                                        </button>
                                                        <span class="osdp-inline-status" style="margin-left:10px; color:green; font-weight:bold;"></span>
                                                    </div>
                                                </div>
                                            </td>

                                        <!-- Preview link -->
                                        <td class="osdp-token-cell" style="position:relative;">
                                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:nowrap;">
                                                <!-- Shortened URL display with tooltip -->
                                                <code 
                                                    style="font-size:11px; background:#f6f7f7; padding:3px 6px; border-radius:3px; cursor:help;"
                                                    title="<?php echo esc_attr( home_url('/?osdp=' . $link->token) ); ?>">
                                                    <?php 
                                                    $full_url = home_url('/?osdp=' . $link->token);
                                                    echo esc_html( substr($full_url, 0, 18) . '…' );
                                                    ?>
                                                </code>

                                                <!-- Copy Button -->
                                                <button 
                                                    type="button" 
                                                    class="osdp-copy-btn button button-small" 
                                                    style="margin:0; font-size:10px; padding:2px 7px; height:auto;"
                                                    data-full-url="<?php echo esc_attr( home_url('/?osdp=' . $link->token) ); ?>"
                                                    title="<?php esc_attr_e('Copy full preview link', 'okto-shareable-draft-previews'); ?>">
                                                    <span class="text-copy"><?php esc_html_e('Copy', 'okto-shareable-draft-previews'); ?></span>
                                                    <span class="text-copied" style="display:none; color:white;"><?php esc_html_e('Copied!', 'okto-shareable-draft-previews'); ?></span>
                                                </button>
                                            </div>
                                        </td>
                                        
                                        <!-- Expiry column -->
                                        <td class="osdp-expiry-cell">
                                                <div class="osdp-expiry-display">
                                                    <strong><?php echo esc_html(OSDP_Utils::format_expiry($link->expires_at)); ?></strong>
                                                    <?php if ($link->expires_at): ?>
                                                        <br><small style="color: #646970;">
                                                            <?php echo esc_html(get_date_from_gmt($link->expires_at, get_option('date_format') . ' ' . get_option('time_format'))); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="osdp-expiry-edit-form" style="display:none;">
                                                    <select class="osdp-edit-expiry-select" style="width: 100%; margin-bottom: 5px;">
                                                        <?php 
                                                        $current_setting = 'none';
                                                        if ($link->expires_at) {
                                                            $expiry_ts = strtotime($link->expires_at);
                                                            $now = time();
                                                            $diff = $expiry_ts - $now;
                                                            if ($diff > 0) {
                                                                $hours = round($diff / 3600);
                                                                $days = round($diff / 86400);
                                                                if ($hours <= 25) $current_setting = '24h';
                                                                elseif ($hours <= 49) $current_setting = '48h';
                                                                elseif ($days <= 8) $current_setting = '7d';
                                                                elseif ($days <= 31) $current_setting = '30d';
                                                                else $current_setting = 'custom';
                                                            }
                                                        }
                                                        foreach (OSDP_Utils::get_expiry_options() as $k => $v): 
                                                        ?>
                                                            <option value="<?php echo esc_attr($k); ?>" <?php selected($current_setting, $k); ?>>
                                                                <?php echo esc_html($v); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <input type="datetime-local" 
                                                        class="osdp-edit-custom-datetime" 
                                                        value="<?php echo $link->expires_at ? esc_attr(get_date_from_gmt($link->expires_at, 'Y-m-d\TH:i')) : ''; ?>"
                                                        style="width: 100%; margin-bottom: 5px; display:none;" />
                                                    <div>
                                                        <button type="button" class="button button-small osdp-save-expiry-btn" data-link-id="<?php echo esc_attr($link->id); ?>">
                                                            <?php esc_html_e('Save', 'okto-shareable-draft-previews'); ?>
                                                        </button>
                                                        <button type="button" class="button button-small osdp-cancel-expiry-btn">
                                                            <?php esc_html_e('Cancel', 'okto-shareable-draft-previews'); ?>
                                                        </button>
                                                    </div>
                                                </div>
                                        </td>
                                        <td>
                                            <button type="button" class="button button-small osdp-edit-expiry-btn" data-link-id="<?php echo esc_attr($link->id); ?>">
                                                <?php esc_html_e('Edit Expiry', 'okto-shareable-draft-previews'); ?>
                                            </button>
                                        </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            <!-- No results message -->
                            <p id="osdp-no-results" style="display: none; margin-top: 16px; color: #666; font-style: italic; text-align: center;">
                                <?php esc_html_e('No links found matching your search.', 'okto-shareable-draft-previews'); ?>
                            </p>

                            <!-- Pagination Controls (Hidden during search) -->
                            <div id="osdp-pagination-controls" class="tablenav bottom">
                                <div class="tablenav-pages" style="float:none; text-align:center; margin:20px 0;">
                                    <span class="displaying-num" id="osdp-result-count"></span>
                                    <span class="pagination-links" id="osdp-pagination-links"></span>
                                </div>
                                <div class="clear"></div>
                            </div>

                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- <style>
            .status-active { color: #00a32a; font-weight: 600; }
            .status-revoked { color: #d63638; font-weight: 600; }
            .status-expired { color: #d63638; font-weight: 600; }
            .osdp-expiry-admin-container { max-width: 1400px; }
            @media (max-width: 1200px) {
                .osdp-expiry-admin-container { grid-template-columns: 1fr !important; }
            }
            
            /* Pagination link styles */
            .pagination-links a,
            .pagination-links span.current {
                padding: 5px 10px;
                margin: 0 2px;
                border: 1px solid #ddd;
                text-decoration: none;
                display: inline-block;
                border-radius: 3px;
            }
            .pagination-links a:hover {
                background: #f0f0f0;
            }
            .pagination-links span.current {
                background: #2271b1;
                color: white;
                border-color: #2271b1;
                font-weight: bold;
            }
        </style> -->
        <?php
    }

    public static function ajax_update_link_expiry() {
        check_ajax_referer('osdp_expiry_ajax', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied', 'okto-shareable-draft-previews')]);
        }

        $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
        $expiry_setting = isset($_POST['expiry_setting']) ? sanitize_text_field(wp_unslash($_POST['expiry_setting'])) : 'none';
        $custom_datetime = isset($_POST['custom_datetime']) ? sanitize_text_field(wp_unslash($_POST['custom_datetime'])) : null;

        global $wpdb;
        $table = OSDP_Database::get_table();
        
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $link = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $link_id));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if (!$link) {
            wp_send_json_error(['message' => esc_html__('Link not found', 'okto-shareable-draft-previews')]);
        }

        $expires_at = OSDP_Utils::calculate_expiry($expiry_setting, $custom_datetime);
        
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table,
            ['expires_at' => $expires_at],
            ['id' => $link_id],
            ['%s'],
            ['%d']
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $formatted_expiry = OSDP_Utils::format_expiry($expires_at);
        $expiry_date = $expires_at ? get_date_from_gmt($expires_at, get_option('date_format') . ' ' . get_option('time_format')) : '';

        wp_send_json_success([
            'expiry_display' => $formatted_expiry,
            'expiry_date' => $expiry_date,
            'expires_at' => $expires_at
        ]);
    }
    
    public static function ajax_quick_edit_save() {
        check_ajax_referer('osdp_expiry_ajax', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => esc_html__('Permission denied', 'okto-shareable-draft-previews')]);
        }
    
        $link_id     = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
        $post_title  = isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '';
        $link_label  = isset($_POST['link_label']) ? sanitize_text_field(wp_unslash($_POST['link_label'])) : '';
    
        global $wpdb;
        $table = OSDP_Database::get_table();
    
        // Update link label
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update($table, ['label' => $link_label], ['id' => $link_id]);
    
        // Update actual post title if post exists
        $link = $wpdb->get_row($wpdb->prepare("SELECT post_id FROM %i WHERE id = %d", $table, $link_id));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        
        if ($link && $link->post_id) {
            wp_update_post([
                'ID'         => $link->post_id,
                'post_title' => $post_title
            ]);
        }
    
        wp_send_json_success([
            'post_title' => $post_title ?: esc_html__('(No title)', 'okto-shareable-draft-previews'),
            'link_label' => $link_label
        ]);
    }
}