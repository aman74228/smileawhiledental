<?php
/** Homepage: the section blocks on the front page; until it has any, the compiled static homepage. */
defined( 'ABSPATH' ) || exit;
$post = get_queried_object();
if ( $post instanceof WP_Post && has_blocks( $post->post_content ) ) {
	sw_block_page( 'home' );
	$content     = sw_block_content( $post );
	$ctx         = sw_ctx( 'home' );
	$ctx['page'] = array_merge( $ctx['page'], array_filter( sw_page_overrides(), 'strlen' ) );
	sw_render( 'blocks', $ctx, $content );
} else {
	sw_render( 'home', sw_ctx( 'home' ) );
}
