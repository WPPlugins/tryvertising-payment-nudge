<?php
/**
 * Daily scan, eligibility rules, sent log, and the per-order
 * "send reminder now" admin action.
 *
 * Per-order reminder state (_tvpn_reminder_count, _tvpn_last_sent_ts)
 * is stored through the WC_Order CRUD meta API, so it is HPOS-safe.
 * The sent log is a capped option array (newest last), in UTC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TVPN_LOG_CAP', 200 );

/**
 * Order statuses that may receive a reminder. Paid, processing,
 * completed, cancelled, refunded and failed orders are never in
 * this list, so they are never emailed.
 *
 * @return string[]
 */
function tvpn_eligible_statuses() {
	return array( 'pending', 'on-hold' );
}

/**
 * Is this order eligible for payment reminders at all?
 * Checks object type (refund objects are not orders for this
 * purpose), status, payment gateway, and billing email.
 *
 * @param mixed $order Candidate order object.
 * @return bool
 */
function tvpn_order_is_eligible( $order ) {
	if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
		return false;
	}
	if ( ! in_array( $order->get_status(), tvpn_eligible_statuses(), true ) ) {
		return false;
	}
	if ( ! in_array( $order->get_payment_method(), tvpn_gateway_list(), true ) ) {
		return false;
	}
	if ( '' === trim( (string) $order->get_billing_email() ) ) {
		return false;
	}
	return true;
}

/**
 * Effective max reminders per order. Pro filters this to the
 * escalation sequence length.
 *
 * @param WC_Order $order Order object.
 * @return int
 */
function tvpn_max_reminders( $order ) {
	$s = tvpn_get_settings();
	return (int) apply_filters( 'tvpn_max_reminders', max( 1, (int) $s['max_reminders'] ), $order );
}

/**
 * The order age in days at which reminder $number becomes due.
 * Free schedule: first_days, then every interval_days.
 * Pro filters in the escalation schedule and per-gateway first days
 * via 'tvpn_schedule_day'.
 *
 * @param int      $number  Reminder number (1-based).
 * @param WC_Order $order   Order object.
 * @param string   $gateway Payment method id.
 * @return int
 */
function tvpn_schedule_day( $number, $order, $gateway ) {
	$s   = tvpn_get_settings();
	$day = (int) $s['first_days'] + ( max( 1, $number ) - 1 ) * (int) $s['interval_days'];
	return (int) apply_filters( 'tvpn_schedule_day', $day, $number, $order, $gateway );
}

/**
 * Is the next reminder for this order due right now?
 *
 * @param WC_Order $order Order object.
 * @param int      $now   Current timestamp (UTC).
 * @return bool
 */
function tvpn_reminder_is_due( $order, $now ) {
	$count = (int) $order->get_meta( '_tvpn_reminder_count' );
	if ( $count >= tvpn_max_reminders( $order ) ) {
		return false;
	}
	$created = $order->get_date_created();
	if ( ! $created ) {
		return false;
	}
	$age_days = (int) floor( ( $now - $created->getTimestamp() ) / DAY_IN_SECONDS );
	if ( $age_days < tvpn_schedule_day( $count + 1, $order, $order->get_payment_method() ) ) {
		return false;
	}
	$last = (int) $order->get_meta( '_tvpn_last_sent_ts' );
	if ( $last > 0 ) {
		$s = tvpn_get_settings();
		// Pro escalation steps have their own spacing (the schedule
		// day already encodes it), so the free interval floor only
		// applies when Pro is off.
		if ( ! tvpn_is_pro() && ( $now - $last ) < (int) $s['interval_days'] * DAY_IN_SECONDS ) {
			return false;
		}
	}
	return true;
}

/**
 * Append an entry to the capped sent log.
 *
 * @param array $entry Log entry (order_id, ts, number, gateway, status, type).
 */
function tvpn_add_log_entry( $entry ) {
	$log = get_option( 'tvpn_log', array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	$log[] = $entry;
	if ( count( $log ) > TVPN_LOG_CAP ) {
		$log = array_slice( $log, -TVPN_LOG_CAP );
	}
	update_option( 'tvpn_log', $log );
}

/**
 * The sent log, newest first.
 *
 * @return array
 */
function tvpn_get_log() {
	$log = get_option( 'tvpn_log', array() );
	if ( ! is_array( $log ) ) {
		return array();
	}
	return array_reverse( $log );
}

/**
 * Daily scan: find unpaid manual-payment orders whose next reminder
 * is due and send it. Returns the number of reminders sent.
 * Pro hooks 'tvpn_after_daily_scan' for follow-up work such as
 * auto-cancelling long-unpaid orders. That hook fires on EVERY scan,
 * including when reminders are disabled: auto-cancel is an
 * independent Pro feature and must not silently depend on the
 * reminder enable switch.
 *
 * @return int
 */
function tvpn_run_daily_check() {
	$now = time();
	$s   = tvpn_get_settings();
	if ( 'yes' !== $s['enabled'] ) {
		// Reminders are off, but scan followers (Pro auto-cancel)
		// still run — they are independent of the reminder switch.
		do_action( 'tvpn_after_daily_scan', $now );
		return 0;
	}
	$sent   = 0;
	$orders = wc_get_orders(
		array(
			'limit'   => -1,
			'type'    => 'shop_order',
			'status'  => tvpn_eligible_statuses(),
			'orderby' => 'date',
			'order'   => 'ASC',
		)
	);
	foreach ( $orders as $order ) {
		if ( ! tvpn_order_is_eligible( $order ) ) {
			continue;
		}
		if ( ! tvpn_reminder_is_due( $order, $now ) ) {
			continue;
		}
		if ( tvpn_send_reminder_for_order( $order ) ) {
			$sent++;
		}
	}
	do_action( 'tvpn_after_daily_scan', $now );
	return $sent;
}

/**
 * Per-order "Send reminder now": order actions dropdown entry.
 * The action URL carries a nonce and is handled by
 * tvpn_handle_send_now() on admin-post.php.
 *
 * @param array    $actions Existing order actions.
 * @param WC_Order $order   Order object.
 * @return array
 */
function tvpn_order_actions( $actions, $order ) {
	if ( tvpn_order_is_eligible( $order ) && current_user_can( 'edit_shop_order', $order->get_id() ) ) {
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=tvpn_send_reminder_now&order_id=' . $order->get_id() ),
			'tvpn_send_now_' . $order->get_id()
		);
		$actions['tvpn_send_reminder'] = array(
			'url'    => $url,
			'name'   => __( 'Send payment reminder now', 'tryvertising-payment-nudge' ),
			'action' => 'tvpn_send_reminder',
		);
	}
	return $actions;
}
add_filter( 'woocommerce_admin_order_actions', 'tvpn_order_actions', 10, 2 );

/**
 * Handle the send-now action. Capability + nonce checked; the order
 * must still be eligible (status and gateway re-checked here, so a
 * paid or cancelled order is never emailed from a stale link).
 * Manual sends ignore the schedule but respect the max reminders cap.
 */
function tvpn_handle_send_now() {
	if ( ! isset( $_GET['order_id'] ) ) {
		wp_die( esc_html__( 'Missing order.', 'tryvertising-payment-nudge' ) );
	}
	$order_id = absint( $_GET['order_id'] );
	if ( ! current_user_can( 'edit_shop_order', $order_id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'tryvertising-payment-nudge' ) );
	}
	check_admin_referer( 'tvpn_send_now_' . $order_id );
	$order = wc_get_order( $order_id );
	if ( ! tvpn_order_is_eligible( $order ) ) {
		wp_safe_redirect( add_query_arg( 'tvpn_notice', 'ineligible', tvpn_order_edit_url( $order_id ) ) );
		exit;
	}
	if ( (int) $order->get_meta( '_tvpn_reminder_count' ) >= tvpn_max_reminders( $order ) ) {
		wp_safe_redirect( add_query_arg( 'tvpn_notice', 'maxed', tvpn_order_edit_url( $order_id ) ) );
		exit;
	}
	$sent = tvpn_send_reminder_for_order( $order );
	wp_safe_redirect( add_query_arg( 'tvpn_notice', $sent ? 'sent' : 'failed', tvpn_order_edit_url( $order_id ) ) );
	exit;
}
add_action( 'admin_post_tvpn_send_reminder_now', 'tvpn_handle_send_now' );

/**
 * HPOS-aware order edit URL.
 *
 * @param int $order_id Order id.
 * @return string
 */
function tvpn_order_edit_url( $order_id ) {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
		return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id );
	}
	return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
}

/**
 * Admin notices for the send-now result.
 */
function tvpn_send_now_notice() {
	if ( ! isset( $_GET['tvpn_notice'] ) || ! current_user_can( 'edit_shop_orders' ) ) {
		return;
	}
	$notice = sanitize_key( wp_unslash( $_GET['tvpn_notice'] ) );
	$map    = array(
		'sent'       => array( 'success', __( 'Payment reminder sent.', 'tryvertising-payment-nudge' ) ),
		'failed'     => array( 'error', __( 'Payment reminder could not be sent. Check the mail setup on this site.', 'tryvertising-payment-nudge' ) ),
		'ineligible' => array( 'warning', __( 'That order is not eligible for a payment reminder (status or payment method changed).', 'tryvertising-payment-nudge' ) ),
		'maxed'      => array( 'warning', __( 'That order has already reached the maximum number of reminders.', 'tryvertising-payment-nudge' ) ),
	);
	if ( ! isset( $map[ $notice ] ) ) {
		return;
	}
	echo '<div class="notice notice-' . esc_attr( $map[ $notice ][0] ) . '"><p>' . esc_html( $map[ $notice ][1] ) . '</p></div>';
}
add_action( 'admin_notices', 'tvpn_send_now_notice' );

/**
 * Order admin metabox with reminder state and a send-now button,
 * for both the classic order screen and the HPOS order screen.
 */
function tvpn_register_metabox() {
	$screen = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
		? 'woocommerce_page_wc-orders'
		: 'shop_order';
	add_meta_box(
		'tvpn-reminder-box',
		__( 'Payment reminders', 'tryvertising-payment-nudge' ),
		'tvpn_render_metabox',
		$screen,
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', 'tvpn_register_metabox' );

/**
 * @param mixed $post_or_order WP_Post (classic) or WC_Order (HPOS).
 */
function tvpn_render_metabox( $post_or_order ) {
	$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
	if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
		echo '<p>' . esc_html__( 'No order found.', 'tryvertising-payment-nudge' ) . '</p>';
		return;
	}
	$count = (int) $order->get_meta( '_tvpn_reminder_count' );
	$last  = (int) $order->get_meta( '_tvpn_last_sent_ts' );
	/* translators: %d: number of reminders sent */
	echo '<p>' . esc_html( sprintf( __( 'Reminders sent: %d', 'tryvertising-payment-nudge' ), $count ) ) . '</p>';
	if ( $last > 0 ) {
		/* translators: %s: date and time (UTC) of the last reminder */
		echo '<p>' . esc_html( sprintf( __( 'Last sent (UTC): %s', 'tryvertising-payment-nudge' ), gmdate( 'Y-m-d H:i:s', $last ) ) ) . '</p>';
	}
	if ( tvpn_order_is_eligible( $order ) ) {
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=tvpn_send_reminder_now&order_id=' . $order->get_id() ),
			'tvpn_send_now_' . $order->get_id()
		);
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Send reminder now', 'tryvertising-payment-nudge' ) . '</a></p>';
	} else {
		echo '<p>' . esc_html__( 'This order is not eligible for reminders (paid, closed, or an online payment method).', 'tryvertising-payment-nudge' ) . '</p>';
	}
}
