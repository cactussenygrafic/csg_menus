<?php
// Run with wp eval-file from the dedicated test site.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || wp_parse_url( home_url(), PHP_URL_HOST ) !== 'test-cactus-ia.srvcactus.com' ) {
	exit;
}

function csg_fixture_post( $type, $slug, $args ) {
	$existing = get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'name' => $slug, 'numberposts' => 1, 'meta_key' => '_csg_menu_test_fixture', 'meta_value' => '1' ) );
	$args['post_type'] = $type;
	$args['post_name'] = $slug;
	$args['post_status'] = 'publish';
	$args['meta_input']['_csg_menu_test_fixture'] = 1;
	if ( $existing ) {
		$args['ID'] = $existing[0]->ID;
	}
	$id = wp_insert_post( wp_slash( $args ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	return $id;
}

$page = csg_fixture_post( 'page', 'prueba-cactus-menus-divi', array(
	'post_title' => 'Prueba de Menús Divi',
	'post_content' => '<nav aria-label="Menú de prueba"><a id="test-services" href="#servicios">Servicios</a> · <a id="test-industries" href="#industrias">Industrias</a> · <a id="test-sitemap" href="#sitemap">Mapa del sitio</a> · <a id="test-full" href="#pantalla-completa">Pantalla completa</a> · <a id="test-modal" href="#modal">Modal</a></nav>',
) );

foreach ( array(
	'servicios' => array( 'mega', 'hover', 'Servicios de prueba en Divi' ),
	'industrias' => array( 'mega', 'hover', 'Industrias de prueba en Divi' ),
	'sitemap' => array( 'drawer', 'click', 'Mapa del sitio de prueba en Divi' ),
	'pantalla-completa' => array( 'drawer', 'click', 'Offcanvas a pantalla completa' ),
	'modal' => array( 'modal', 'click', 'Modal de prueba en Divi' ),
) as $slug => list( $type, $mode, $title ) ) {
	$panel = csg_fixture_post( CSG_Menus::TYPE, 'csg-menu-test-' . $slug, array( 'post_title' => $title ) );
	$config = get_post_meta( $panel, CSG_Menus::META, true );
	$layout = isset( $config['layout'] ) && get_post_type( $config['layout'] ) === CSG_Menus::LIBRARY
		? $config['layout'] : CSG_Menus::insert_layout( $title, $title );
	if ( is_wp_error( $layout ) ) {
		WP_CLI::error( $layout->get_error_message() );
	}
	update_post_meta( $panel, CSG_Menus::META, wp_parse_args( is_array( $config ) ? $config : array(), array( 'layout' => $layout, 'type' => $type, 'mode' => $mode, 'trigger' => '#' . $slug, 'page' => $page, 'size' => 'pantalla-completa' === $slug ? 'full' : 'custom' ) ) );
	$blocks = parse_blocks( get_post_field( 'post_content', $layout ) );
	if ( 'divi/placeholder' !== $blocks[0]['blockName'] || 'divi/section' !== $blocks[0]['innerBlocks'][0]['blockName'] || 'on' !== get_post_meta( $layout, '_et_pb_use_builder', true ) || ! has_term( 'layout', 'layout_type', $layout ) ) {
		WP_CLI::error( 'El layout no está registrado como contenido nativo de Divi.' );
	}
	WP_CLI::log( "Panel $panel | Layout Divi $layout | $title" );
}
WP_CLI::success( get_permalink( $page ) );
