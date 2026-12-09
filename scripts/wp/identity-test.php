<?php
/**
 * Identity test: renders every route of the generated theme with WordPress stubbed out and
 * compares it with the Vite build in dist/. Run: php scripts/wp/identity-test.php [--saved]
 * --saved: also loads inc/settings.php and simulates the client pressing "Save" on Practice details
 * without changing anything; the output must still be identical.
 */
define( 'ABSPATH', '/' );
define( 'SW_URI', '' );
$root  = dirname( __DIR__, 2 );
$theme = $root . '/wordpress/smileawhile';
function get_template_directory() { return $GLOBALS['theme']; }
$GLOBALS['sw_hooks'] = [];
$GLOBALS['sw_opts']  = [];
function add_filter( $h, $cb, $p = 10 ) { $GLOBALS['sw_hooks'][ $h ][ $p ][] = $cb; }
function add_action( $h, $cb, $p = 10 ) { add_filter( $h, $cb, $p ); }
function apply_filters( $h, $v ) {
	$all = $GLOBALS['sw_hooks'][ $h ] ?? [];
	ksort( $all );
	foreach ( $all as $cbs ) { foreach ( $cbs as $cb ) { $v = $cb( $v ); } }
	return $v;
}
function get_option( $k, $d = false ) { return $GLOBALS['sw_opts'][ $k ] ?? $d; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_date( $f ) { return date( $f ); }
function wp_head() {} function wp_footer() {} function wp_body_open() {} function body_class() {}
if ( ! in_array( '--saved', $argv, true ) ) {
	function get_post_meta() { return ''; }
}
require $theme . '/inc/runtime.php';
if ( in_array( '--saved', $argv, true ) ) {
	require __DIR__ . '/wp-stubs.php';
	require $theme . '/inc/settings.php';
	require $theme . '/inc/content-types.php';
	foreach ( $GLOBALS['sw_hooks']['admin_init'][10] as $cb ) { $cb(); }   // seed Reviews + Team
	$saved = sw_practice_values();
	unset( $saved['formTo'] );
	$GLOBALS['sw_opts'][ SW_PRACTICE_OPTION ] = $saved;
	echo "mode: Practice details saved unchanged; Reviews + Team seeded into (stub) WordPress\n";
}

$routes = require $theme . '/templates/routes.php';
$fail   = 0;
foreach ( $routes as $slug => $r ) {
	$file = '404' === (string) $slug ? 'dist/404.html' : ( 'home' === $slug ? 'dist/index.html' : 'dist' . $r['path'] . 'index.html' );
	ob_start();
	sw_render( $r['template'], sw_ctx( $r['key'], $r['service'] ) );
	$got  = ob_get_clean();
	$want = file_get_contents( $root . '/' . $file );
	// normalise: the asset tags and the WordPress hook insertions
	$got  = preg_replace( '#<script type="module" crossorigin src="/assets/site\.js\?ver=\w+"></script>\n  <link rel="stylesheet" crossorigin href="/assets/site\.css\?ver=\w+">#', 'ASSETS', $got );
	$want = preg_replace( '#<script type="module" crossorigin src="/assets/main-[\w-]+\.js"></script>\n  <link rel="stylesheet" crossorigin href="/assets/style-[\w-]+\.css">#', 'ASSETS', $want );
	$got  = preg_replace( '#(<body\b[^>]*) >#', '$1>', $got, 1 );
	if ( $got === $want ) {
		printf( "%-24s IDENTICAL\n", $slug );
		continue;
	}
	$fail++;
	$i = strspn( $got ^ $want, "\0" );
	printf( "%-24s DIFF at byte %d\n   got : %s\n   want: %s\n", $slug, $i, json_encode( substr( $got, max( 0, $i - 60 ), 140 ) ), json_encode( substr( $want, max( 0, $i - 60 ), 140 ) ) );
}

// Homepage built from blocks (the WordPress editor path): untouched blocks, then every field
// re-saved with its default value. Must match the static homepage (whitespace and comments aside).
if ( in_array( '--saved', $argv, true ) ) {
	function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $v ) ) ); }
	function sanitize_textarea_field( $v ) { return trim( strip_tags( $v ) ); }
	function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $v ) ); }
	function register_block_type() {} function wp_register_script() {}
	require $theme . '/inc/blocks.php';
	$norm = function ( $h ) {
		$h = preg_replace( '/<!--[\s\S]*?-->/', '', $h );
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/>\s+</', '><', $h ) ) );
	};
	$want = $norm( preg_replace( '#<script type="module" crossorigin src="/assets/main-[\w-]+\.js"></script>\n  <link rel="stylesheet" crossorigin href="/assets/style-[\w-]+\.css">#', 'ASSETS', file_get_contents( $root . '/dist/index.html' ) ) );
	foreach ( [ 'untouched' => false, 'defaults re-saved' => true ] as $label => $resave ) {
		$content = '';
		foreach ( sw_blocks_config() as $b ) {
			$attrs = [];
			if ( $resave ) {
				foreach ( $b['fields'] as $f ) {
					$attrs[ $f['key'] ] = sw_data()['content'][ $b['name'] ][ $f['key'] ];
					if ( ! empty( $f['alt'] ) ) { $attrs[ $f['alt'] ] = sw_data()['content'][ $b['name'] ][ $f['alt'] ]; }
				}
			}
			$content .= sw_render_block_section( $b, $attrs ) . "\n";
		}
		ob_start();
		sw_render( 'blocks', sw_ctx( 'home' ), $content );
		$got = preg_replace( '#(<body\b[^>]*) >#', '$1>', $norm( preg_replace( '#<script type="module" crossorigin src="/assets/site\.js\?ver=\w+"></script>\n  <link rel="stylesheet" crossorigin href="/assets/site\.css\?ver=\w+">#', 'ASSETS', ob_get_clean() ) ) );
		if ( $got === $want ) {
			printf( "%-24s IDENTICAL\n", "home via blocks ($label)" );
		} else {
			$fail++;
			$i = strspn( $got ^ $want, "\0" );
			printf( "%-24s DIFF at %d\n   got : %s\n   want: %s\n", "home via blocks ($label)", $i, json_encode( substr( $got, max( 0, $i - 80 ), 160 ) ), json_encode( substr( $want, max( 0, $i - 80 ), 160 ) ) );
		}
	}
}
exit( $fail ? 1 : 0 );
