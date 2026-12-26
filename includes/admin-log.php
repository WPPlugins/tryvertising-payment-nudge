<?php
/**
 * Sent log admin page: order, date sent (UTC), reminder number,
 * gateway, result. Log is capped (see TVPN_LOG_CAP in nudges.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvpn_log_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$log = tvpn_get_log();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Payment Reminder Log', 'tryvertising-payment-nudge' ); ?></h1>
		<table class="widefat">
			<thead><tr>
				<th><?php esc_html_e( 'Order', 'tryvertising-payment-nudge' ); ?></th>
				<th><?php esc_html_e( 'Date sent (UTC)', 'tryvertising-payment-nudge' ); ?></th>
				<th><?php esc_html_e( 'Reminder', 'tryvertising-payment-nudge' ); ?></th>
				<th><?php esc_html_e( 'Gateway', 'tryvertising-payment-nudge' ); ?></th>
				<th><?php esc_html_e( 'Result', 'tryvertising-payment-nudge' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $log ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No reminders sent yet.', 'tryvertising-payment-nudge' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $log as $entry ) : ?>
				<tr>
					<td>
						<?php if ( ! empty( $entry['order_id'] ) ) : ?>
							<a href="<?php echo esc_url( tvpn_order_edit_url( (int) $entry['order_id'] ) ); ?>">#<?php echo absint( $entry['order_id'] ); ?></a>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( ! empty( $entry['ts'] ) ? gmdate( 'Y-m-d H:i:s', (int) $entry['ts'] ) : '' ); ?></td>
					<td><?php echo absint( isset( $entry['number'] ) ? $entry['number'] : 0 ); ?></td>
					<td><?php echo esc_html( isset( $entry['gateway'] ) ? $entry['gateway'] : '' ); ?></td>
					<td><?php echo esc_html( isset( $entry['status'] ) ? $entry['status'] : '' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'A reminder is only recorded as sent when wp_mail accepted it. Failed sends stay in the log as failed and do not use up a reminder slot.', 'tryvertising-payment-nudge' ); ?></p>
	</div>
	<?php
}

function tvpn_register_log_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'Payment Reminder Log', 'tryvertising-payment-nudge' ),
		__( 'Payment Log', 'tryvertising-payment-nudge' ),
		'manage_woocommerce',
		'tvpn-log',
		'tvpn_log_page'
	);
}
add_action( 'admin_menu', 'tvpn_register_log_menu' );
