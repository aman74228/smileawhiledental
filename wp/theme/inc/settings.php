<?php
/**
 * wp-admin → Practice details. One screen for the facts used site-wide
 * (header, footer, contact page, schema, booking buttons, appointment emails).
 *
 * Stored in the `sw_practice` option as a sparse override: anything never saved
 * keeps the bundled default from data/site.json, so the front end is unchanged
 * until the client edits something.
 */
defined( 'ABSPATH' ) || exit;

const SW_PRACTICE_OPTION = 'sw_practice';

/** Current values: bundled defaults with saved overrides on top. */
function sw_practice_values() {
	$site = sw_data_file( 'site' );
	$o    = get_option( SW_PRACTICE_OPTION, [] );
	$o    = is_array( $o ) ? $o : [];
	$soc  = [];
	foreach ( $site['social'] as $s ) {
		$soc[ $s['icon'] ] = $s['url'];
	}
	$hours = [];
	foreach ( $site['hours']['days'] as $d ) {
		$hours[] = [
			'label'  => $d['label'],
			'days'   => $d['days'],
			'open'   => $d['open'] ?? '09:00',
			'close'  => $d['close'] ?? '17:00',
			'closed' => ! empty( $d['closed'] ),
		];
	}
	return array_replace( [
		'phone'          => $site['phone']['display'],
		'email'          => $site['email']['value'],
		'street'         => $site['address']['street'],
		'city'           => $site['address']['city'],
		'region'         => $site['address']['region'],
		'postalCode'     => $site['address']['postalCode'],
		'hours'          => $hours,
		'bookLabel'      => $site['booking']['label'],
		'bookShort'      => $site['booking']['shortLabel'],
		'doctorName'     => $site['doctor']['displayName'],
		'doctorCreds'    => $site['doctor']['credentials'],
		'social'         => $soc,
		'reviewsUrl'     => $site['reviewsLink']['url'],
		'reviewsLabel'   => $site['reviewsLink']['label'],
		'formTo'         => get_option( 'smileawhile_form_to', '' ),
	], $o );
}

/* ------------------------------------------------------------------ *
 * Front end: saved values → the site data shape the templates read.
 * ------------------------------------------------------------------ */
function sw_fmt_time( $hm ) {
	list( $h, $m ) = array_map( 'intval', explode( ':', $hm . ':0' ) );
	return sprintf( '%d:%02d %s', ( $h % 12 ) ?: 12, $m, $h < 12 ? 'am' : 'pm' );
}

add_filter( 'sw_site', function ( $site ) {
	$o = get_option( SW_PRACTICE_OPTION, [] );
	if ( ! is_array( $o ) || ! $o ) {
		return $site;                       // never saved: bundled defaults, untouched
	}
	$has = function ( $k ) use ( $o ) {
		return array_key_exists( $k, $o );
	};

	if ( $has( 'phone' ) ) {
		$digits = preg_replace( '/\D/', '', $o['phone'] );
		$e164   = 10 === strlen( $digits ) ? '+1' . $digits : '+' . $digits;
		$site['phone'] = [
			'display'       => $o['phone'],
			'international' => 10 === strlen( $digits ) ? '+1 ' . $o['phone'] : $o['phone'],
			'tel'           => $e164,
		];
	}
	if ( $has( 'email' ) ) {
		$site['email'] = [ 'value' => $o['email'] ];
	}
	if ( $has( 'street' ) ) {
		$a    = [ 'street' => $o['street'], 'city' => $o['city'], 'region' => $o['region'], 'postalCode' => $o['postalCode'], 'country' => 'US' ];
		$line = sprintf( '%s, %s, %s %s', $a['street'], $a['city'], $a['region'], $a['postalCode'] );
		$a['singleLine'] = $line;
		$site['address'] = $a;
		$q = str_replace( ' ', '+', $line );
		$site['map'] = [
			'query'      => $line,
			'embed'      => 'https://www.google.com/maps?q=' . $q . '&output=embed',
			'directions' => 'https://www.google.com/maps/dir/?api=1&destination=' . $q,
		];
	}
	if ( $has( 'hours' ) ) {
		$days = [];
		$sum  = [];
		foreach ( $o['hours'] as $r ) {
			$d = [ 'label' => $r['label'], 'days' => array_map( 'intval', $r['days'] ) ];
			if ( $r['closed'] ) {
				$d['closed']  = true;
				$d['display'] = 'Closed';
			} else {
				$d['open']    = $r['open'];
				$d['close']   = $r['close'];
				$d['display'] = sw_fmt_time( $r['open'] ) . ' – ' . sw_fmt_time( $r['close'] );
			}
			$days[] = $d;
			$sum[]  = $d['label'] . ' ' . $d['display'];
		}
		$site['hours'] = [ 'summary' => implode( ' · ', $sum ), 'days' => $days ];
	}
	if ( $has( 'bookLabel' ) ) {
		$site['booking'] = [ 'label' => $o['bookLabel'], 'shortLabel' => $o['bookShort'] ];
	}
	if ( $has( 'doctorName' ) ) {
		$site['doctor'] = [
			'displayName' => $o['doctorName'],
			'credentials' => $o['doctorCreds'],
			'fullTitle'   => $o['doctorName'] . ( $o['doctorCreds'] ? ', ' . $o['doctorCreds'] : '' ),
		];
	}
	if ( $has( 'social' ) ) {
		$out = [];
		foreach ( $site['social'] as $s ) {
			if ( ! empty( $o['social'][ $s['icon'] ] ) ) {
				$out[] = [ 'name' => $s['name'], 'url' => $o['social'][ $s['icon'] ], 'icon' => $s['icon'] ];
			}
		}
		$site['social'] = $out;
	}
	if ( $has( 'reviewsUrl' ) ) {
		$site['reviewsLink'] = [ 'url' => $o['reviewsUrl'], 'label' => $o['reviewsLabel'] ];
	}
	return $site;
}, 10 );

/* ------------------------------------------------------------------ *
 * Admin screen
 * ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_menu_page( 'Practice details', 'Practice details', 'manage_options', 'sw-practice', 'sw_practice_page', 'dashicons-building', 3 );
} );

add_action( 'admin_post_sw_practice_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'sw_practice' );
	$p   = wp_unslash( $_POST );
	$cur = sw_practice_values();
	$t   = function ( $k, $max = 120 ) use ( $p, $cur ) {
		$v = isset( $p[ $k ] ) ? sanitize_text_field( $p[ $k ] ) : $cur[ $k ];
		return mb_substr( $v, 0, $max );
	};
	$err = [];
	$new = [
		'phone'        => $t( 'phone', 30 ),
		'email'        => sanitize_email( $p['email'] ?? '' ),
		'street'       => $t( 'street', 80 ),
		'city'         => $t( 'city', 40 ),
		'region'       => strtoupper( $t( 'region', 2 ) ),
		'postalCode'   => $t( 'postalCode', 10 ),
		'bookLabel'    => $t( 'bookLabel', 30 ),
		'bookShort'    => $t( 'bookShort', 14 ),
		'doctorName'   => $t( 'doctorName', 40 ),
		'doctorCreds'  => $t( 'doctorCreds', 12 ),
		'reviewsUrl'   => esc_url_raw( $p['reviewsUrl'] ?? '' ),
		'reviewsLabel' => $t( 'reviewsLabel', 40 ),
		'social'       => [],
		'hours'        => [],
	];
	if ( strlen( preg_replace( '/\D/', '', $new['phone'] ) ) < 10 ) {
		$err[] = 'Phone number needs at least 10 digits.';
	}
	if ( ! is_email( $new['email'] ) ) {
		$err[] = 'Email address is not valid.';
	}
	foreach ( [ 'facebook', 'instagram', 'google' ] as $k ) {
		$new['social'][ $k ] = esc_url_raw( $p['social'][ $k ] ?? '' );
	}
	foreach ( (array) ( $p['hours'] ?? [] ) as $r ) {
		$label = mb_substr( sanitize_text_field( $r['label'] ?? '' ), 0, 14 );
		if ( '' === $label ) {
			continue;                         // an empty label removes the row
		}
		$tm = function ( $v, $d ) {
			return preg_match( '/^\d{2}:\d{2}$/', (string) $v ) ? $v : $d;
		};
		$new['hours'][] = [
			'label'  => $label,
			'days'   => array_values( array_intersect( array_map( 'intval', (array) ( $r['days'] ?? [] ) ), range( 0, 6 ) ) ),
			'open'   => $tm( $r['open'] ?? '', '09:00' ),
			'close'  => $tm( $r['close'] ?? '', '17:00' ),
			'closed' => ! empty( $r['closed'] ),
		];
	}
	if ( ! $new['hours'] ) {
		$err[] = 'Add at least one row of opening hours.';
	}
	$to = sanitize_email( $p['formTo'] ?? '' );
	if ( $err ) {
		set_transient( 'sw_practice_err', $err, 60 );
	} else {
		update_option( SW_PRACTICE_OPTION, $new, true );
		update_option( 'smileawhile_form_to', $to );
		do_action( 'sw_content_changed' );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=sw-practice&' . ( $err ? 'error=1' : 'saved=1' ) ) );
	exit;
} );

function sw_practice_page() {
	$v    = sw_practice_values();
	$err  = get_transient( 'sw_practice_err' );
	delete_transient( 'sw_practice_err' );
	$f    = function ( $name, $label, $max, $help = '', $type = 'text', $val = null ) use ( $v ) {
		$val = null === $val ? $v[ $name ] : $val;
		printf(
			'<tr><th scope="row"><label for="sw-%1$s">%2$s</label></th><td><input type="%5$s" id="sw-%1$s" name="%1$s" value="%3$s" maxlength="%4$d" class="regular-text" data-sw-count>%6$s</td></tr>',
			esc_attr( $name ), esc_html( $label ), esc_attr( $val ), (int) $max, esc_attr( $type ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	};
	$days = [ 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun' ];
	?>
	<div class="wrap sw-practice">
		<h1>Practice details</h1>
		<p>These details appear across the whole website: header, footer, contact page, booking buttons and Google's business info. Change them here once and every page updates.</p>
		<?php if ( isset( $_GET['saved'] ) && ! $err ) : ?><div class="notice notice-success is-dismissible"><p>Saved. The website is updated.</p></div><?php endif; ?>
		<?php if ( $err ) : ?><div class="notice notice-error"><p><?php echo esc_html( implode( ' ', $err ) ); ?> Nothing was saved.</p></div><?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sw_practice_save">
			<?php wp_nonce_field( 'sw_practice' ); ?>

			<h2>Contact</h2>
			<table class="form-table" role="presentation">
				<?php
				$f( 'phone', 'Phone number', 30, 'As patients should see it, e.g. (215) 355-4242. Tap-to-call links are created from it.', 'tel' );
				$f( 'email', 'Email address', 80, '', 'email' );
				$f( 'street', 'Street', 80 );
				$f( 'city', 'City', 40 );
				$f( 'region', 'State', 2, 'Two letters, e.g. PA' );
				$f( 'postalCode', 'ZIP code', 10 );
				?>
				<tr><th scope="row">Map</th><td><p class="description">The map, directions link and Google search links are created from the address automatically.</p></td></tr>
			</table>

			<h2>Opening hours</h2>
			<p class="description">One row per group of days with the same hours, in the order they should appear. Clear a row's label to remove it.</p>
			<table class="widefat striped sw-hours" style="max-width:900px">
				<thead><tr><th>Label shown</th><th>Days</th><th>Opens</th><th>Closes</th><th>Closed</th></tr></thead>
				<tbody>
				<?php
				$rows = $v['hours'];
				while ( count( $rows ) < 5 ) {
					$rows[] = [ 'label' => '', 'days' => [], 'open' => '09:00', 'close' => '17:00', 'closed' => false ];
				}
				foreach ( $rows as $i => $r ) :
					?>
					<tr>
						<td><input type="text" name="hours[<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( $r['label'] ); ?>" maxlength="14" placeholder="e.g. Mon–Thu" style="width:9em"></td>
						<td><?php foreach ( $days as $n => $dn ) : ?>
							<label style="margin-right:.6em"><input type="checkbox" name="hours[<?php echo (int) $i; ?>][days][]" value="<?php echo (int) $n; ?>" <?php checked( in_array( $n, $r['days'], true ) ); ?>> <?php echo esc_html( $dn ); ?></label>
						<?php endforeach; ?></td>
						<td><input type="time" name="hours[<?php echo (int) $i; ?>][open]" value="<?php echo esc_attr( $r['open'] ); ?>"></td>
						<td><input type="time" name="hours[<?php echo (int) $i; ?>][close]" value="<?php echo esc_attr( $r['close'] ); ?>"></td>
						<td><input type="checkbox" name="hours[<?php echo (int) $i; ?>][closed]" value="1" <?php checked( $r['closed'] ); ?> aria-label="Closed"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">The "Open now / Closed now" badge uses the ticked days and times.</p>

			<h2>Booking buttons</h2>
			<table class="form-table" role="presentation">
				<?php
				$f( 'bookLabel', 'Button text', 30, 'Used on large buttons, e.g. "Book an appointment".' );
				$f( 'bookShort', 'Short button text', 14, 'Used where space is tight, e.g. "Book Now".' );
				$f( 'formTo', 'Send appointment requests to', 80, 'Email address that receives the website\'s appointment form. Leave empty to use the WordPress admin email.', 'email' );
				?>
			</table>

			<h2>Doctor</h2>
			<table class="form-table" role="presentation">
				<?php
				$f( 'doctorName', 'Name as shown', 40, 'e.g. Dr. Patel' );
				$f( 'doctorCreds', 'Credentials', 12, 'e.g. DMD or DDS' );
				?>
			</table>

			<h2>Reviews &amp; social</h2>
			<table class="form-table" role="presentation">
				<?php
				$f( 'reviewsUrl', 'Google reviews link', 500, 'Your Google Business Profile reviews page.', 'url' );
				$f( 'reviewsLabel', 'Link text', 40 );
				$f( 'social[facebook]', 'Facebook page', 500, 'Leave empty to hide the icon.', 'url', $v['social']['facebook'] ?? '' );
				$f( 'social[instagram]', 'Instagram profile', 500, '', 'url', $v['social']['instagram'] ?? '' );
				$f( 'social[google]', 'Google Maps listing', 500, '', 'url', $v['social']['google'] ?? '' );
				?>
			</table>

			<?php submit_button( 'Save practice details' ); ?>
		</form>
	</div>
	<style>.sw-practice .sw-count{margin-left:.5em;color:#646970;font-size:12px}.sw-practice .sw-count.is-near{color:#b32d2e}</style>
	<script>
	document.querySelectorAll('.sw-practice [data-sw-count]').forEach(function (el) {
		var c = document.createElement('span'); c.className = 'sw-count'; el.after(c);
		var u = function () { var n = el.value.length, m = el.maxLength; c.textContent = n + ' / ' + m; c.classList.toggle('is-near', n > m * 0.9); };
		el.addEventListener('input', u); u();
	});
	</script>
	<?php
}
