<?php
/**
 * Plugin Name:       Tryvertising Payment Nudge
 * Description:       Send a payment reminder email for WooCommerce orders that are stuck unpaid on a manual payment method (bank transfer, cheque, cash on delivery), with a link to the order payment page, a sent log, and a per-order send-now action.
 * Version:           1.0.0
 * Author:            Pieter Lombard
 * Author URI:        https://profiles.wordpress.org/zentraglow/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tryvertising-payment-nudge
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 8.8
 * WC tested up to:   11.2.1
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TVPN_VERSION', '1.0.0' );
define( 'TVPN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TVPN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce HPOS compatibility.
 * All order reads go through wc_get_orders() and WC_Order methods,
 * and per-order state is stored with the order CRUD meta API,
 * never through direct order-table SQL.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, false );
		}
	}
);

/**
 * Pro gate. In the free build this is always false: Pro files are
 * not shipped here at all. In the release build, includes/pro-gate.php
 * + pro-freemius.php replace this with the Freemius
 * can_use_premium_code() check. Do not ship Pro code in this folder.
 *
 * @return bool
 */
if ( ! function_exists( 'tvpn_is_pro' ) ) {
	function tvpn_is_pro() {
		return false;
	}
}

require_once TVPN_PLUGIN_DIR . 'includes/settings.php';
require_once TVPN_PLUGIN_DIR . 'includes/email.php';
require_once TVPN_PLUGIN_DIR . 'includes/nudges.php';
require_once TVPN_PLUGIN_DIR . 'includes/admin-log.php';

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					// Dependency warning only, scoped to the Plugins
					// screen and to users who can act on it, so it
					// never appears across the dashboard.
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					$screen = get_current_screen();
					if ( ! $screen || 'plugins' !== $screen->id ) {
						return;
					}
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Tryvertising Payment Nudge requires WooCommerce to be installed and active.', 'tryvertising-payment-nudge' ) . '</p></div>';
				}
			);
			return;
		}
	}
);

/** Schedule the daily scan on activation; clear it on deactivation. */
register_activation_hook(
	__FILE__,
	function () {
		if ( ! wp_next_scheduled( 'tvpn_daily_check' ) ) {
			wp_schedule_event( time(), 'daily', 'tvpn_daily_check' );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'tvpn_daily_check' );
	}
);
add_action( 'tvpn_daily_check', 'tvpn_run_daily_check' );
