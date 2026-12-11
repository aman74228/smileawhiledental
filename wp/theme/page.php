<?php
/**
 * Pages. A designed page (slug in templates/routes.php) without blocks uses its compiled template;
 * with blocks (the normal case once seeded), the site shell around its section blocks.
 * Blocks render first so a Page header block can set the <title> and meta description.
 */
defined( 'ABSPATH' ) || exit;
$post   = get_queried_object();
$route  = sw_route_for_post( $post );
if ( $route && ! has_blocks( $post->post_content ) ) {
	sw_render( $route['template'], sw_ctx( $route['key'], $route['service'] ) );
	return;
}
$key = $route['key'] ?? 'page';
sw_block_page( $key, $route['service'] ?? null );
$content = sw_block_content( $post );
$ctx     = sw_ctx( $key, $route['service'] ?? null );
if ( ! $route ) {
	$ctx['page']['title']       = get_the_title( $post ) . ' | ' . $ctx['site']['name'];
	$ctx['page']['description'] = has_excerpt( $post ) ? get_the_excerpt( $post ) : '';
}
$ctx['page'] = array_merge( $ctx['page'], array_filter( sw_page_overrides(), 'strlen' ) );
sw_render( 'blocks', $ctx, $content );
