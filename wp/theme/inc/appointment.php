<?php
/**
 * Appointment form handler. The form posts here (site.form.endpoint is set to this route below).
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'sw_site', function ( $site ) {
	$site['form']['endpoint'] = rest_url( 'smileawhile/v1/appointment' );
	return $site;
}, 20 );

/* ------------------------------------------------------------------ *
 * Appointment form → email (POST /wp-json/smileawhile/v1/appointment)
 * Recipient: Settings → General → Administration Email Address, or the
 * "smileawhile_form_to" option if set.
 * ------------------------------------------------------------------ */
add_action( 'rest_api_init', function () {
	register_rest_route( 'smileawhile/v1', '/appointment', [
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'smileawhile_appointment',
	] );
} );

function smileawhile_appointment( WP_REST_Request $req ) {
	$p = $req->get_body_params();
	if ( ! empty( $p['website'] ) ) {                       // honeypot: pretend success
		return new WP_REST_Response( [ 'ok' => true ], 200 );
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'sw_form_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 5 ) {                                         // 5 requests / 10 minutes per IP
		return new WP_REST_Response( [ 'ok' => false, 'error' => 'rate_limited' ], 429 );
	}
	set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );

	$f = [
		'Name'           => sanitize_text_field( $p['full_name'] ?? '' ),
		'Phone'          => sanitize_text_field( $p['phone'] ?? '' ),
		'Email'          => sanitize_email( $p['email'] ?? '' ),
		'Patient type'   => sanitize_text_field( $p['patient_type'] ?? '' ),
		'Reason'         => sanitize_text_field( $p['reason'] ?? '' ),
		'Preferred day'  => sanitize_text_field( $p['preferred_day'] ?? '' ),
		'Preferred time' => sanitize_text_field( $p['preferred_time'] ?? '' ),
		'Message'        => sanitize_textarea_field( $p['message'] ?? '' ),
	];
	if ( '' === $f['Name'] || '' === $f['Phone'] || ! is_email( $f['Email'] ) ) {
		return new WP_REST_Response( [ 'ok' => false, 'error' => 'invalid' ], 400 );
	}

	$to   = get_option( 'smileawhile_form_to' ) ?: get_option( 'admin_email' );
	$body = '';
	foreach ( $f as $label => $value ) {
		$body .= $label . ': ' . ( '' === $value ? '-' : $value ) . "\n";
	}
	$body .= "\nSent from " . home_url( '/' ) . ' on ' . wp_date( 'D j M Y, g:i a' ) . "\n";
	$sent = wp_mail(
		$to,
		'Appointment request: ' . $f['Name'],
		$body,
		[ 'Reply-To: ' . $f['Name'] . ' <' . $f['Email'] . '>' ]
	);
	if ( ! $sent ) {
		return new WP_REST_Response( [ 'ok' => false, 'error' => 'mail_failed' ], 500 );
	}
	return new WP_REST_Response( [ 'ok' => true ], 200 );
}
