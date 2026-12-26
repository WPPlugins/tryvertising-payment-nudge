<?php
/**
 * Reminder email: template placeholders, payment link, test email.
 * Pro-only additions (final-reminder coupon line) are filtered in
 * by the Pro build through 'tvpn_email_extra_lines'; the free build
 * ships no Pro code.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link to the order payment page (order-pay), which works for the
 * customer without guessing account state. Falls back to the
 * my-account view-order URL.
 *
 * @param WC_Order $order Order object.
 * @return string
 */
function tvpn_payment_link( $order ) {
	$link = $order->get_checkout_payment_url();
	if ( ! $link ) {
		$link = $order->get_view_order_url();
	}
	return $link;
}

/**
 * Placeholder replacements for an order.
 *
 * @param WC_Order $order Order object.
 * @return array<string,string>
 */
function tvpn_placeholders( $order ) {
	$created = $order->get_date_created();
	$gateway = null;
	if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
		$gateways = WC()->payment_gateways()->payment_gateways();
		$method   = $order->get_payment_method();
		if ( isset( $gateways[ $method ] ) ) {
			$gateway = $gateways[ $method ];
		}
	}
	$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	if ( '' === $name ) {
		$name = $order->get_billing_email();
	}
	return array(
		'{order_number}'   => (string) $order->get_order_number(),
		'{order_total}'    => wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ),
		'{customer_name}'  => $name,
		'{payment_method}' => $gateway ? $gateway->get_title() : $order->get_payment_method_title(),
		'{order_date}'     => $created ? $created->date_i18n( get_option( 'date_format' ) ) : '',
		'{payment_link}'   => tvpn_payment_link( $order ),
	);
}

/**
 * Subject + body for reminder number $number on $order.
 * Pro filters in per-step templates via 'tvpn_template_for_reminder'.
 *
 * @param WC_Order $order  Order object.
 * @param int      $number Reminder number (1-based).
 * @return array{subject:string,body:string}
 */
function tvpn_render_template( $order, $number ) {
	$s         = tvpn_get_settings();
	$template  = array(
		'subject' => $s['email_subject'],
		'body'    => $s['email_body'],
	);
	$template  = apply_filters( 'tvpn_template_for_reminder', $template, $order, $number );
	$replace   = tvpn_placeholders( $order );
	$subject   = str_replace( array_keys( $replace ), array_values( $replace ), (string) $template['subject'] );
	$body      = str_replace( array_keys( $replace ), array_values( $replace ), (string) $template['body'] );
	// Pro filter: extra lines (for example a final-reminder coupon code).
	$extra = apply_filters( 'tvpn_email_extra_lines', '', $order, $number );
	if ( '' !== $extra ) {
		$body .= "\n" . $extra;
	}
	return array(
		'subject' => $subject,
		'body'    => $body,
	);
}

/**
 * Send the next reminder for an order and record it.
 * Returns true when wp_mail accepted the message.
 *
 * @param WC_Order $order Order object.
 * @return bool
 */
function tvpn_send_reminder_for_order( $order ) {
	if ( ! $order instanceof WC_Order || $order instanceof WC_Order_Refund ) {
		return false;
	}
	$email = $order->get_billing_email();
	if ( ! $email ) {
		return false;
	}
	$count   = (int) $order->get_meta( '_tvpn_reminder_count' );
	$number  = $count + 1;
	$render  = tvpn_render_template( $order, $number );
	$sent    = wp_mail( $email, $render['subject'], $render['body'] );
	$now     = time();
	if ( $sent ) {
		$order->update_meta_data( '_tvpn_reminder_count', $number );
		$order->update_meta_data( '_tvpn_last_sent_ts', $now );
		$order->save();
		/* translators: %d: reminder number */
		$order->add_order_note( sprintf( __( 'Payment reminder %d sent by Tryvertising Payment Nudge.', 'tryvertising-payment-nudge' ), $number ) );
	}
	// Let followers react to the send outcome. Pro uses this to undo
	// anything created while rendering the email (for example the
	// final-reminder coupon) when the send failed, so a coupon never
	// persists for an email the customer did not receive.
	do_action( 'tvpn_after_reminder_send', $order, $number, (bool) $sent );
	tvpn_add_log_entry(
		array(
			'order_id' => $order->get_id(),
			'ts'       => $now,
			'number'   => $number,
			'gateway'  => $order->get_payment_method(),
			'status'   => $sent ? 'sent' : 'failed',
			'type'     => 'reminder',
		)
	);
	return (bool) $sent;
}

function tvpn_send_test_email() {
	$admin  = get_option( 'admin_email' );
	$s      = tvpn_get_settings();
	$orders = wc_get_orders(
		array(
			'limit'   => 1,
			'type'    => 'shop_order',
			'orderby' => 'date',
			'order'   => 'DESC',
		)
	);
	if ( $orders && $orders[0] instanceof WC_Order && ! $orders[0] instanceof WC_Order_Refund ) {
		$render = tvpn_render_template( $orders[0], 1 );
		$body   = $render['body'];
	} else {
		$body = str_replace(
			array( '{order_number}', '{order_total}', '{customer_name}', '{payment_method}', '{order_date}', '{payment_link}' ),
			array( '1001', wp_strip_all_tags( wc_price( 49 ) ), __( 'Test Customer', 'tryvertising-payment-nudge' ), __( 'Direct bank transfer', 'tryvertising-payment-nudge' ), current_time( get_option( 'date_format' ) ), home_url( '/' ) ),
			$s['email_body']
		);
	}
	$body .= "\n" . __( 'This is only a test email; no reminder was logged.', 'tryvertising-payment-nudge' );
	return wp_mail( $admin, $s['email_subject'] . ' (test)', $body );
}
