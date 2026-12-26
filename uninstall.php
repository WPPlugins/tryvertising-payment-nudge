<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
// Removes only this plugin's own options and cron hook, matching the
// other plugins in the Tryvertising line.
//
// Intentionally retained (NOT deleted here):
// - Per-order reminder history stored as order meta
//   (_tvpn_reminder_count, _tvpn_last_sent_ts, _tvpn_coupon_code,
//   _tvpn_coupon_id). It is part of each order's record.
// - Any tvpn- coupons already issued to customers by the Pro build.
//   Those are live, customer-facing discount codes that may already
//   have been announced by email; silently deleting them on uninstall
//   would break a promise made to a customer. Delete them manually
//   under Marketing > Coupons if they are no longer wanted.
delete_option( 'tvpn_settings' );
delete_option( 'tvpn_pro_settings' );
delete_option( 'tvpn_log' );
wp_clear_scheduled_hook( 'tvpn_daily_check' );
