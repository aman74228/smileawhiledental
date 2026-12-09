<?php
/**
 * Pages. A page whose slug matches a designed page (templates/routes.php) uses that template,
 * unless it has its own blocks. Any other page: site header/footer around its block content.
 */
defined( 'ABSPATH' ) || exit;
$post   = get_queried_object();
$routes = require get_template_directory() . '/templates/routes.php';
$route  = $routes[ $post->post_name ] ?? null;
if ( $route && ! has_blocks( $post->post_content ) ) {
	sw_render( $route['template'], sw_ctx( $route['key'], $route['service'] ) );
} else {
	$key                    = $route['key'] ?? 'page';
	$GLOBALS['sw_page_key'] = $key;
	$ctx                    = sw_ctx( $key, $route['service'] ?? null );
	if ( ! $route ) {
		$ctx['page']['title']       = get_the_title( $post ) . ' | ' . $ctx['site']['name'];
		$ctx['page']['description'] = has_excerpt( $post ) ? get_the_excerpt( $post ) : '';
	}
	sw_render( 'blocks', $ctx, sw_block_content( $post ) );
}
