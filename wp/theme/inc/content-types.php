<?php
/**
 * wp-admin lists for repeatable content:
 *   Reviews  (sw_review)  → reviews.items / reviews.categories (Review categories taxonomy)
 *   Team     (sw_team)    → team.members, plus Team → Doctor profile → team.doctor
 * Seeded once from data/reviews.json and data/team.json, so the site looks the same on day one.
 * Images: Media Library + a "Focus point" field (object-position) on every image.
 */
defined( 'ABSPATH' ) || exit;

const SW_HOME_REVIEWS = 3;   // homepage review grid has three cells

/* ------------------------------------------------------------------ *
 * Registration
 * ------------------------------------------------------------------ */
add_action( 'init', function () {
	register_post_type( 'sw_review', [
		'labels'       => [
			'name' => 'Reviews', 'singular_name' => 'Review', 'add_new_item' => 'Add review',
			'edit_item' => 'Edit review', 'all_items' => 'All reviews', 'search_items' => 'Search reviews',
		],
		'public'       => false,
		'show_ui'      => true,
		'menu_icon'    => 'dashicons-star-filled',
		'menu_position' => 4,
		'supports'     => [ 'title', 'page-attributes' ],
		'hierarchical' => false,
	] );
	register_taxonomy( 'sw_review_cat', 'sw_review', [
		'labels'            => [ 'name' => 'Review categories', 'singular_name' => 'Review category', 'add_new_item' => 'Add category' ],
		'public'            => false,
		'show_ui'           => true,
		'show_admin_column' => true,
		'hierarchical'      => true,       // checkbox UI in the editor
		'meta_box_cb'       => false,      // our own single-choice dropdown instead
	] );
	register_post_type( 'sw_team', [
		'labels'       => [
			'name' => 'Team', 'singular_name' => 'Team member', 'add_new_item' => 'Add team member',
			'edit_item' => 'Edit team member', 'all_items' => 'Team members', 'featured_image' => 'Photo',
			'set_featured_image' => 'Set photo', 'remove_featured_image' => 'Remove photo',
		],
		'public'       => false,
		'show_ui'      => true,
		'menu_icon'    => 'dashicons-groups',
		'menu_position' => 5,
		'supports'     => [ 'title', 'thumbnail', 'page-attributes' ],
	] );
} );

// Simple forms for these lists, not the block editor.
add_filter( 'use_block_editor_for_post_type', function ( $use, $type ) {
	return in_array( $type, [ 'sw_review', 'sw_team' ], true ) ? false : $use;
}, 10, 2 );

add_filter( 'enter_title_here', function ( $t, $post ) {
	if ( 'sw_review' === $post->post_type ) {
		return 'Patient name as shown, e.g. Rachel M.';
	}
	if ( 'sw_team' === $post->post_type ) {
		return 'First name, e.g. Linda';
	}
	return $t;
}, 10, 2 );

/* ------------------------------------------------------------------ *
 * Seeding (once) from the bundled JSON
 * ------------------------------------------------------------------ */
add_action( 'admin_init', function () {
	if ( get_option( 'sw_seeded_lists' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	update_option( 'sw_seeded_lists', 1 );     // first, so a failure can never seed twice

	$r = sw_data_file( 'reviews' );
	foreach ( $r['categories'] as $i => $cat ) {
		if ( ! term_exists( $cat, 'sw_review_cat' ) ) {
			$t = wp_insert_term( $cat, 'sw_review_cat' );
			if ( ! is_wp_error( $t ) ) {
				update_term_meta( $t['term_id'], 'sw_order', $i );
			}
		}
	}
	foreach ( $r['items'] as $i => $it ) {
		$id = wp_insert_post( [
			'post_type' => 'sw_review', 'post_status' => 'publish', 'post_title' => $it['name'], 'menu_order' => $i,
			'meta_input' => [
				'sw_text'     => $it['text'],
				'sw_rating'   => (int) $it['rating'],
				'sw_featured' => empty( $it['featured'] ) ? 0 : 1,
				'sw_home'     => empty( $it['home'] ) ? 0 : 1,
			],
		] );
		if ( $id ) {
			wp_set_object_terms( $id, $it['category'], 'sw_review_cat' );
		}
	}

	$t = sw_data_file( 'team' );
	foreach ( $t['members'] as $i => $m ) {
		wp_insert_post( [
			'post_type' => 'sw_team', 'post_status' => 'publish', 'post_title' => $m['name'], 'menu_order' => $i,
			'meta_input' => [
				'sw_role'          => $m['role'],
				'sw_bio'           => $m['bio'],
				'sw_icon'          => $m['icon'],
				'sw_photo_default' => $m['photo'],   // bundled photo until one is set in WordPress
			],
		] );
	}
} );

/* ------------------------------------------------------------------ *
 * Front end: posts → the data shape the templates read
 * ------------------------------------------------------------------ */
function sw_review_categories() {
	$terms = get_terms( [ 'taxonomy' => 'sw_review_cat', 'hide_empty' => false ] );
	if ( is_wp_error( $terms ) ) {
		return [];
	}
	usort( $terms, function ( $a, $b ) {
		return [ (int) get_term_meta( $a->term_id, 'sw_order', true ), $a->term_id ] <=> [ (int) get_term_meta( $b->term_id, 'sw_order', true ), $b->term_id ];
	} );
	return $terms;
}

add_filter( 'sw_reviews', function ( $data ) {
	if ( ! get_option( 'sw_seeded_lists' ) ) {
		return $data;
	}
	$posts = get_posts( [ 'post_type' => 'sw_review', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => [ 'menu_order' => 'ASC', 'date' => 'ASC' ] ] );
	$items = [];
	$feat  = false;
	$home  = 0;
	foreach ( $posts as $p ) {
		$cat  = wp_get_object_terms( $p->ID, 'sw_review_cat', [ 'fields' => 'names' ] );
		$item = [
			'name'     => get_the_title( $p ),
			'category' => is_wp_error( $cat ) || ! $cat ? '' : $cat[0],
			'rating'   => max( 1, min( 5, (int) get_post_meta( $p->ID, 'sw_rating', true ) ?: 5 ) ),
			'text'     => (string) get_post_meta( $p->ID, 'sw_text', true ),
		];
		if ( ! $feat && get_post_meta( $p->ID, 'sw_featured', true ) ) {
			$item['featured'] = true;          // only one large quote on the homepage
			$feat             = true;
		}
		if ( $home < SW_HOME_REVIEWS && get_post_meta( $p->ID, 'sw_home', true ) ) {
			$item['home'] = true;              // homepage grid has three cells
			$home++;
		}
		$items[] = $item;
	}
	$cats = [];
	foreach ( sw_review_categories() as $t ) {
		$cats[] = $t->name;
	}
	return [ 'categories' => $cats, 'items' => $items ];
} );

add_filter( 'sw_team', function ( $data ) {
	$doc = get_option( 'sw_doctor' );
	if ( is_array( $doc ) ) {
		$data['doctor'] = array_merge( $data['doctor'], $doc );
	}
	$p = get_option( 'sw_practice' );
	if ( is_array( $p ) && ! empty( $p['doctorName'] ) ) {   // one name, set on Practice details
		$data['doctor']['name']  = $p['doctorName'];
		$data['doctor']['title'] = $p['doctorName'] . ( $p['doctorCreds'] ? ', ' . $p['doctorCreds'] : '' );
	}
	if ( ! get_option( 'sw_seeded_lists' ) ) {
		return $data;
	}
	$members = [];
	foreach ( get_posts( [ 'post_type' => 'sw_team', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => [ 'menu_order' => 'ASC', 'date' => 'ASC' ] ] ) as $m ) {
		$thumb     = get_post_thumbnail_id( $m );
		$members[] = [
			'name'  => get_the_title( $m ),
			'role'  => (string) get_post_meta( $m->ID, 'sw_role', true ),
			'photo' => $thumb ? 'media:' . $thumb : (string) get_post_meta( $m->ID, 'sw_photo_default', true ),
			'icon'  => (string) get_post_meta( $m->ID, 'sw_icon', true ) ?: 'gi-general',
			'bio'   => (string) get_post_meta( $m->ID, 'sw_bio', true ),
		];
	}
	$data['members'] = $members;
	return $data;
} );

/* ------------------------------------------------------------------ *
 * Edit screens
 * ------------------------------------------------------------------ */
function sw_counter_script() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	?>
	<style>.sw-count{display:block;margin-top:4px;color:#646970;font-size:12px}.sw-count.is-near{color:#b32d2e}.sw-field{margin:0 0 16px}.sw-field label{display:block;font-weight:600;margin-bottom:4px}</style>
	<script>
	window.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-sw-count]').forEach(function (el) {
			var c = document.createElement('span'); c.className = 'sw-count'; el.after(c);
			var u = function () { var n = el.value.length, m = el.maxLength; c.textContent = n + ' / ' + m + ' characters'; c.classList.toggle('is-near', n > m * 0.9); };
			el.addEventListener('input', u); u();
		});
	});
	</script>
	<?php
}

add_action( 'add_meta_boxes', function () {
	add_meta_box( 'sw_review_box', 'Review', 'sw_review_box', 'sw_review', 'normal', 'high' );
	add_meta_box( 'sw_team_box', 'Details', 'sw_team_box', 'sw_team', 'normal', 'high' );
} );

function sw_review_box( $post ) {
	wp_nonce_field( 'sw_meta', 'sw_meta_nonce' );
	$text   = get_post_meta( $post->ID, 'sw_text', true );
	$rating = (int) get_post_meta( $post->ID, 'sw_rating', true ) ?: 5;
	$cur    = wp_get_object_terms( $post->ID, 'sw_review_cat', [ 'fields' => 'ids' ] );
	$cur    = is_wp_error( $cur ) || ! $cur ? 0 : $cur[0];
	sw_counter_script();
	?>
	<p class="sw-field"><label for="sw_text">Review text</label>
		<textarea id="sw_text" name="sw_text" rows="5" maxlength="420" class="large-text" data-sw-count required><?php echo esc_textarea( $text ); ?></textarea>
		<span class="description">Copy the patient's words exactly (with their permission). Around 150–300 characters reads best.</span></p>
	<p class="sw-field"><label for="sw_cat">Treatment category</label>
		<select id="sw_cat" name="sw_cat">
			<?php foreach ( sw_review_categories() as $t ) : ?>
				<option value="<?php echo (int) $t->term_id; ?>" <?php selected( $cur, $t->term_id ); ?>><?php echo esc_html( $t->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<span class="description">Used by the filter on the Testimonials page. Manage the list under Reviews → Review categories.</span></p>
	<p class="sw-field"><label for="sw_rating">Star rating</label>
		<select id="sw_rating" name="sw_rating"><?php for ( $i = 5; $i >= 1; $i-- ) : ?><option value="<?php echo $i; ?>" <?php selected( $rating, $i ); ?>><?php echo $i; ?> stars</option><?php endfor; ?></select></p>
	<p class="sw-field"><label><input type="checkbox" name="sw_featured" value="1" <?php checked( get_post_meta( $post->ID, 'sw_featured', true ) ); ?>> Large quote on the homepage</label>
		<span class="description">Only one review is shown this way. If several are ticked, the first in the list wins.</span></p>
	<p class="sw-field"><label><input type="checkbox" name="sw_home" value="1" <?php checked( get_post_meta( $post->ID, 'sw_home', true ) ); ?>> Show in the homepage review cards</label>
		<span class="description">The homepage has room for <?php echo (int) SW_HOME_REVIEWS; ?> cards; the first <?php echo (int) SW_HOME_REVIEWS; ?> ticked reviews in the list are used. Every review appears on the Testimonials page.</span></p>
	<p class="description">Order: set <strong>Order</strong> in the box on the right (lower numbers first).</p>
	<?php
}

function sw_team_icons() {
	return [ 'gi-general' => 'General', 'gi-periodontal' => 'Gums', 'gi-implants' => 'Implants', 'gi-cosmetic' => 'Cosmetic', 'gi-emergency' => 'Emergency', 'gi-orthodontics' => 'Orthodontics' ];
}

function sw_team_box( $post ) {
	wp_nonce_field( 'sw_meta', 'sw_meta_nonce' );
	sw_counter_script();
	$icon = get_post_meta( $post->ID, 'sw_icon', true ) ?: 'gi-general';
	?>
	<p class="sw-field"><label for="sw_role">Role</label>
		<input id="sw_role" name="sw_role" type="text" maxlength="32" class="regular-text" value="<?php echo esc_attr( get_post_meta( $post->ID, 'sw_role', true ) ); ?>" data-sw-count required></p>
	<p class="sw-field"><label for="sw_bio">Short bio</label>
		<textarea id="sw_bio" name="sw_bio" rows="3" maxlength="160" class="large-text" data-sw-count><?php echo esc_textarea( get_post_meta( $post->ID, 'sw_bio', true ) ); ?></textarea>
		<span class="description">One or two sentences.</span></p>
	<p class="sw-field"><label for="sw_icon">Placeholder icon</label>
		<select id="sw_icon" name="sw_icon"><?php foreach ( sw_team_icons() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $icon, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select>
		<span class="description">Shown only while there is no photo.</span></p>
	<p class="description">Photo: use <strong>Photo</strong> on the right. It is shown as a 4:5 portrait; set the photo's <strong>Focus point</strong> in the Media Library so faces are not cut off.</p>
	<?php
}

add_action( 'save_post', function ( $id, $post ) {
	if ( ! in_array( $post->post_type, [ 'sw_review', 'sw_team' ], true ) ) {
		return;
	}
	if ( wp_is_post_revision( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( isset( $_POST['sw_meta_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['sw_meta_nonce'] ), 'sw_meta' ) && current_user_can( 'edit_post', $id ) ) {
		$p = wp_unslash( $_POST );
		if ( 'sw_review' === $post->post_type ) {
			update_post_meta( $id, 'sw_text', mb_substr( sanitize_textarea_field( $p['sw_text'] ?? '' ), 0, 420 ) );
			update_post_meta( $id, 'sw_rating', max( 1, min( 5, (int) ( $p['sw_rating'] ?? 5 ) ) ) );
			update_post_meta( $id, 'sw_featured', empty( $p['sw_featured'] ) ? 0 : 1 );
			update_post_meta( $id, 'sw_home', empty( $p['sw_home'] ) ? 0 : 1 );
			if ( ! empty( $p['sw_cat'] ) ) {
				wp_set_object_terms( $id, (int) $p['sw_cat'], 'sw_review_cat' );
			}
		} else {
			update_post_meta( $id, 'sw_role', mb_substr( sanitize_text_field( $p['sw_role'] ?? '' ), 0, 32 ) );
			update_post_meta( $id, 'sw_bio', mb_substr( sanitize_textarea_field( $p['sw_bio'] ?? '' ), 0, 160 ) );
			$icon = sanitize_key( $p['sw_icon'] ?? '' );
			update_post_meta( $id, 'sw_icon', isset( sw_team_icons()[ $icon ] ) ? $icon : 'gi-general' );
		}
	}
	do_action( 'sw_content_changed' );
}, 10, 2 );
add_action( 'deleted_post', function () { do_action( 'sw_content_changed' ); } );
add_action( 'trashed_post', function () { do_action( 'sw_content_changed' ); } );

// List columns
add_filter( 'manage_sw_review_posts_columns', function ( $c ) {
	return [ 'cb' => $c['cb'], 'title' => 'Patient', 'sw_text' => 'Review', 'taxonomy-sw_review_cat' => 'Category', 'sw_where' => 'Homepage', 'sw_order' => 'Order' ];
} );
add_action( 'manage_sw_review_posts_custom_column', function ( $col, $id ) {
	if ( 'sw_text' === $col ) {
		echo esc_html( wp_trim_words( get_post_meta( $id, 'sw_text', true ), 18 ) );
	} elseif ( 'sw_where' === $col ) {
		$w = [];
		if ( get_post_meta( $id, 'sw_featured', true ) ) {
			$w[] = 'Large quote';
		}
		if ( get_post_meta( $id, 'sw_home', true ) ) {
			$w[] = 'Card';
		}
		echo esc_html( $w ? implode( ', ', $w ) : '—' );
	} elseif ( 'sw_order' === $col ) {
		echo (int) get_post_field( 'menu_order', $id );
	}
}, 10, 2 );
add_filter( 'manage_sw_team_posts_columns', function ( $c ) {
	return [ 'cb' => $c['cb'], 'sw_photo' => 'Photo', 'title' => 'Name', 'sw_role' => 'Role', 'sw_order' => 'Order' ];
} );
add_action( 'manage_sw_team_posts_custom_column', function ( $col, $id ) {
	if ( 'sw_photo' === $col ) {
		echo get_the_post_thumbnail( $id, [ 48, 60 ] ) ?: '<span class="description">Bundled</span>';
	} elseif ( 'sw_role' === $col ) {
		echo esc_html( get_post_meta( $id, 'sw_role', true ) );
	} elseif ( 'sw_order' === $col ) {
		echo (int) get_post_field( 'menu_order', $id );
	}
}, 10, 2 );
// Lists sorted the way the site shows them.
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() && $q->is_main_query() && in_array( $q->get( 'post_type' ), [ 'sw_review', 'sw_team' ], true ) && ! $q->get( 'orderby' ) ) {
		$q->set( 'orderby', [ 'menu_order' => 'ASC', 'date' => 'ASC' ] );
	}
} );

/* ------------------------------------------------------------------ *
 * Team → Doctor profile
 * ------------------------------------------------------------------ */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=sw_team', 'Doctor profile', 'Doctor profile', 'manage_options', 'sw-doctor', 'sw_doctor_page' );
} );

add_action( 'admin_post_sw_doctor_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'sw_doctor' );
	$p     = wp_unslash( $_POST );
	$lines = function ( $v, $max ) {
		$out = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $v ) ) ) );
		return array_slice( array_map( function ( $l ) use ( $max ) {
			return mb_substr( sanitize_text_field( $l ), 0, $max );
		}, $out ), 0, 6 );
	};
	$paras = array_values( array_filter( array_map( 'trim', preg_split( '/\R\s*\R/', sanitize_textarea_field( $p['bio'] ?? '' ) ) ) ) );
	update_option( 'sw_doctor', [
		'lede'        => mb_substr( sanitize_textarea_field( $p['lede'] ?? '' ), 0, 260 ),
		'bio'         => array_slice( array_map( function ( $x ) {
			return mb_substr( preg_replace( '/\s+/', ' ', $x ), 0, 420 );
		}, $paras ), 0, 3 ),
		'credentials' => $lines( $p['credentials'] ?? '', 70 ),
	] );
	do_action( 'sw_content_changed' );
	wp_safe_redirect( admin_url( 'edit.php?post_type=sw_team&page=sw-doctor&saved=1' ) );
	exit;
} );

function sw_doctor_page() {
	$d = sw_data()['team']['doctor'];
	sw_counter_script();
	?>
	<div class="wrap">
		<h1>Doctor profile</h1>
		<p>Shown in the doctor section on the homepage and on the Our Practice page. The doctor's name and credentials are set on <a href="<?php echo esc_url( admin_url( 'admin.php?page=sw-practice' ) ); ?>">Practice details</a>.</p>
		<?php if ( isset( $_GET['saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p>Saved. The website is updated.</p></div><?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:760px">
			<input type="hidden" name="action" value="sw_doctor_save">
			<?php wp_nonce_field( 'sw_doctor' ); ?>
			<p class="sw-field"><label for="lede">Introduction</label>
				<textarea id="lede" name="lede" rows="3" maxlength="260" class="large-text" data-sw-count><?php echo esc_textarea( $d['lede'] ); ?></textarea>
				<span class="description">The short paragraph next to the photo on the homepage.</span></p>
			<p class="sw-field"><label for="bio">Full bio (Our Practice page)</label>
				<textarea id="bio" name="bio" rows="8" maxlength="1260" class="large-text" data-sw-count><?php echo esc_textarea( implode( "\n\n", $d['bio'] ) ); ?></textarea>
				<span class="description">Up to 3 paragraphs. Leave an empty line between paragraphs.</span></p>
			<p class="sw-field"><label for="credentials">Credentials</label>
				<textarea id="credentials" name="credentials" rows="5" class="large-text"><?php echo esc_textarea( implode( "\n", $d['credentials'] ) ); ?></textarea>
				<span class="description">One per line, up to 6 lines.</span></p>
			<?php submit_button( 'Save doctor profile' ); ?>
		</form>
	</div>
	<?php
}

/* ------------------------------------------------------------------ *
 * Media Library: "Focus point" on every image (used as object-position)
 * ------------------------------------------------------------------ */
function sw_focus_points() {
	return [
		''        => 'Center (default)',
		'50% 20%' => 'Top (faces, portraits)',
		'50% 80%' => 'Bottom',
		'20% 50%' => 'Left',
		'80% 50%' => 'Right',
		'20% 20%' => 'Top left',
		'80% 20%' => 'Top right',
		'20% 80%' => 'Bottom left',
		'80% 80%' => 'Bottom right',
	];
}
add_filter( 'attachment_fields_to_edit', function ( $fields, $post ) {
	if ( ! wp_attachment_is_image( $post ) ) {
		return $fields;
	}
	$cur  = get_post_meta( $post->ID, 'sw_focus', true );
	$opts = '';
	foreach ( sw_focus_points() as $v => $l ) {
		$opts .= '<option value="' . esc_attr( $v ) . '"' . selected( $cur, $v, false ) . '>' . esc_html( $l ) . '</option>';
	}
	$fields['sw_focus'] = [
		'label' => 'Focus point',
		'input' => 'html',
		'html'  => '<select name="attachments[' . (int) $post->ID . '][sw_focus]">' . $opts . '</select>',
		'helps' => 'The part of the photo to keep in view when the website crops it.',
	];
	return $fields;
}, 10, 2 );
add_filter( 'attachment_fields_to_save', function ( $post, $att ) {
	if ( isset( $att['sw_focus'] ) ) {
		$v = isset( sw_focus_points()[ $att['sw_focus'] ] ) ? $att['sw_focus'] : '';
		update_post_meta( $post['ID'], 'sw_focus', $v );
		do_action( 'sw_content_changed' );
	}
	return $post;
}, 10, 2 );
