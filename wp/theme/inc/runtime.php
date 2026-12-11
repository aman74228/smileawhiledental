<?php
/**
 * Template runtime: the PHP side of build/html-partials.js.
 * Compiled templates call these with a $ctx array (same shape as the Vite build's context),
 * so the same data produces the same HTML.
 */
defined( 'ABSPATH' ) || exit;

/** Dot-path lookup: sw_get($ctx, 'site.phone.display'). */
function sw_get( $ctx, $path ) {
	$o = $ctx;
	foreach ( explode( '.', $path ) as $k ) {
		if ( is_array( $o ) && array_key_exists( $k, $o ) ) {
			$o = $o[ $k ];
		} elseif ( is_array( $o ) && ctype_digit( $k ) && array_key_exists( (int) $k, $o ) ) {
			$o = $o[ (int) $k ];
		} else {
			return null;
		}
	}
	return $o;
}

/** Same escaping as the build: & < > " (not '). */
function sw_esc( $v ) {
	if ( is_bool( $v ) ) {
		$v = $v ? 'true' : 'false';
	} elseif ( is_array( $v ) ) {
		$v = '';
	}
	return str_replace( [ '&', '<', '>', '"' ], [ '&amp;', '&lt;', '&gt;', '&quot;' ], (string) $v );
}

function sw_e( $ctx, $path ) {
	return sw_esc( sw_get( $ctx, $path ) );
}

/** JSON.stringify equivalent (compact, unescaped slashes/unicode, "<" escaped). */
function sw_json( $ctx, $path ) {
	$v = sw_get( $ctx, $path );
	return str_replace( '<', '\\u003c', wp_json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}

/** JavaScript truthiness (arrays: non-empty). */
function sw_truthy( $v ) {
	if ( is_array( $v ) ) {
		return count( $v ) > 0;
	}
	if ( is_string( $v ) ) {
		return '' !== $v;
	}
	return (bool) $v;
}

function sw_list( $ctx, $path ) {
	$v = sw_get( $ctx, $path );
	return is_array( $v ) ? array_values( $v ) : [];
}

function sw_scope( $parent, $alias, $item, $index, $count ) {
	$parent[ $alias ]   = $item;
	$parent['@index'] = $index;
	$parent['@n']     = str_pad( (string) ( $index + 1 ), 2, '0', STR_PAD_LEFT );
	$parent['@first'] = 0 === $index;
	$parent['@last']  = $index === $count - 1;
	return $parent;
}

/* ------------------------------------------------------------------ *
 * <picture>: theme images (by manifest name) or Media Library images
 * (attachment ID, chosen in the block editor).
 * ------------------------------------------------------------------ */
function sw_picture( $args, $ctx ) {
	$args  = trim( $args );
	$words = preg_split( '/\s+/', $args );
	$name  = $words[0] ?? '';
	$ratio = $words[1] ?? '';
	$attr  = function ( $k ) use ( $args ) {
		return preg_match( '/' . $k . '="([^"]*)"/', $args, $m ) ? $m[1] : null;
	};
	$eager  = (bool) preg_match( '/\beager\b/', $args );
	$noprio = (bool) preg_match( '/\bnoprio\b/', $args );
	$sizes  = $attr( 'sizes' ) ?: '100vw';
	$class  = $attr( 'class' );
	$load   = $eager ? ( $noprio ? 'loading="eager"' : 'loading="eager" fetchpriority="high"' ) : 'loading="lazy"';

	// Media Library image (block editor): "media:123"
	if ( preg_match( '/^media:(\d+)$/', $name, $mm ) ) {
		$id  = (int) $mm[1];
		$alt = $attr( 'alt' );
		if ( null === $alt || '' === $alt ) {
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}
		$focus = get_post_meta( $id, 'sw_focus', true );
		$style = $focus ? ' style="object-position:' . esc_attr( $focus ) . '"' : '';
		$html  = wp_get_attachment_image( $id, 'full', false, [
			'class'    => $class ?: '',
			'sizes'    => $sizes,
			'alt'      => $alt,
			'loading'  => $eager ? 'eager' : 'lazy',
			'decoding' => 'async',
		] + ( $eager && ! $noprio ? [ 'fetchpriority' => 'high' ] : [] ) );
		if ( $style && $html ) {
			$html = preg_replace( '/^<img /', '<img' . $style . ' ', $html );
		}
		return $html ? '<picture>' . $html . '</picture>' : '';
	}

	$img  = $ctx['images'][ $name ] ?? null;
	$crop = $img['crops'][ $ratio ] ?? null;
	if ( ! $crop ) {
		if ( null !== $attr( 'slot' ) ) {
			return sw_photo_slot( $args, $attr );
		}
		return '';
	}
	$base = $attr( 'base' ) ?: ( $img['dir'] ?? '/images/holland/' );
	$set  = function ( $c, $fmt ) use ( $base ) {
		return implode( ', ', array_map( function ( $f ) use ( $base, $fmt ) {
			return $base . $f[ $fmt ] . ' ' . $f['w'] . 'w';
		}, $c['files'] ) );
	};
	$largest = end( $crop['files'] );
	$art_src = '';
	$art     = $attr( 'art' );
	if ( $art ) {
		$p         = explode( '|', $art );
		$art_ratio = $p[0];
		$media     = $p[1] ?? '';
		$art_sizes = $p[2] ?? $sizes;
		$ac        = $img['crops'][ $art_ratio ] ?? null;
		if ( $ac ) {
			$art_src = "\n  <source type=\"image/avif\" media=\"{$media}\" srcset=\"" . $set( $ac, 'avif' ) . "\" sizes=\"{$art_sizes}\">"
				. "\n  <source type=\"image/webp\" media=\"{$media}\" srcset=\"" . $set( $ac, 'webp' ) . "\" sizes=\"{$art_sizes}\">";
		}
	}
	$dummy = ! empty( $img['dummy'] ) ? ' data-dummy="true" data-note="' . sw_esc( $img['note'] ?? 'Dummy stock photo: replace with practice photography' ) . '"' : '';
	$alt   = $attr( 'alt' );
	$alt   = null !== $alt ? $alt : ( $img['alt'] ?? '' );
	return "<picture{$dummy}>{$art_src}\n"
		. '  <source type="image/avif" srcset="' . $set( $crop, 'avif' ) . "\" sizes=\"{$sizes}\">\n"
		. '  <source type="image/webp" srcset="' . $set( $crop, 'webp' ) . "\" sizes=\"{$sizes}\">\n"
		. '  <img src="' . $base . $largest['webp'] . '" width="' . $largest['w'] . '" height="' . $largest['h'] . '" alt="' . sw_esc( $alt ) . '"'
		. ( $class ? ' class="' . $class . '"' : '' ) . ' ' . $load . ' decoding="async">' . "\n"
		. '</picture>';
}

function sw_photo_slot( $args, $attr ) {
	$slot  = explode( '|', (string) $attr( 'slot' ) );
	$icon  = '' !== ( $slot[0] ?? '' ) ? $slot[0] : 'gi-general';
	$need  = $slot[1] ?? 'Photo needed';
	$words = preg_split( '/\s+/', trim( $args ) );
	$ratio = $words[1] ?? '4x3';
	$wh    = array_map( 'intval', explode( 'x', $ratio ) );
	$class = $attr( 'class' );
	$alt   = $attr( 'alt' );
	return '<div class="photo-slot' . ( $class ? ' ' . $class : '' ) . '" style="--slot-ratio:' . $wh[0] . ' / ' . ( $wh[1] ?? 3 ) . '" role="img" aria-label="' . sw_esc( $alt ?: $need ) . '" data-dummy="true" data-note="Stock photo slot: ' . sw_esc( $need ) . "\">\n"
		. '  <span class="photo-slot__tile glass-tile" aria-hidden="true"><svg><use href="#' . sw_esc( $icon ) . "\"/></svg></span>\n"
		. '</div>';
}

/* ------------------------------------------------------------------ *
 * Data + page context (mirror of pageContext() in html-partials.js)
 * ------------------------------------------------------------------ */
function sw_data_file( $name ) {
	static $cache = [];
	if ( ! isset( $cache[ $name ] ) ) {
		$cache[ $name ] = json_decode( file_get_contents( get_template_directory() . '/data/' . $name . '.json' ), true );
	}
	return $cache[ $name ];
}

/** All data, with WordPress-managed parts (settings page, CPTs) layered over the bundled defaults. */
function sw_data() {
	static $data = null;
	if ( null === $data ) {
		$data = [
			'site'     => apply_filters( 'sw_site', sw_data_file( 'site' ) ),
			'images'   => sw_data_file( 'images' ),
			'pages'    => sw_data_file( 'pages' ),
			'services' => apply_filters( 'sw_services', sw_data_file( 'services' ) ),
			'reviews'  => apply_filters( 'sw_reviews', sw_data_file( 'reviews' ) ),
			'team'     => apply_filters( 'sw_team', sw_data_file( 'team' ) ),
			'content'  => sw_data_file( 'content' ),
		];
	}
	return $data;
}

function sw_ctx( $key, $service_slug = null ) {
	$data = sw_data();
	$page = array_merge( [ 'key' => $key ], $data['pages'][ $key ] ?? [] );
	$ctx  = $data;
	if ( $service_slug ) {
		foreach ( $data['services']['categories'] as $svc ) {
			if ( $svc['slug'] === $service_slug ) {
				$ctx['service'] = $svc;
			}
		}
		$svc               = $ctx['service'];
		$ctx['serviceTech'] = [];
		foreach ( $svc['tech'] ?? [] as $icon ) {
			foreach ( $data['site']['technology'] as $t ) {
				if ( $t['icon'] === $icon ) {
					$ctx['serviceTech'][] = $t;
					break;
				}
			}
		}
		$page['title']       = $svc['name'] . ' in Holland, PA | ' . $data['site']['name'];
		$page['description'] = $svc['metaDescription'] ?? $svc['summary'];
		$page['path']        = '/services/' . $svc['slug'] . '/';
	}
	$page['title']   = str_replace( '{name}', $data['site']['name'], $page['title'] ?? $data['site']['name'] );
	$ctx['page']     = $page;
	$ctx['bookHref'] = ! empty( $page['hasForm'] ) ? '#appointment' : '/contact/#appointment';
	$ctx['year']     = (int) wp_date( 'Y' );
	$section         = $page['section'] ?? $key;
	$ctx['nav']      = array_map( function ( $n ) use ( $section ) {
		$n['current'] = ( $n['section'] ?? null ) === $section;
		return $n;
	}, $data['site']['nav'] );
	return $ctx;
}

/**
 * Prints a page: theme asset URLs are applied to the whole output (same rule as the static
 * build: root-relative /images/ and /fonts/ paths point into the theme).
 */
function sw_render( $template, $ctx, $content = null ) {
	ob_start();
	include get_template_directory() . '/templates/' . $template . '.php';
	$html = ob_get_clean();
	echo preg_replace( '#(?<=[\s"\'(,])/(images|fonts)/#', SW_URI . '/$1/', $html ); // phpcs:ignore
}
