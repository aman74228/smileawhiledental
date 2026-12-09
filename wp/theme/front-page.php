<?php
/** Homepage: the Gutenberg blocks on the front page; until it has any, the compiled static homepage. */
defined( 'ABSPATH' ) || exit;
$post = get_queried_object();
if ( $post instanceof WP_Post && has_blocks( $post->post_content ) ) {
	$GLOBALS['sw_page_key'] = 'home';
	$content = sw_block_content( $post );
	sw_render( 'blocks', sw_ctx( 'home' ), $content );
} else {
	sw_render( 'home', sw_ctx( 'home' ) );
}
