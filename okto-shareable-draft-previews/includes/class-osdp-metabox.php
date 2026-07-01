<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

class OSDP_Metabox {
    public static function init() {
        add_action('add_meta_boxes', [__CLASS__, 'register']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_action('wp_ajax_osdp_create_link', [__CLASS__, 'ajax_create_link']);
        add_action('wp_ajax_osdp_revoke_link', [__CLASS__, 'ajax_revoke_link']);
        add_action('wp_ajax_osdp_update_expiry', [__CLASS__, 'ajax_update_expiry']);
    }

    public static function register() {
        $screens = get_post_types(['public' => true]);
        foreach ($screens as $screen) {
            add_meta_box('osdp_links', __('Preview Links', 'okto-shareable-draft-previews'), [__CLASS__, 'render'], $screen, 'side', 'high');
        }
    }
    
    /**
     * Validate custom datetime is not in the past
     */
    private static function validate_custom_datetime($custom_datetime) {
        if (empty($custom_datetime)) {
            return false;
        }

        // Parse the datetime
        $selected_timestamp = strtotime($custom_datetime);
        if ($selected_timestamp === false) {
            return false;
        }

        // Minimum allowed time: current time
        $min_timestamp = current_time('timestamp');

        // Check if selected time is in the future
        if ($selected_timestamp < $min_timestamp) {
            return false;
        }

        return true;
    }
    
    public static function render($post) {
        $links = OSDP_Link::find_by_post($post->ID);

        // Nonce + post ID (required for AJAX)
        wp_nonce_field('osdp_ajax', 'osdp_nonce');
        
        // Get current datetime as minimum value for picker
        $current_datetime = current_time('Y-m-d\TH:i', false);
        // Get default datetime as today
        $default_datetime = current_time('Y-m-d\TH:i', false);
        ?>
        <input type="hidden" id="osdp-post-id" value="<?php echo esc_attr($post->ID); ?>">
        <input type="hidden" id="osdp-min-datetime" value="<?php echo esc_attr($current_datetime); ?>">
        <input type="hidden" id="osdp-default-datetime" value="<?php echo esc_attr($default_datetime); ?>">
        
        <!-- New Link Form -->
        <div id="osdp-new-link-form" style="display:none; margin-bottom: 15px; padding: 10px; background: #f6f7f7; border: 1px solid #c3c4c7; border-radius: 4px;">
            <p style="margin-bottom: 12px;">
                <label for="osdp-new-label"><strong><?php esc_html_e('Label (optional):', 'okto-shareable-draft-previews'); ?></strong></label><br>
                <input type="text" id="osdp-new-label" style="width: 100%; margin-top: 5px; box-sizing: border-box;" placeholder="<?php esc_attr_e('e.g. Client review link', 'okto-shareable-draft-previews'); ?>">
            </p>
            <p style="margin-bottom: 12px;">
                <label for="osdp-new-expiry"><strong><?php esc_html_e('Expiry:', 'okto-shareable-draft-previews'); ?></strong></label><br>
                <select id="osdp-new-expiry" style="width: 100%; margin-top: 5px; box-sizing: border-box;">
                    <?php foreach (OSDP_Utils::get_expiry_options() as $k => $v): ?>
                        <option value="<?php echo esc_attr($k); ?>" <?php selected(OSDP_Utils::get_default_expiry(), $k); ?>>
                            <?php echo esc_html($v); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p id="osdp-new-custom-datetime-row" style="display:none; margin-bottom: 12px;">
                <label for="osdp-new-custom-datetime"><?php esc_html_e('Custom Date & Time:', 'okto-shareable-draft-previews'); ?></label><br>
                <input type="datetime-local" 
                    id="osdp-new-custom-datetime" 
                    style="width: 100%; margin-top: 5px; box-sizing: border-box;" 
                    min="<?php echo esc_attr($current_datetime); ?>"
                    value="<?php echo esc_attr($default_datetime); ?>" />
                
            </p>
            <p style="margin-bottom: 0;">
                <button type="button" class="button button-primary" id="osdp-create-link-btn">
                    <?php esc_html_e('Create Link', 'okto-shareable-draft-previews'); ?>
                </button>
                <button type="button" class="button" id="osdp-cancel-link-btn">
                    <?php esc_html_e('Cancel', 'okto-shareable-draft-previews'); ?>
                </button>
            </p>
        </div>
        
        <p>
            <button type="button" class="button" id="osdp-new-link">
            <?php 
            // Count only non-expired links to match JavaScript logic
            $active_links_count = 0;
            foreach ($links as $link) {
                $is_link_expired = $link->expires_at && strtotime($link->expires_at) < time();
                if (!$is_link_expired) {
                    $active_links_count++;
                }
            }
            echo $active_links_count > 0
                ? esc_html__('New Link', 'okto-shareable-draft-previews') 
                : esc_html__('Generate Link', 'okto-shareable-draft-previews'); 
            ?>
            </button>
        </p>
        
        <div id="osdp-links-list">
            <?php foreach ($links as $link): 
                $is_expired = $link->expires_at && strtotime($link->expires_at) < time();
                // Convert GMT/UTC time to Unix timestamp for JavaScript comparison
                $expires_timestamp = null;
                if ($link->expires_at) {
                    $gmt_timestamp = strtotime($link->expires_at . ' UTC');
                    $expires_timestamp = $gmt_timestamp !== false ? $gmt_timestamp : null;
                }
            ?>
                <div class="osdp-link <?php echo $is_expired ? 'osdp-link-expired' : ''; ?>" 
                     data-link-id="<?php echo esc_attr($link->id); ?>"
                     <?php if ($expires_timestamp): ?>data-expires-at="<?php echo esc_attr($expires_timestamp); ?>"<?php endif; ?>>
                    <strong>
                        <?php 
                            $link_label = !empty($link->label) ? $link->label : __('Link', 'okto-shareable-draft-previews');
                            echo esc_html($link_label);
                        ?>
                    </strong>
                    <!-- <br> -->
                    
                    <?php if (!$is_expired): ?>
                    <div class="osdp-url-container">
                        <input type="text" value="<?php echo esc_url(home_url('/?osdp=' . $link->token)); ?>" readonly class="osdp-url-box">
                        <button class="osdp-copy button"><?php esc_html_e('Copy', 'okto-shareable-draft-previews'); ?></button>
                    </div>
                    
                    <!-- Status and Expiry on same line -->
                    <div class="osdp-status-expiry-row">
                        <?php
                        $effective_status = 'active';
                        $status_text = __('Active', 'okto-shareable-draft-previews');
                        ?>
                        <span class="status <?php echo esc_attr($effective_status); ?>">
                            <?php echo esc_html($status_text); ?>
                        </span>
                        
                        <span class="osdp-expiry-inline">
                            <strong><?php esc_html_e('Expires:', 'okto-shareable-draft-previews'); ?></strong> 
                            <span class="osdp-expiry-display"><?php echo esc_html(OSDP_Utils::format_expiry($link->expires_at)); ?></span>
                        </span>
                    </div>
                    
                    <!-- Date on next line -->
                    <?php if ($link->expires_at): ?>
                        <div class="osdp-expiry-date-row">
                            <small class="osdp-expiry-date">
                                <?php echo esc_html(get_date_from_gmt($link->expires_at, get_option('date_format') . ' ' . get_option('time_format'))); ?>
                            </small>
                        </div>
                    <?php endif; ?>
                    
                    <?php else: ?>
                    <!-- Expired link layout -->
                    <div class="osdp-status-expiry-row">
                        <?php
                        $effective_status = 'expired';
                        $status_text = __('Expired', 'okto-shareable-draft-previews');
                        ?>
                        <span class="status <?php echo esc_attr($effective_status); ?>">
                            <?php echo esc_html($status_text); ?>
                        </span>
                        
                        <span class="osdp-expiry-inline">
                            <small class="osdp-expired-text">
                                <?php esc_html_e('Expired on:', 'okto-shareable-draft-previews'); ?> 
                                <?php echo esc_html(get_date_from_gmt($link->expires_at, get_option('date_format') . ' ' . get_option('time_format'))); ?>
                            </small>
                        </span>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!$is_expired): ?>
                    <div class="osdp-expiry-edit" style="display:none; margin: 6px 0; padding: 8px; background: #fff; border: 1px solid #c3c4c7; border-radius: 3px;">
                        <label><strong><?php esc_html_e('Set Expiry:', 'okto-shareable-draft-previews'); ?></strong></label><br>
                        <select class="osdp-edit-expiry" style="width: 100%; margin-top: 5px;">
                            <?php 
                            $current_expiry_setting = 'none';
                            if ($link->expires_at) {
                                $expiry_ts = strtotime($link->expires_at);
                                $now = time();
                                $diff = $expiry_ts - $now;
                                if ($diff > 0) {
                                    $hours = round($diff / 3600);
                                    $days = round($diff / 86400);
                                    if ($hours <= 25) $current_expiry_setting = '24h';
                                    elseif ($hours <= 49) $current_expiry_setting = '48h';
                                    elseif ($days <= 8) $current_expiry_setting = '7d';
                                    elseif ($days <= 31) $current_expiry_setting = '30d';
                                    else $current_expiry_setting = 'custom';
                                }
                            }
                            foreach (OSDP_Utils::get_expiry_options() as $k => $v): 
                            ?>
                                <option value="<?php echo esc_attr($k); ?>" <?php selected($current_expiry_setting, $k); ?>>
                                    <?php echo esc_html($v); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="datetime-local" 
                            class="osdp-edit-custom-datetime" 
                            value="<?php echo $link->expires_at ? esc_attr(get_date_from_gmt($link->expires_at, 'Y-m-d\TH:i')) : esc_attr($default_datetime); ?>"
                            min="<?php echo esc_attr($current_datetime); ?>"
                            style="width: 100%; margin-top: 5px; display:none;" />
                        
                        <p style="margin: 5px 0 0 0;">
                            <button type="button" class="button button-small osdp-save-expiry" data-id="<?php echo esc_attr($link->id); ?>">
                                <?php esc_html_e('Save', 'okto-shareable-draft-previews'); ?>
                            </button>
                            <button type="button" class="button button-small osdp-cancel-expiry">
                                <?php esc_html_e('Cancel', 'okto-shareable-draft-previews'); ?>
                            </button>
                        </p>
                    </div>
                    <div class="osdp-actions">
                        <a href="#" class="osdp-edit-expiry-link" data-id="<?php echo esc_attr($link->id); ?>">
                            <?php esc_html_e('Edit Expiry', 'okto-shareable-draft-previews'); ?>
                        </a>
                        <a href="#" class="osdp-revoke" data-id="<?php echo esc_attr($link->id); ?>">
                            <?php esc_html_e('Delete', 'okto-shareable-draft-previews'); ?>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php
    }
    
    public static function ajax_create_link() {
        check_ajax_referer('osdp_ajax', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Permission denied', 'okto-shareable-draft-previews')]);
        }

        $post_id = isset($_POST['post_id']) ? (int) $_POST['post_id'] : 0;
        if (!$post_id) {
            wp_send_json_error(['message' => __('Invalid post', 'okto-shareable-draft-previews')]);
        }

        $label = isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '';
        $expiry_setting = isset($_POST['expiry_setting']) ? sanitize_text_field(wp_unslash($_POST['expiry_setting'])) : null;
        $custom_datetime = isset($_POST['custom_datetime']) ? sanitize_text_field(wp_unslash($_POST['custom_datetime'])) : null;

        if (empty($expiry_setting)) {
            $expiry_setting = OSDP_Utils::get_default_expiry();
        }

        // Validate custom datetime if provided
        if ($expiry_setting === 'custom' && !self::validate_custom_datetime($custom_datetime)) {
            wp_send_json_error([
                'message' => __('Invalid date/time. Please select a future date and time.', 'okto-shareable-draft-previews')
            ]);
        }

        $expires_at = OSDP_Utils::calculate_expiry($expiry_setting, $custom_datetime);

        $link = OSDP_Link::create($post_id, $label, $expires_at);
        if (!$link) {
            wp_send_json_error(['message' => __('Failed to create link', 'okto-shareable-draft-previews')]);
        }

        // Clear any cached data for this post
        wp_cache_delete($post_id, 'osdp_preview_links');
        delete_transient('osdp_links_' . $post_id);

        $url = home_url('/?osdp=' . $link->token);
        $expiry = OSDP_Utils::format_expiry($link->expires_at);
        $current_datetime = current_time('Y-m-d\TH:i', false);
        $default_datetime = gmdate('Y-m-d\TH:i', current_time('timestamp') + (7 * DAY_IN_SECONDS));
        
        // Convert GMT/UTC time to Unix timestamp for JavaScript comparison
        $expires_timestamp = null;
        if ($link->expires_at) {
            $gmt_timestamp = strtotime($link->expires_at . ' UTC');
            $expires_timestamp = $gmt_timestamp !== false ? $gmt_timestamp : null;
        }

        ob_start();
        ?>
        <div class="osdp-link" 
             data-link-id="<?php echo esc_attr($link->id); ?>"
             <?php if ($expires_timestamp): ?>data-expires-at="<?php echo esc_attr($expires_timestamp); ?>"<?php endif; ?>>
            <strong><?php echo esc_html($link->label ?: __('Link', 'okto-shareable-draft-previews')); ?></strong><br>
            <div class="osdp-url-container">
                <input type="text" value="<?php echo esc_url(home_url('/?osdp=' . $link->token)); ?>" readonly class="osdp-url-box">
                <button class="osdp-copy button"><?php esc_html_e('Copy', 'okto-shareable-draft-previews'); ?></button>
            </div>

            <!-- Status and Expiry on same line -->
            <div class="osdp-status-expiry-row">
                <span class="status active">
                    <?php esc_html_e('Active', 'okto-shareable-draft-previews'); ?>
                </span>
                
                <span class="osdp-expiry-inline">
                    <strong><?php esc_html_e('Expires:', 'okto-shareable-draft-previews'); ?></strong> 
                    <span class="osdp-expiry-display"><?php echo esc_html($expiry); ?></span>
                </span>
            </div>
            
            <!-- Date on next line -->
            <?php if ($link->expires_at): ?>
                <div class="osdp-expiry-date-row">
                    <small class="osdp-expiry-date">
                        <?php echo esc_html(get_date_from_gmt($link->expires_at, get_option('date_format') . ' ' . get_option('time_format'))); ?>
                    </small>
                </div>
            <?php endif; ?>
            
            <div class="osdp-expiry-edit" style="display:none; margin: 6px 0; padding: 8px; background: #fff; border: 1px solid #c3c4c7; border-radius: 3px;">
                <label><strong><?php esc_html_e('Set Expiry:', 'okto-shareable-draft-previews'); ?></strong></label><br>
                <select class="osdp-edit-expiry" style="width: 100%; margin-top: 5px;">
                    <?php foreach (OSDP_Utils::get_expiry_options() as $k => $v): ?>
                        <option value="<?php echo esc_attr($k); ?>">
                            <?php echo esc_html($v); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="datetime-local" 
                    class="osdp-edit-custom-datetime" 
                    min="<?php echo esc_attr($current_datetime); ?>"
                    value="<?php echo esc_attr($default_datetime); ?>"
                    style="width: 100%; margin-top: 5px; display:none;" />
                
                <p style="margin: 5px 0 0 0;">
                    <button type="button" class="button button-small osdp-save-expiry" data-id="<?php echo esc_attr($link->id); ?>">
                        <?php esc_html_e('Save', 'okto-shareable-draft-previews'); ?>
                    </button>
                    <button type="button" class="button button-small osdp-cancel-expiry">
                        <?php esc_html_e('Cancel', 'okto-shareable-draft-previews'); ?>
                    </button>
                </p>
            </div>
            <div class="osdp-actions">
                <a href="#" class="osdp-edit-expiry-link" data-id="<?php echo esc_attr($link->id); ?>">
                    <?php esc_html_e('Edit Expiry', 'okto-shareable-draft-previews'); ?>
                </a>
                <a href="#" class="osdp-revoke" data-id="<?php echo esc_attr($link->id); ?>">
                    <?php esc_html_e('Delete', 'okto-shareable-draft-previews'); ?>
                </a>
            </div>
        </div>
        <?php
        $html = ob_get_clean();

        wp_send_json_success([
            'html' => $html, 
            'link_id' => $link->id,
            'expires_timestamp' => $expires_timestamp
        ]);
    }

    public static function enqueue($hook) {
        if (!in_array($hook, ['post.php', 'post-new.php'])) return;
        
        // Change SDP_VERSION to a new number like '1.0.1' or add time()
        wp_enqueue_script('osdp-metabox', OSDP_PLUGIN_URL . 'assets/js/osdp-metabox.js', ['jquery'], '1.0.1', true);
        wp_enqueue_style('osdp-admin-styles', OSDP_PLUGIN_URL . 'assets/css/osdp-admin.css', [], '1.0.1');
    
        wp_localize_script('osdp-metabox', 'osdp_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('osdp_ajax')
        ]);
    }
    
    public static function ajax_revoke_link() {
        check_ajax_referer('osdp_ajax', 'nonce');
        if (!current_user_can('publish_posts')) {
            wp_send_json_error(['message' => __('Permission denied', 'okto-shareable-draft-previews')]);
        }

        $link_id = !empty($_POST['link_id']) ? absint(wp_unslash($_POST['link_id'])) : 0;

        if (!$link_id) {
            wp_send_json_error(['message' => __('Invalid or missing link ID.', 'okto-shareable-draft-previews')]);
        }
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $link = $GLOBALS['wpdb']->get_row(
            $GLOBALS['wpdb']->prepare(
                "SELECT * FROM %i WHERE id = %d",
                OSDP_Database::get_table(),
                $link_id
            )
        );

        if (!$link) {
            wp_send_json_error(['message' => __('Link not found', 'okto-shareable-draft-previews')]);
        }

        $link_obj = new OSDP_Link((array)$link);
        $deleted = $link_obj->delete();

        if ($deleted) {
            // Clear cached data for this post
            wp_cache_delete($link->post_id, 'osdp_preview_links');
            delete_transient('osdp_links_' . $link->post_id);
            
            wp_send_json_success(['message' => __('Link deleted successfully', 'okto-shareable-draft-previews')]);
        } else {
            wp_send_json_error(['message' => __('Failed to delete link', 'okto-shareable-draft-previews')]);
        }
    }

    public static function ajax_update_expiry() {
        check_ajax_referer('osdp_ajax', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(['message' => __('Permission denied', 'okto-shareable-draft-previews')]);
        }

        $link_id = !empty($_POST['link_id']) ? absint(wp_unslash($_POST['link_id'])) : 0;

        if (!$link_id) {
            wp_send_json_error(['message' => __('Invalid or missing link ID.', 'okto-shareable-draft-previews')]);
        }
        
        $expiry_setting = !empty($_POST['expiry_setting'])
            ? sanitize_text_field(wp_unslash($_POST['expiry_setting']))
            : 'none';

        $custom_datetime = !empty($_POST['custom_datetime'])
            ? sanitize_text_field(wp_unslash($_POST['custom_datetime']))
            : null;

        // Validate custom datetime if provided
        if ($expiry_setting === 'custom' && !self::validate_custom_datetime($custom_datetime)) {
            wp_send_json_error([
                'message' => __('Invalid date/time. Please select a future date and time.', 'okto-shareable-draft-previews')
            ]);
        }

        global $wpdb;
        $table = OSDP_Database::get_table();

        $cache_key = "osdp_link_{$link_id}";
        $link = wp_cache_get($cache_key, 'osdp_links');

        if (false === $link) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $link = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT * FROM %i WHERE id = %d",
                    $table,
                    $link_id
                )
            );

            if ($link) {
                wp_cache_set($cache_key, $link, 'osdp_links', 15 * MINUTE_IN_SECONDS);
            } else {
                wp_cache_set($cache_key, 'not_found', 'osdp_links', 2 * MINUTE_IN_SECONDS);
            }
        }

        if (!$link || 'not_found' === $link) {
            wp_send_json_error(['message' => __('Link not found or expired.', 'okto-shareable-draft-previews')]);
        }

        $expires_at = OSDP_Utils::calculate_expiry($expiry_setting, $custom_datetime);
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update(
            $table,
            ['expires_at' => $expires_at],
            ['id' => $link_id],
            ['%s'],
            ['%d']
        );

        // Clear cached data for this link and post
        wp_cache_delete($cache_key, 'osdp_links');
        wp_cache_delete($link->post_id, 'osdp_preview_links');
        delete_transient('osdp_links_' . $link->post_id);

        $formatted_expiry = OSDP_Utils::format_expiry($expires_at);
        $expiry_date = $expires_at ? get_date_from_gmt($expires_at, get_option('date_format') . ' ' . get_option('time_format')) : '';
        
        // Convert GMT/UTC time to Unix timestamp for JavaScript comparison
        $expires_timestamp = null;
        if ($expires_at) {
            $gmt_timestamp = strtotime($expires_at . ' UTC');
            $expires_timestamp = $gmt_timestamp !== false ? $gmt_timestamp : null;
        }

        wp_send_json_success([
            'expiry_display' => $formatted_expiry,
            'expiry_date' => $expiry_date,
            'expires_at' => $expires_at,
            'expires_timestamp' => $expires_timestamp
        ]); 
    }
}