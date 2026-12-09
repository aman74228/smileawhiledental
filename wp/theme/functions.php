<?php
/**
 * Smileawhile Dental theme.
 * Design (markup, CSS, JS) comes from the repo via `npm run wp-theme`; content is edited in wp-admin:
 *   Practice details (inc/settings.php) · Reviews & Team (inc/content-types.php) · page blocks (inc/blocks.php)
 */
defined( 'ABSPATH' ) || exit;

define( 'SW_URI', get_template_directory_uri() );

require __DIR__ . '/inc/runtime.php';
foreach ( [ 'settings', 'content-types', 'blocks', 'appointment' ] as $sw_inc ) {
	if ( file_exists( __DIR__ . "/inc/{$sw_inc}.php" ) ) {
		require __DIR__ . "/inc/{$sw_inc}.php";
	}
}

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'editor-styles' );
	remove_theme_support( 'core-block-patterns' );
} );
// Templates print their own <title> and meta.
remove_action( 'wp_head', '_wp_render_title_tag', 1 );

/**
 * Rendered content of a page. Blocks are rendered directly (not through the_content), so the
 * section markup is not altered by texturize / auto-paragraphs / image attribute filters.
 */
function sw_block_content( $post ) {
	if ( has_blocks( $post->post_content ) ) {
		return do_shortcode( do_blocks( $post->post_content ) );
	}
	return apply_filters( 'the_content', $post->post_content ); // phpcs:ignore
}

// Lean front end: the design ships its own CSS/JS.
add_action( 'wp_enqueue_scripts', function () {
	foreach ( [ 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles', 'core-block-supports' ] as $h ) {
		wp_dequeue_style( $h );
		wp_deregister_style( $h );
	}
}, 100 );
remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wp_shortlink_wp_head' );

// Logged-in admin bar: keep the fixed header below it.
add_action( 'wp_head', function () {
	if ( is_admin_bar_showing() ) {
		echo "<style>.site-header{top:32px}@media (max-width:782px){.site-header{top:46px}}</style>\n";
	}
}, 99 );

/** Content edited in wp-admin (practice details, reviews, team): clear the page cache. */
add_action( 'sw_content_changed', function () {
	do_action( 'breeze_clear_all_cache' );
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
	}
} );
