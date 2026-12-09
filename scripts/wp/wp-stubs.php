<?php
/**
 * Tiny in-memory stand-ins for the WordPress functions inc/settings.php and inc/content-types.php
 * use, so the identity test can run the real seeding + mapping code without a WordPress install.
 */
$GLOBALS['sw_posts'] = []; $GLOBALS['sw_meta'] = []; $GLOBALS['sw_terms'] = []; $GLOBALS['sw_tmeta'] = []; $GLOBALS['sw_rel'] = [];
function current_user_can() { return true; }
function update_option( $k, $v ) { $GLOBALS['sw_opts'][ $k ] = $v; return true; }
function is_wp_error( $x ) { return false; }
function term_exists( $name ) { foreach ( $GLOBALS['sw_terms'] as $id => $n ) { if ( $n === $name ) { return [ 'term_id' => $id ]; } } return null; }
function wp_insert_term( $name ) { $id = count( $GLOBALS['sw_terms'] ) + 100; $GLOBALS['sw_terms'][ $id ] = $name; return [ 'term_id' => $id ]; }
function update_term_meta( $id, $k, $v ) { $GLOBALS['sw_tmeta'][ $id ][ $k ] = $v; }
function get_term_meta( $id, $k ) { return $GLOBALS['sw_tmeta'][ $id ][ $k ] ?? ''; }
function get_terms() { $o = []; foreach ( $GLOBALS['sw_terms'] as $id => $n ) { $o[] = (object) [ 'term_id' => $id, 'name' => $n ]; } return $o; }
function wp_insert_post( $a ) {
	$id = count( $GLOBALS['sw_posts'] ) + 1;
	$GLOBALS['sw_posts'][ $id ] = (object) [ 'ID' => $id, 'post_type' => $a['post_type'], 'post_title' => $a['post_title'], 'menu_order' => $a['menu_order'] ];
	foreach ( $a['meta_input'] ?? [] as $k => $v ) { $GLOBALS['sw_meta'][ $id ][ $k ] = $v; }
	return $id;
}
function wp_set_object_terms( $id, $t ) { $GLOBALS['sw_rel'][ $id ] = is_int( $t ) ? $GLOBALS['sw_terms'][ $t ] : $t; }
function wp_get_object_terms( $id ) { return isset( $GLOBALS['sw_rel'][ $id ] ) ? [ $GLOBALS['sw_rel'][ $id ] ] : []; }
function get_posts( $q ) {
	$o = array_values( array_filter( $GLOBALS['sw_posts'], function ( $p ) use ( $q ) { return $p->post_type === $q['post_type']; } ) );
	usort( $o, function ( $a, $b ) { return [ $a->menu_order, $a->ID ] <=> [ $b->menu_order, $b->ID ]; } );
	return $o;
}
function get_post_meta( $id, $k = '', $single = false ) { return $GLOBALS['sw_meta'][ $id ][ $k ] ?? ''; }
function get_the_title( $p ) { return $p->post_title; }
function get_post_thumbnail_id( $p ) { return 0; }
