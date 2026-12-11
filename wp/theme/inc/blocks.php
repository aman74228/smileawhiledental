<?php
/**
 * Page sections as Gutenberg blocks: smileawhile/<name> for each entry in data/blocks.json.
 *
 * Dynamic blocks: the post stores only the fields the client changed; the server renders the
 * section's compiled template (templates/sections/<name>.php) with those values over the
 * defaults. Defaults come from data/content.json[<content|name>], except:
 *   page-hero → pages.json entry of the page · service → that service in services.json
 *   legal     → content.json["legal-<page>"], with the text itself as inner core blocks.
 * Design, markup and animation stay locked to the repo.
 */
defined( 'ABSPATH' ) || exit;

function sw_blocks_config() {
	return sw_data_file( 'blocks' )['blocks'];
}
function sw_block_cfg( $name ) {
	foreach ( sw_blocks_config() as $b ) {
		if ( $b['name'] === $name ) {
			return $b;
		}
	}
	return null;
}

/* ------------------------------------------------------------------ *
 * Which page are we on (page key + service slug)
 * ------------------------------------------------------------------ */
function sw_route_for_post( $post ) {
	if ( ! $post ) {
		return null;
	}
	$routes = require get_template_directory() . '/templates/routes.php';
	if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
		return $routes['home'] ?? null;
	}
	return $routes[ $post->post_name ] ?? null;
}

/** [page key, service slug]. Set by page templates; otherwise taken from the current post (editor). */
function sw_block_page( $key = null, $service = null ) {
	static $page = null;
	if ( null !== $key ) {
		$page = [ $key, $service ];
	}
	if ( null === $page && function_exists( 'get_post' ) && ( $post = get_post() ) ) {
		$r = sw_route_for_post( $post );
		return $r ? [ $r['key'], $r['service'] ] : [ 'page', null ];
	}
	return $page ?? [ 'home', null ];
}
function sw_block_page_key( $key = null, $service = null ) {
	return sw_block_page( $key, $service )[0];
}

/* ------------------------------------------------------------------ *
 * Defaults + values
 * ------------------------------------------------------------------ */
function sw_page_defaults( $key ) {
	$data = sw_data();
	$p    = $data['pages'][ $key ] ?? [];
	$name = $data['site']['name'];
	return [
		'eyebrow'        => $p['eyebrow'] ?? '',
		'h1'             => $p['h1'] ?? '',
		'lede'           => $p['lede'] ?? '',
		'crumb'          => $p['crumb'] ?? '',
		'seoTitle'       => str_replace( '{name}', $name, $p['title'] ?? $name ),
		'seoDescription' => $p['description'] ?? '',
	];
}

function sw_service_defaults( $slug ) {
	foreach ( sw_data()['services']['categories'] as $c ) {
		if ( $c['slug'] === $slug ) {
			return $c + [ 'seoDescription' => $c['metaDescription'] ?? $c['summary'], 'notice' => '' ];
		}
	}
	return [];
}

function sw_block_defaults( $block ) {
	list( $key, $service ) = sw_block_page();
	switch ( $block['defaultsFrom'] ?? '' ) {
		case 'page':
			return sw_page_defaults( $key );
		case 'service':
			return sw_service_defaults( $service );
		case 'legal':
			return sw_data()['content'][ 'legal-' . $key ] ?? sw_data()['content']['legal-privacy'];
	}
	return sw_data()['content'][ $block['content'] ?? $block['name'] ] ?? [];
}

/** Field values: defaults with the block's saved attributes on top, cleaned against the schema. */
function sw_block_values( $block, $attrs, $defaults = null ) {
	$defaults = null === $defaults ? sw_block_defaults( $block ) : $defaults;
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
				if ( empty( $base['slug'] ) && ! empty( $base['name'] ) && function_exists( 'sanitize_title' ) ) {
					$base['slug'] = sanitize_title( $base['name'] );   // anchor for new items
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
		case 'checklist':
			return array_values( array_filter( array_map( 'sanitize_key', (array) $v ) ) );
		case 'select':
			return sanitize_key( (string) $v );
		case 'textarea':
			return mb_substr( trim( preg_replace( '/\s+/', ' ', sanitize_textarea_field( (string) $v ) ) ), 0, $f['max'] ?? 400 );
		default:
			return mb_substr( sanitize_text_field( (string) $v ), 0, $f['max'] ?? 200 );
	}
}

/** Service data in the shape the templates use, with schema + tech derived. */
function sw_service_finish( $svc ) {
	$svc['metaDescription'] = $svc['seoDescription'] ?? ( $svc['metaDescription'] ?? '' );
	if ( '' === trim( (string) ( $svc['notice'] ?? '' ) ) ) {
		unset( $svc['notice'] );
	}
	// Real results: a case needs a photo; an "After" photo makes it a before/after pair.
	$svc['cases'] = array_values( array_filter( $svc['cases'] ?? [], function ( $c ) {
		return '' !== ( $c['image'] ?? '' );
	} ) );
	$svc['faqSchema'] = [
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array_map( function ( $f ) {
			return [ '@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $f['a'] ] ];
		}, $svc['faqs'] ?? [] ),
	];
	return $svc;
}

/* ------------------------------------------------------------------ *
 * Rendering
 * ------------------------------------------------------------------ */
function sw_is_rest() {
	return defined( 'REST_REQUEST' ) && REST_REQUEST;
}

/** Values a page-hero / service block sets for the page <head> (read by page.php after rendering). */
function sw_page_overrides( $set = null ) {
	static $o = [];
	if ( false === $set ) { // reset (one request normally renders one page)
		$o = [];
	} elseif ( null !== $set ) {
		$o = array_merge( $o, $set );
	}
	return $o;
}

function sw_render_block_section( $block, $attrs, $inner = '' ) {
	list( $key, $service ) = sw_block_page();
	$ctx  = sw_ctx( $key, $service );
	$vals = sw_block_values( $block, $attrs );
	ob_start();
	if ( sw_is_rest() ) {
		// Editor preview: icons sprite (normally printed once per page), no animation script.
		echo '<div hidden>';
		include get_template_directory() . '/templates/sections/_sprites.php';
		echo '</div>';
	}
	switch ( $block['name'] ) {
		case 'page-hero':
			$ctx['page'] = array_merge( $ctx['page'], array_intersect_key( $vals, array_flip( [ 'eyebrow', 'h1', 'lede', 'crumb' ] ) ) );
			sw_page_overrides( [ 'title' => $vals['seoTitle'], 'description' => $vals['seoDescription'] ] );
			break;
		case 'service':
			$ctx['service']     = sw_service_finish( array_merge( $ctx['service'] ?? [], sw_block_values( $block, $attrs, $ctx['service'] ?? [] ) ) );
			$ctx['serviceTech'] = sw_service_tech( $ctx['service'] );
			break;
		case 'legal':
			echo sw_render_legal( $vals, $inner, $key ); // phpcs:ignore
			return ob_get_clean();
		default:
			$ctx['content'][ $block['content'] ?? $block['name'] ] = $vals;
	}
	sw_render( 'sections/' . $block['name'], $ctx );
	return ob_get_clean();
}

function sw_service_tech( $svc ) {
	$out = [];
	foreach ( $svc['tech'] ?? [] as $icon ) {
		foreach ( sw_data_file( 'site' )['technology'] as $t ) {
			if ( $t['icon'] === $icon ) {
				$out[] = $t;
			}
		}
	}
	return $out;
}

function sw_render_legal( $v, $inner, $key ) {
	$d = sw_data()['content'][ 'legal-' . $key ] ?? sw_data()['content']['legal-privacy'];
	$h = '<section class="section legal" aria-label="' . sw_esc( $d['label'] ) . "\">\n  <div class=\"container legal__grid\">\n";
	if ( '' !== trim( (string) $v['notice'] ) ) {
		$h .= '    <aside class="legal__notice" data-dummy="true" data-note="' . sw_esc( $d['noticeNote'] ?? 'Sample legal text' ) . "\">\n      <strong>Sample text.</strong> " . sw_esc( $v['notice'] ) . "\n    </aside>\n";
	}
	$h .= '    <div class="prose legal__prose"' . ( '' !== trim( (string) $v['notice'] ) ? ' data-dummy="true" data-note="' . sw_esc( $d['proseNote'] ?? '' ) . '"' : '' ) . ">\n";
	if ( '' !== trim( (string) $v['updated'] ) ) {
		$h .= '      <p class="legal__updated">' . sw_esc( $v['updated'] ) . "</p>\n";
	}
	return $h . $inner . "\n    </div>\n  </div>\n</section>";
}

/* ------------------------------------------------------------------ *
 * Services: each service page's block feeds the menu, the Services page and schema
 * ------------------------------------------------------------------ */
function sw_service_block_attrs( $slug ) {
	static $cache = [];
	if ( ! function_exists( 'get_page_by_path' ) ) {
		return [];
	}
	if ( ! isset( $cache[ $slug ] ) ) {
		$cache[ $slug ] = [];
		$post           = get_page_by_path( 'services/' . $slug ) ?: get_page_by_path( $slug );
		if ( $post && has_blocks( $post->post_content ) ) {
			foreach ( parse_blocks( $post->post_content ) as $b ) {
				if ( 'smileawhile/service' === $b['blockName'] ) {
					$cache[ $slug ] = (array) $b['attrs'];
					break;
				}
			}
		}
	}
	return $cache[ $slug ];
}

add_filter( 'sw_services', function ( $services ) {
	$cfg = sw_block_cfg( 'service' );
	foreach ( $services['categories'] as &$c ) {
		$attrs = sw_service_block_attrs( $c['slug'] );
		if ( $attrs ) {
			$base = $c + [ 'seoDescription' => $c['metaDescription'] ?? $c['summary'], 'notice' => '' ];
			$c    = sw_service_finish( sw_block_values( $cfg, $attrs, $base ) );
		}
	}
	unset( $c );
	return $services;
} );

add_filter( 'sw_site', function ( $site ) {                       // header mega menu summary
	$cfg = sw_block_cfg( 'service' );
	foreach ( $site['services'] as &$s ) {
		$attrs = sw_service_block_attrs( $s['slug'] );
		if ( isset( $attrs['summary'] ) ) {
			$s['summary'] = sw_block_clean( $cfg['fields'][0], $attrs['summary'] );
		}
	}
	unset( $s );
	return $site;
}, 30 );

/* ------------------------------------------------------------------ *
 * Registration
 * ------------------------------------------------------------------ */
add_action( 'init', function () {
	foreach ( sw_blocks_config() as $b ) {
		$attributes = [];
		foreach ( $b['fields'] as $f ) {
			$attributes[ $f['key'] ] = [ 'type' => in_array( $f['type'], [ 'items', 'tags', 'checklist' ], true ) ? 'array' : 'string' ];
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
			'render_callback' => function ( $attrs, $content = '' ) use ( $b ) {
				return sw_render_block_section( $b, $attrs, $content );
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
	$defaults = [];
	foreach ( sw_blocks_config() as $b ) {
		$defaults[ $b['name'] ] = sw_block_defaults( $b );    // per page (page header, service, legal)
	}
	wp_localize_script( 'sw-blocks-editor', 'SW_BLOCKS', [
		'blocks'   => sw_blocks_config(),
		'defaults' => $defaults,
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

// Pages: our sections, plus core text blocks (used inside the legal block and on simple pages).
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
 * Seeding (one time per page): designed pages get their section blocks, so the client edits
 * the real page. Pages that already have blocks are never touched.
 * ------------------------------------------------------------------ */
function sw_page_block_markup( $key ) {
	$list = sw_data_file( 'blocks' )['pages'][ 'service' === $key ? 'service' : $key ] ?? [];
	$out  = [];
	foreach ( $list as $name ) {
		if ( 'legal' === $name ) {
			$out[] = "<!-- wp:smileawhile/legal -->\n" . sw_legal_seed_blocks( $key ) . "\n<!-- /wp:smileawhile/legal -->";
		} else {
			$out[] = '<!-- wp:smileawhile/' . $name . ' /-->';
		}
	}
	return implode( "\n\n", $out );
}

/** The bundled legal text (data/legal-<key>.json, from the repo template) as core heading/paragraph blocks. */
function sw_legal_seed_blocks( $key ) {
	$file = get_template_directory() . '/data/legal-' . $key . '.json';
	if ( ! file_exists( $file ) ) {
		return '';
	}
	$data = sw_data();
	$out  = [];
	foreach ( json_decode( file_get_contents( $file ), true ) as $el ) {
		$html = preg_replace_callback( '/\{\{([\w.]+)\}\}/', function ( $m ) use ( $data ) {
			return sw_esc( sw_get( $data, $m[1] ) );
		}, $el['html'] );
		$out[] = 'h2' === $el['tag']
			? "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">{$html}</h2>\n<!-- /wp:heading -->"
			: "<!-- wp:paragraph -->\n<p>{$html}</p>\n<!-- /wp:paragraph -->";
	}
	return implode( "\n\n", $out );
}

add_action( 'admin_init', function () {
	if ( ! current_user_can( 'manage_options' ) || get_option( 'sw_seeded_pages_v2' ) ) {
		return;
	}
	update_option( 'sw_seeded_pages_v2', 1 );
	$routes = require get_template_directory() . '/templates/routes.php';
	foreach ( $routes as $slug => $r ) {
		if ( '404' === (string) $slug ) {
			continue;
		}
		$post = 'home' === $r['key'] ? get_post( (int) get_option( 'page_on_front' ) ) : get_page_by_path( trim( $r['path'], '/' ) );
		if ( ! $post || 'page' !== $post->post_type || has_blocks( $post->post_content ) || '' !== trim( wp_strip_all_tags( $post->post_content ) ) ) {
			continue;
		}
		wp_update_post( [ 'ID' => $post->ID, 'post_content' => sw_page_block_markup( $r['service'] ? 'service' : $r['key'] ) ] );
	}
} );

add_action( 'save_post_page', function () {
	do_action( 'sw_content_changed' );
} );
