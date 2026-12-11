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

// Every designed page built from its section blocks (the WordPress editor path): untouched, then
// every field re-saved with its default value. Must match the static page (whitespace/comments aside).
if ( in_array( '--saved', $argv, true ) ) {
	function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $v ) ) ); }
	function sanitize_textarea_field( $v ) { return trim( strip_tags( $v ) ); }
	function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $v ) ); }
	function sanitize_title( $v ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $v ) ), '-' ); }
	function register_block_type() {} function wp_register_script() {}
	require $theme . '/inc/blocks.php';
	$assets = '#<script type="module" crossorigin src="/assets/(?:site\.js\?ver=\w+|main-[\w-]+\.js)"></script>\n  <link rel="stylesheet" crossorigin href="/assets/(?:site\.css\?ver=\w+|style-[\w-]+\.css)">#';
	$norm = function ( $h ) use ( $assets ) {
		$h = preg_replace( $assets, 'ASSETS', $h );
		$h = preg_replace( '/<!--[\s\S]*?-->/', '', $h );
		$h = str_replace( ' class="wp-block-heading"', '', $h );
		$h = preg_replace( '#(<body\b[^>]*) >#', '$1>', $h );
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/>\s+</', '><', $h ) ) );
	};
	$pagesCfg = sw_data_file( 'blocks' )['pages'];
	foreach ( $routes as $slug => $r ) {
		$list = $pagesCfg[ $r['service'] ? 'service' : $r['key'] ] ?? null;
		if ( ! $list ) {
			continue;
		}
		$file = 'home' === $slug ? 'dist/index.html' : 'dist' . $r['path'] . 'index.html';
		$want = $norm( file_get_contents( $root . '/' . $file ) );
		foreach ( [ 'untouched' => false, 're-saved' => true ] as $label => $resave ) {
			sw_block_page( $r['key'], $r['service'] );
			sw_page_overrides( false );
			$content = '';
			foreach ( $list as $name ) {
				$b     = sw_block_cfg( $name );
				$attrs = [];
				if ( $resave ) {
					$def = sw_block_defaults( $b );
					foreach ( $b['fields'] as $f ) {
						if ( array_key_exists( $f['key'], $def ) ) { $attrs[ $f['key'] ] = $def[ $f['key'] ]; }
						if ( ! empty( $f['alt'] ) ) { $attrs[ $f['alt'] ] = $def[ $f['alt'] ]; }
					}
				}
				$inner    = 'legal' === $name ? preg_replace( '/<!--[\s\S]*?-->/', '', sw_legal_seed_blocks( $r['key'] ) ) : '';
				$content .= sw_render_block_section( $b, $attrs, $inner ) . "\n";
			}
			$ctx         = sw_ctx( $r['key'], $r['service'] );
			$ctx['page'] = array_merge( $ctx['page'], array_filter( sw_page_overrides(), 'strlen' ) );
			ob_start();
			sw_render( 'blocks', $ctx, $content );
			$got = $norm( ob_get_clean() );
			$name = "$slug via blocks ($label)";
			if ( $got === $want ) {
				printf( "%-40s IDENTICAL\n", $name );
			} else {
				$fail++;
				$i = strspn( $got ^ $want, "\0" );
				printf( "%-40s DIFF at %d\n   got : %s\n   want: %s\n", $name, $i, json_encode( substr( $got, max( 0, $i - 80 ), 160 ) ), json_encode( substr( $want, max( 0, $i - 80 ), 160 ) ) );
			}
		}
	}
}
exit( $fail ? 1 : 0 );
