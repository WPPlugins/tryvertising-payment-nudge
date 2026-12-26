<?php
/**
 * Settings: enable switch, schedule (first reminder day, interval,
 * max reminders), manual gateway list, email template, test email.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvpn_default_subject() {
	// The {order_number} placeholder is replaced at send time.
	return __( 'Payment reminder for order {order_number}', 'tryvertising-payment-nudge' );
}

function tvpn_default_body() {
	return __(
		"Hi {customer_name},\n\nOur records show that payment for order {order_number} placed on {order_date} is still outstanding.\n\nOrder total: {order_total}\nPayment method: {payment_method}\n\nYou can complete payment here: {payment_link}\n\nIf you have already paid, please contact us so we can update your order.\n",
		'tryvertising-payment-nudge'
	);
}

function tvpn_get_settings() {
	$defaults = array(
		'enabled'          => 'yes',
		'first_days'       => 3,
		'interval_days'    => 7,
		'max_reminders'    => 3,
		'gateways'         => 'bacs, cheque, cod',
		'email_subject'    => tvpn_default_subject(),
		'email_body'       => tvpn_default_body(),
	);
	$saved = get_option( 'tvpn_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( $defaults, $saved );
}

/**
 * The configured manual/offline gateway ids, as a clean list.
 *
 * @return string[]
 */
function tvpn_gateway_list() {
	$s    = tvpn_get_settings();
	$list = array();
	foreach ( explode( ',', (string) $s['gateways'] ) as $id ) {
		$id = sanitize_key( trim( $id ) );
		if ( '' !== $id ) {
			$list[] = $id;
		}
	}
	return $list;
}

function tvpn_settings_init() {
	add_settings_section( 'tvpn_main', null, '__return_null', 'tvpn-settings' );
	add_settings_field(
		'tvpn_enabled',
		__( 'Enable payment reminders', 'tryvertising-payment-nudge' ),
		'tvpn_render_checkbox_field',
		'tvpn-settings',
		'tvpn_main',
		array(
			'key'   => 'enabled',
			'label' => __( 'Send payment reminders for unpaid manual-payment orders. Turning reminders off does not disable Pro auto-cancel: the daily scan still runs so unpaid orders can be auto-cancelled.', 'tryvertising-payment-nudge' ),
		)
	);
	add_settings_field(
		'tvpn_first_days',
		__( 'Days before first reminder', 'tryvertising-payment-nudge' ),
		'tvpn_render_number_field',
		'tvpn-settings',
		'tvpn_main',
		array(
			'key'         => 'first_days',
			'description' => __( 'How old an unpaid order must be before the first reminder is sent.', 'tryvertising-payment-nudge' ),
		)
	);
	add_settings_field(
		'tvpn_interval_days',
		__( 'Reminder interval (days)', 'tryvertising-payment-nudge' ),
		'tvpn_render_number_field',
		'tvpn-settings',
		'tvpn_main',
		array(
			'key'         => 'interval_days',
			'description' => __( 'Minimum days between reminders for the same order.', 'tryvertising-payment-nudge' ),
		)
	);
	add_settings_field(
		'tvpn_max_reminders',
		__( 'Max reminders per order', 'tryvertising-payment-nudge' ),
		'tvpn_render_number_field',
		'tvpn-settings',
		'tvpn_main',
		array(
			'key'         => 'max_reminders',
			'description' => __( 'The reminder schedule stops once this many reminders have been sent for an order.', 'tryvertising-payment-nudge' ),
		)
	);
	add_settings_field(
		'tvpn_gateways',
		__( 'Manual payment gateways', 'tryvertising-payment-nudge' ),
		'tvpn_render_text_field',
		'tvpn-settings',
		'tvpn_main',
		array(
			'key'         => 'gateways',
			'description' => __( 'Comma-separated payment method ids to remind for. Defaults cover bank transfer (bacs), cheque and cash on delivery (cod). Orders paid through an online gateway are never reminded.', 'tryvertising-payment-nudge' ),
		)
	);
	add_settings_field(
		'tvpn_email_subject',
		__( 'Reminder email subject', 'tryvertising-payment-nudge' ),
		'tvpn_render_text_field',
		'tvpn-settings',
		'tvpn_main',
		array( 'key' => 'email_subject' )
	);
	add_settings_field(
		'tvpn_email_body',
		__( 'Reminder email body', 'tryvertising-payment-nudge' ),
		'tvpn_render_textarea_field',
		'tvpn-settings',
		'tvpn_main',
		array(
			'key'         => 'email_body',
			'description' => __( 'Placeholders: {order_number} {order_total} {customer_name} {payment_method} {order_date} {payment_link}', 'tryvertising-payment-nudge' ),
		)
	);
	register_setting( 'tvpn_settings_group', 'tvpn_settings', 'tvpn_sanitize_settings' );
}
add_action( 'admin_init', 'tvpn_settings_init' );

function tvpn_sanitize_settings( $input ) {
	$out = array();
	$out['enabled']       = ( isset( $input['enabled'] ) && 'yes' === $input['enabled'] ) ? 'yes' : 'no';
	$out['first_days']    = isset( $input['first_days'] ) ? max( 0, absint( $input['first_days'] ) ) : 3;
	$out['interval_days'] = isset( $input['interval_days'] ) ? max( 1, absint( $input['interval_days'] ) ) : 7;
	$out['max_reminders'] = isset( $input['max_reminders'] ) ? max( 1, absint( $input['max_reminders'] ) ) : 3;
	$gateways = array();
	if ( isset( $input['gateways'] ) ) {
		foreach ( explode( ',', sanitize_text_field( wp_unslash( $input['gateways'] ) ) ) as $id ) {
			$id = sanitize_key( trim( $id ) );
			if ( '' !== $id ) {
				$gateways[] = $id;
			}
		}
	}
	$out['gateways']      = implode( ', ', $gateways );
	$out['email_subject'] = isset( $input['email_subject'] ) ? sanitize_text_field( wp_unslash( $input['email_subject'] ) ) : '';
	if ( '' === $out['email_subject'] ) {
		$out['email_subject'] = tvpn_default_subject();
	}
	$out['email_body'] = isset( $input['email_body'] ) ? sanitize_textarea_field( wp_unslash( $input['email_body'] ) ) : '';
	if ( '' === $out['email_body'] ) {
		$out['email_body'] = tvpn_default_body();
	}
	return $out;
}

function tvpn_render_checkbox_field( $args ) {
	$s = tvpn_get_settings();
	printf(
		'<label><input type="checkbox" name="tvpn_settings[%s]" value="yes" %s> %s</label>',
		esc_attr( $args['key'] ),
		checked( 'yes', $s[ $args['key'] ], false ),
		esc_html( $args['label'] )
	);
}

function tvpn_render_number_field( $args ) {
	$s = tvpn_get_settings();
	printf(
		'<input type="number" min="0" name="tvpn_settings[%s]" value="%d">',
		esc_attr( $args['key'] ),
		absint( $s[ $args['key'] ] )
	);
	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
	}
}

function tvpn_render_text_field( $args ) {
	$s = tvpn_get_settings();
	printf(
		'<input type="text" class="regular-text" name="tvpn_settings[%s]" value="%s">',
		esc_attr( $args['key'] ),
		esc_attr( $s[ $args['key'] ] )
	);
	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
	}
}

function tvpn_render_textarea_field( $args ) {
	$s = tvpn_get_settings();
	printf(
		'<textarea class="large-text" rows="10" name="tvpn_settings[%s]">%s</textarea>',
		esc_attr( $args['key'] ),
		esc_textarea( $s[ $args['key'] ] )
	);
	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
	}
}

function tvpn_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	if ( isset( $_POST['tvpn_test_email'] ) && check_admin_referer( 'tvpn_test_email' ) ) {
		$sent = tvpn_send_test_email();
		if ( $sent ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Test payment reminder email sent to the site admin email.', 'tryvertising-payment-nudge' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Test payment reminder email could not be sent. Check the mail setup on this site.', 'tryvertising-payment-nudge' ) . '</p></div>';
		}
	}
	if ( isset( $_POST['tvpn_run_now'] ) && check_admin_referer( 'tvpn_run_now' ) ) {
		$n = tvpn_run_daily_check();
		/* translators: %d: number of reminders sent */
		echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Daily scan run: %d reminder(s) sent.', 'tryvertising-payment-nudge' ), $n ) ) . '</p></div>';
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tryvertising Payment Nudge', 'tryvertising-payment-nudge' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'tvpn_settings_group' ); ?>
			<?php do_settings_sections( 'tvpn-settings' ); ?>
			<?php submit_button(); ?>
		</form>
		<hr>
		<form method="post">
			<?php wp_nonce_field( 'tvpn_test_email' ); ?>
			<?php submit_button( __( 'Send test email', 'tryvertising-payment-nudge' ), 'secondary', 'tvpn_test_email' ); ?>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'tvpn_run_now' ); ?>
			<?php submit_button( __( 'Run daily scan now', 'tryvertising-payment-nudge' ), 'secondary', 'tvpn_run_now' ); ?>
		</form>
		<p class="description"><?php esc_html_e( 'Reminder emails are plain text with a link to the order payment page. Delivery depends on the mail setup on this site; on a local test site with no mail transport, wp_mail will fail and the reminder is logged as failed, not sent.', 'tryvertising-payment-nudge' ); ?></p>
	</div>
	<?php
}

function tvpn_register_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'Tryvertising Payment Nudge', 'tryvertising-payment-nudge' ),
		__( 'Tryvertising Payment Nudge', 'tryvertising-payment-nudge' ),
		'manage_woocommerce',
		'tvpn-settings',
		'tvpn_settings_page'
	);
}
add_action( 'admin_menu', 'tvpn_register_menu' );
