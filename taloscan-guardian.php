<?php
/**
 * Plugin Name: Taloscan Site Guardian
 * Plugin URI:  https://taloscan.com/wordpress_plugin
 * Description: Connects your WordPress & WooCommerce store to Taloscan for automated Accessibility (ADA/WCAG), SEO-breakage, SSL/Security, Email DNS/Blacklist, and WooCommerce Checkout health monitoring.
 * Version:     1.0.0
 * Author:      Taloscan
 * Author URI:  https://taloscan.com
 * License:     GPLv2 or later
 * Text Domain: taloscan-site-guardian
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'TALOSCAN_GUARDIAN_VERSION', '1.0.0' );
define( 'TALOSCAN_OPT_API_URL', 'taloscan_api_url' );
define( 'TALOSCAN_OPT_API_KEY', 'taloscan_api_key' );
define( 'TALOSCAN_OPT_LAST_STATUS', 'taloscan_last_status' );

/**
 * Register hourly cron schedule on activation.
 */
register_activation_hook( __FILE__, function() {
    if ( ! wp_next_scheduled( 'taloscan_guardian_heartbeat_cron' ) ) {
        wp_schedule_event( time(), 'hourly', 'taloscan_guardian_heartbeat_cron' );
    }
});

register_deactivation_hook( __FILE__, function() {
    wp_clear_scheduled_hook( 'taloscan_guardian_heartbeat_cron' );
});

add_action( 'taloscan_guardian_heartbeat_cron', 'taloscan_send_heartbeat' );

/**
 * Collect real WordPress & WooCommerce internal health metrics.
 */
function taloscan_collect_telemetry() {
    global $wp_version;

    if ( ! function_exists( 'get_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $all_plugins    = get_plugins();
    $active_plugins = (array) get_option( 'active_plugins', array() );
    $update_data    = get_site_transient( 'update_plugins' );
    $outdated_count = 0;
    if ( is_object( $update_data ) && ! empty( $update_data->response ) && is_array( $update_data->response ) ) {
        $outdated_count = count( $update_data->response );
    }

    $theme       = wp_get_theme();
    $wc_active   = class_exists( 'WooCommerce' );
    $wc_version  = $wc_active && defined( 'WC_VERSION' ) ? WC_VERSION : '';
    $wc_cart_ok  = null;
    $wc_check_ok = null;

    if ( $wc_active && function_exists( 'wc_get_page_id' ) ) {
        $cart_id     = wc_get_page_id( 'cart' );
        $checkout_id = wc_get_page_id( 'checkout' );
        $wc_cart_ok  = ( $cart_id > 0 && 'publish' === get_post_status( $cart_id ) );
        $wc_check_ok = ( $checkout_id > 0 && 'publish' === get_post_status( $checkout_id ) );
    }

    return array(
        'site_url'           => home_url( '/' ),
        'site_name'          => get_bloginfo( 'name' ),
        'wp_version'         => $wp_version,
        'php_version'        => PHP_VERSION,
        'active_theme'       => $theme->get( 'Name' ),
        'plugins_total'      => count( $active_plugins ),
        'plugins_installed'  => count( $all_plugins ),
        'plugins_outdated'   => $outdated_count,
        'woocommerce_active' => $wc_active,
        'wc_version'         => $wc_version,
        'wc_cart_ok'         => $wc_cart_ok,
        'wc_checkout_ok'     => $wc_check_ok,
        'debug_mode_on'      => ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ),
        'plugin_version'     => TALOSCAN_GUARDIAN_VERSION,
    );
}

/**
 * Send telemetry heartbeat to Taloscan Cloud.
 */
function taloscan_send_heartbeat( $trigger_scan = false ) {
    $api_url = rtrim( get_option( TALOSCAN_OPT_API_URL, 'https://taloscan.com' ), '/' );
    $api_key = trim( get_option( TALOSCAN_OPT_API_KEY, '' ) );

    if ( empty( $api_key ) ) {
        return array( 'ok' => false, 'error' => 'API Key is not configured.' );
    }

    $payload                 = taloscan_collect_telemetry();
    $payload['trigger_scan'] = (bool) $trigger_scan;

    $response = wp_remote_post(
        $api_url . '/api_wp_heartbeat',
        array(
            'timeout' => 15,
            'headers' => array(
                'Content-Type'       => 'application/json',
                'X-Taloscan-Api-Key' => $api_key,
            ),
            'body'    => wp_json_encode( $payload ),
        )
    );

    if ( is_wp_error( $response ) ) {
        return array( 'ok' => false, 'error' => $response->get_error_message() );
    }

    $code = wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( 200 === $code && is_array( $body ) && ! empty( $body['ok'] ) ) {
        update_option( TALOSCAN_OPT_LAST_STATUS, $body );
        return $body;
    }

    return array(
        'ok'    => false,
        'error' => isset( $body['error'] ) ? $body['error'] : 'HTTP ' . $code,
    );
}

/**
 * Admin Menu Page under Tools -> Taloscan Guardian.
 */
add_action( 'admin_menu', function() {
    add_management_page(
        'Taloscan Site Guardian',
        'Taloscan Guardian',
        'manage_options',
        'taloscan-guardian',
        'taloscan_render_admin_page'
    );
});

function taloscan_render_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $notice_type = '';
    $notice_msg  = '';
    if ( isset( $_POST['taloscan_save_settings'] ) && check_admin_referer( 'taloscan_guardian_save' ) ) {
        $url = isset( $_POST['taloscan_api_url'] ) ? esc_url_raw( wp_unslash( $_POST['taloscan_api_url'] ) ) : 'https://taloscan.com';
        $key = isset( $_POST['taloscan_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['taloscan_api_key'] ) ) : '';
        update_option( TALOSCAN_OPT_API_URL, $url ? $url : 'https://taloscan.com' );
        update_option( TALOSCAN_OPT_API_KEY, $key );

        $sync = taloscan_send_heartbeat( ! empty( $_POST['taloscan_trigger_scan'] ) );
        if ( ! empty( $sync['ok'] ) ) {
            $notice_type = 'success';
            $notice_msg  = 'Connected! Site synced with Taloscan Guardian.';
        } else {
            $notice_type = 'error';
            $notice_msg  = 'Sync failed: ' . ( isset( $sync['error'] ) ? $sync['error'] : 'Unknown error' );
        }
    }

    $api_url   = get_option( TALOSCAN_OPT_API_URL, 'https://taloscan.com' );
    $api_key   = get_option( TALOSCAN_OPT_API_KEY, '' );
    $last      = get_option( TALOSCAN_OPT_LAST_STATUS, array() );
    $telemetry = taloscan_collect_telemetry();
    ?>
    <div class="wrap">
        <h1>Taloscan Site Guardian</h1>
        <p>Connect your WordPress &amp; WooCommerce site to <a href="https://taloscan.com" target="_blank">Taloscan</a> for continuous Accessibility, SEO-Breakage, SSL/Security, Email DNS/Blacklist, and Checkout health monitoring.</p>
        <?php if ( ! empty( $notice_msg ) ) : ?>
        <div class="notice notice-<?php echo esc_attr( $notice_type ); ?>"><p><?php echo esc_html( $notice_msg ); ?></p></div>
        <?php endif; ?>

        <form method="post" style="background:#fff;padding:20px;border:1px solid #ccd0d4;border-radius:8px;max-width:720px;margin-top:16px;">
            <?php wp_nonce_field( 'taloscan_guardian_save' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="taloscan_api_url">Taloscan Server URL</label></th>
                    <td><input name="taloscan_api_url" id="taloscan_api_url" type="url" value="<?php echo esc_attr( $api_url ); ?>" class="regular-text" required></td>
                </tr>
                <tr>
                    <th scope="row"><label for="taloscan_api_key">Workspace API Key</label></th>
                    <td>
                        <input name="taloscan_api_key" id="taloscan_api_key" type="text" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text" placeholder="talo_live_..." required>
                        <p class="description">Find your key in your Taloscan dashboard under <strong>WordPress Plugin</strong>.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Run Immediate External Scan</th>
                    <td><label><input type="checkbox" name="taloscan_trigger_scan" value="1" checked> Run full 4-in-1 external scan right after saving</label></td>
                </tr>
            </table>
            <p class="submit">
                <button type="submit" name="taloscan_save_settings" class="button button-primary">Save &amp; Sync with Taloscan</button>
            </p>
        </form>

        <div style="background:#fff;padding:20px;border:1px solid #ccd0d4;border-radius:8px;max-width:720px;margin-top:20px;">
            <h2>Live Internal Site Health</h2>
            <ul>
                <li><strong>WordPress:</strong> <?php echo esc_html( $telemetry['wp_version'] ); ?> | <strong>PHP:</strong> <?php echo esc_html( $telemetry['php_version'] ); ?></li>
                <li><strong>Active Theme:</strong> <?php echo esc_html( $telemetry['active_theme'] ); ?></li>
                <li><strong>Active Plugins:</strong> <?php echo intval( $telemetry['plugins_total'] ); ?> (<strong>Outdated:</strong> <?php echo intval( $telemetry['plugins_outdated'] ); ?>)</li>
                <?php if ( $telemetry['woocommerce_active'] ) : ?>
                <li><strong>WooCommerce:</strong> v<?php echo esc_html( $telemetry['wc_version'] ); ?> |
                    Cart Page: <?php echo $telemetry['wc_cart_ok'] ? '<span style="color:green;">OK</span>' : '<span style="color:red;">Missing</span>'; ?> |
                    Checkout Page: <?php echo $telemetry['wc_checkout_ok'] ? '<span style="color:green;">OK</span>' : '<span style="color:red;">Missing</span>'; ?>
                </li>
                <?php endif; ?>
            </ul>
            <?php if ( ! empty( $last['scores'] ) ) : ?>
            <h3>Latest Taloscan Cloud Guardian Scores</h3>
            <p>
                Overall: <strong><?php echo esc_html( null !== $last['scores']['overall'] ? $last['scores']['overall'] . '/100' : 'Pending' ); ?></strong> |
                Accessibility: <strong><?php echo esc_html( null !== $last['scores']['accessibility'] ? $last['scores']['accessibility'] . '/100' : '—' ); ?></strong> |
                SEO: <strong><?php echo esc_html( null !== $last['scores']['seo'] ? $last['scores']['seo'] . '/100' : '—' ); ?></strong> |
                Security: <strong><?php echo esc_html( null !== $last['scores']['security'] ? $last['scores']['security'] . '/100' : '—' ); ?></strong> |
                Email DNS: <strong><?php echo esc_html( null !== $last['scores']['email'] ? $last['scores']['email'] . '/100' : '—' ); ?></strong>
            </p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
