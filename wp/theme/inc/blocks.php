<?php
/**
 * Homepage sections as Gutenberg blocks: smileawhile/<name> for each entry in data/blocks.json.
 *
 * Dynamic blocks: the post stores only the fields the client changed; the server renders the
 * section's compiled template (templates/sections/<name>.php) with those values over the
 * defaults in data/content.json. Design, markup and animation stay locked to the repo.
 */
defined( 'ABSPATH' ) || exit;

function sw_blocks_config() {
	return sw_data_file( 'blocks' )['blocks'];
}

/** Page key whose context block sections render in (set by page templates before the_content). */
function sw_block_page_key( $set = null ) {
	static $key = 'home';
	if ( null !== $set ) {
		$key = $set;
	}
	return $key;
}

/** Field values: defaults with the block's saved attributes on top, cleaned against the schema. */
function sw_block_values( $block, $attrs ) {
	$defaults = sw_data()['content'][ $block['name'] ] ?? [];
	$out      = $defaults;
	foreach ( $block['fields'] as $f ) {
		if ( ! array_key_exists( $f['key'], $attrs ) ) {
			continue;
		}
		$v = $attrs[ $f['key'] ];
		if ( 'items' === $f['type'] ) {
			if ( ! is_array( $v ) || count( $v ) < $f['min'] ) {
				continue;                                   // incomplete list: keep the defaults
			}
			$items = [];
			foreach ( array_slice( array_values( $v ), 0, $f['max'] ) as $i => $item ) {
				$base = $defaults[ $f['key'] ][ $i ] ?? [];
				foreach ( $f['fields'] as $sf ) {
					if ( isset( $item[ $sf['key'] ] ) ) {
						$base[ $sf['key'] ] = sw_block_clean( $sf, $item[ $sf['key'] ] );
					}
					if ( 'image' === $sf['type'] && ! empty( $sf['alt'] ) && isset( $item[ $sf['alt'] ] ) ) {
						$base[ $sf['alt'] ] = sw_block_clean( [ 'type' => 'text', 'max' => 160 ], $item[ $sf['alt'] ] );
					}
				}
				$items[] = $base;
			}
			$out[ $f['key'] ] = $items;
		} else {
			$out[ $f['key'] ] = sw_block_clean( $f, $v );
		}
		if ( 'image' === $f['type'] && ! empty( $f['alt'] ) && isset( $attrs[ $f['alt'] ] ) ) {
			$out[ $f['alt'] ] = sw_block_clean( [ 'type' => 'text', 'max' => 160 ], $attrs[ $f['alt'] ] );
		}
	}
	if ( 'technology' === $block['name'] ) {
		foreach ( $out['items'] as $i => &$t ) {
			$t['extra'] = $i >= 4;                            // phones show the first four
		}
		unset( $t );
	}
	return $out;
}

function sw_block_clean( $f, $v ) {
	switch ( $f['type'] ) {
		case 'image':
			$v = (string) $v;
			return preg_match( '/^(media:\d+|[a-z0-9-]+)$/', $v ) ? $v : '';
		case 'tags':
			$tags = is_array( $v ) ? $v : explode( ',', (string) $v );
			$tags = array_values( array_filter( array_map( function ( $x ) use ( $f ) {
				return mb_substr( trim( sanitize_text_field( $x ) ), 0, $f['each'] ?? 20 );
			}, $tags ) ) );
			return array_slice( $tags, 0, $f['max'] );
		case 'select':
			return sanitize_key( (string) $v );
		case 'textarea':
			return mb_substr( trim( preg_replace( '/\s+/', ' ', sanitize_textarea_field( (string) $v ) ) ), 0, $f['max'] ?? 400 );
		default:
			return mb_substr( sanitize_text_field( (string) $v ), 0, $f['max'] ?? 200 );
	}
}

function sw_render_block_section( $block, $attrs ) {
	$ctx                               = sw_ctx( sw_block_page_key() );
	$ctx['content'][ $block['name'] ] = sw_block_values( $block, $attrs );
	ob_start();
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		// Editor preview: icons sprite (normally printed once per page), no animation script.
		echo '<div hidden>';
		include get_template_directory() . '/templates/sections/_sprites.php';
		echo '</div>';
	}
	sw_render( 'sections/' . $block['name'], $ctx );
	return ob_get_clean();
}

add_action( 'init', function () {
	foreach ( sw_blocks_config() as $b ) {
		$attributes = [];
		foreach ( $b['fields'] as $f ) {
			$attributes[ $f['key'] ] = [ 'type' => in_array( $f['type'], [ 'items', 'tags' ], true ) ? 'array' : 'string' ];
			if ( ! empty( $f['alt'] ) ) {
				$attributes[ $f['alt'] ] = [ 'type' => 'string' ];
			}
		}
		register_block_type( 'smileawhile/' . $b['name'], [
			'api_version'     => 3,
			'title'           => $b['title'],
			'category'        => 'smileawhile',
			'attributes'      => $attributes,
			'supports'        => [ 'html' => false, 'customClassName' => false, 'className' => false, 'reusable' => false ],
			'editor_script'   => 'sw-blocks-editor',
			'render_callback' => function ( $attrs ) use ( $b ) {
				return sw_render_block_section( $b, $attrs );
			},
		] );
	}
} );

add_filter( 'block_categories_all', function ( $cats ) {
	array_unshift( $cats, [ 'slug' => 'smileawhile', 'title' => 'Smileawhile sections', 'icon' => null ] );
	return $cats;
} );

/* ------------------------------------------------------------------ *
 * Editor
 * ------------------------------------------------------------------ */
add_action( 'init', function () {
	wp_register_script( 'sw-blocks-editor', SW_URI . '/editor/blocks.js',
		[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-data', 'wp-hooks' ],
		filemtime( get_template_directory() . '/editor/blocks.js' ), true );
}, 5 );

add_action( 'enqueue_block_editor_assets', function () {
	$site     = sw_data()['site'];
	$services = [];
	foreach ( $site['services'] as $s ) {
		$services[] = [ 'value' => $s['slug'], 'label' => $s['name'] ];
	}
	$tech = [];
	foreach ( sw_data_file( 'site' )['technology'] as $t ) {
		$tech[] = [ 'value' => $t['icon'], 'label' => $t['title'] ];
	}
	$images = [];
	foreach ( sw_data()['images'] as $name => $img ) {
		if ( is_array( $img ) && ! empty( $img['crops'] ) ) {
			$c               = reset( $img['crops'] );
			$images[ $name ] = SW_URI . ( $img['dir'] ?? '/images/holland/' ) . ( $c['files'][0]['webp'] ?? '' );
		}
	}
	wp_localize_script( 'sw-blocks-editor', 'SW_BLOCKS', [
		'blocks'   => sw_blocks_config(),
		'defaults' => sw_data()['content'],
		'options'  => [ 'services' => $services, 'techIcons' => $tech ],
		'themeUri' => SW_URI,
		'images'   => $images,
	] );
	wp_enqueue_style( 'sw-blocks-editor-ui', SW_URI . '/editor/editor.css', [], filemtime( get_template_directory() . '/editor/editor.css' ) );
} );

// The site's own CSS inside the editor canvas, so blocks look like the live page.
add_action( 'enqueue_block_assets', function () {
	if ( is_admin() ) {
		wp_enqueue_style( 'sw-site-editor', SW_URI . '/assets/site.css', [], filemtime( get_template_directory() . '/assets/site.css' ) );
		wp_enqueue_style( 'sw-canvas', SW_URI . '/editor/canvas.css', [ 'sw-site-editor' ], filemtime( get_template_directory() . '/editor/canvas.css' ) );
	}
} );

// Pages built from sections: only our blocks (plus core text blocks for simple pages).
add_filter( 'allowed_block_types_all', function ( $allowed, $context ) {
	if ( empty( $context->post ) || 'page' !== $context->post->post_type ) {
		return $allowed;
	}
	$list = [];
	foreach ( sw_blocks_config() as $b ) {
		$list[] = 'smileawhile/' . $b['name'];
	}
	return array_merge( $list, [ 'core/paragraph', 'core/heading', 'core/list', 'core/list-item' ] );
}, 10, 2 );

/* ------------------------------------------------------------------ *
 * Front page → blocks (one-time): an empty or theme-default front page gets the
 * homepage section list, so the client sees and edits the real homepage.
 * ------------------------------------------------------------------ */
function sw_home_block_markup() {
	$out = [];
	foreach ( sw_blocks_config() as $b ) {
		$out[] = '<!-- wp:smileawhile/' . $b['name'] . ' /-->';
	}
	return implode( "\n\n", $out );
}

add_action( 'admin_init', function () {
	if ( get_option( 'sw_seeded_home_blocks' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$id = (int) get_option( 'page_on_front' );
	if ( ! $id || 'page' !== get_option( 'show_on_front' ) ) {
		return;
	}
	update_option( 'sw_seeded_home_blocks', 1 );
	$post = get_post( $id );
	if ( $post && ! has_blocks( $post->post_content ) && '' === trim( wp_strip_all_tags( $post->post_content ) ) ) {
		wp_update_post( [ 'ID' => $id, 'post_content' => sw_home_block_markup() ] );
	}
} );

add_action( 'save_post_page', function () {
	do_action( 'sw_content_changed' );
} );
