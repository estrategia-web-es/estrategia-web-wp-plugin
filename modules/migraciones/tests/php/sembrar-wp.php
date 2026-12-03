<?php
/**
 * Called by tests/sembrar-playground.mjs INSIDE a Playground WordPress (real
 * WordPress, real WPML when the copy is mounted), with Playground's own PHP
 * CLI. Runs the whole story on tests/semilla/ and prints what happened as
 * JSON on the last line: dry run on an empty site, seeding, seeding again,
 * editing in the admin, seeding again (not overwritten), --pisar, and a dry
 * run after editing. It calls Sembrador directly: what «wp estrategia
 * sembrar» does minus WP_CLI::log (there is no wp-cli.phar here).
 */
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );

$dir = WP_PLUGIN_DIR . '/estrategia-web/modules/migraciones';
foreach ( array( 'semilla', 'traduccion', 'huellas', 'wpml', 'fase', 'sembrador' ) as $part ) {
	require_once "{$dir}/includes/class-{$part}.php";
}
use EstrategiaWeb\Migraciones\Sembrador;
use EstrategiaWeb\Migraciones\Wpml;

$seed = "{$dir}/tests/semilla";
$log  = array();
$run  = static function ( array $opts ) use ( $seed, &$log ) {
	$opts['local'] = false; // Strict: what has no fingerprint counts as made by hand.
	$s             = new Sembrador( $seed, $opts, static function ( $l ) use ( &$log ) { $log[] = $l; } );
	return $s->run();
};
$page = static function ( string $slug ) {
	$p = get_posts( array( 'name' => $slug, 'post_type' => 'page', 'post_status' => 'any', 'numberposts' => -1, 'suppress_filters' => true ) );
	return $p ? $p[0] : null;
};
// What a dry run must not change: posts, postmeta, terms and options (minus transients and cron,
// which WordPress itself writes on any request). Returns name => hash, to say WHAT changed.
$snapshot = static function () {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( "SELECT ID, post_name, post_status, post_modified, md5(post_content) c FROM {$wpdb->posts} ORDER BY ID" ) as $r ) {
		$out[ "post {$r->ID}" ] = md5( wp_json_encode( $r ) );
	}
	foreach ( $wpdb->get_results( "SELECT post_id, meta_key, md5(meta_value) v FROM {$wpdb->postmeta} ORDER BY meta_id" ) as $r ) {
		$out[ "meta {$r->post_id} {$r->meta_key}" ] = $r->v;
	}
	foreach ( $wpdb->get_results( "SELECT term_id, name, slug FROM {$wpdb->terms} ORDER BY term_id" ) as $r ) {
		$out[ "term {$r->term_id}" ] = md5( wp_json_encode( $r ) );
	}
	foreach ( $wpdb->get_results( "SELECT option_name, md5(option_value) v FROM {$wpdb->options} WHERE option_name NOT LIKE '\_transient%' AND option_name NOT LIKE '\_site\_transient%' AND option_name <> 'cron' ORDER BY option_name" ) as $r ) {
		$out[ "option {$r->option_name}" ] = $r->v;
	}
	return $out;
};
$changed = static function ( array $a, array $b ) {
	return array_keys( array_merge( array_diff_assoc( $a, $b ), array_diff_assoc( $b, $a ) ) );
};

$out = array( 'wpml' => Wpml::activo() );
if ( $out['wpml'] ) {
	// The test WordPress has es + en (tests/wp/setup-wpml.php); the seed is es + ca.
	global $sitepress, $wpdb;
	( new WPML_Installation( $wpdb, $sitepress ) )->set_active_languages( array( 'es', 'en', 'ca' ) );
	$sitepress->set_setting( 'existing_content_language_verified', 0, true );
	$out['activos'] = array_keys( $sitepress->get_active_languages( true ) );
}

try {
	// 1. Dry run on an empty site: says what it would do, writes nothing.
	$before          = $snapshot();
	$r               = $run( array( 'seco' => true ) );
	$out['seco1']    = array( $r['resumen'], $changed( $before, $snapshot() ) );

	// 2. Seeding.
	$r               = $run( array( 'activar_idioma' => true ) );
	$p               = $page( 'inicio' );
	$logo            = get_posts( array( 'name' => 'marca-logo-png', 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => 1, 'suppress_filters' => true ) );
	$nav             = get_posts( array( 'name' => 'primary', 'post_type' => 'wp_navigation', 'post_status' => 'any', 'numberposts' => 1, 'suppress_filters' => true ) );
	$post            = get_posts( array( 'name' => 'bienvenida', 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => 1, 'suppress_filters' => true ) );
	$cat             = get_term_by( 'slug', 'avisos', 'category' );
	$out['siembra']  = array(
		'resumen'      => $r['resumen'],
		'conflictos'   => $r['conflictos'],
		'pagina'       => $p ? array( $p->post_status, $p->post_title, false !== strpos( $p->post_content, 'Hola, mundo' ), $p->post_excerpt ) : null,
		'medio'        => $logo ? array( $logo[0]->ID, false !== strpos( $p->post_content, (string) wp_get_attachment_url( $logo[0]->ID ) ), false !== strpos( $p->post_content, '"id":' . $logo[0]->ID ) ) : null,
		'opcion'       => get_option( 'blogname' ),
		'portada'      => array( get_option( 'show_on_front' ), (int) get_option( 'page_on_front' ) === ( $p ? $p->ID : -1 ), (int) get_option( 'site_logo' ) === ( $logo ? $logo[0]->ID : -1 ) ),
		'menu'         => $nav ? array( false !== strpos( $nav[0]->post_content, '"id":' . $p->ID ), false !== strpos( $nav[0]->post_content, '"kind":"taxonomy"' ) ) : null,
		'coleccion'    => $post ? array( $post[0]->post_title, (int) get_post_thumbnail_id( $post[0]->ID ) === ( $logo ? $logo[0]->ID : -1 ), wp_get_object_terms( $post[0]->ID, 'category', array( 'fields' => 'slugs' ) ), false !== strpos( $post[0]->post_content, 'categoría ' . ( $cat ? $cat->term_id : 'x' ) . '.' ) ) : null,
		'huella'       => $p ? '' !== get_post_meta( $p->ID, '_semilla_huella', true ) : false,
	);
	if ( $out['wpml'] ) {
		$ca_id = Wpml::pareja( 'post', 'page', $p->ID, 'ca' );
		$ca    = get_post( $ca_id );
		$nav_ca = $nav ? Wpml::pareja( 'post', 'wp_navigation', $nav[0]->ID, 'ca' ) : 0;
		$post_ca = $post ? Wpml::pareja( 'post', 'post', $post[0]->ID, 'ca' ) : 0;
		$cat_ca  = $cat ? Wpml::pareja( 'term', 'category', $cat->term_id, 'ca' ) : 0;
		// With SQL: WPML's filters (get_term, wp_get_object_terms) answer in the CURRENT language.
		$ca_terms  = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT tt.term_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id WHERE r.object_id = %d AND tt.taxonomy = 'category'", $post_ca ) ) );
		$ca_slug   = $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->terms} WHERE term_id = %d", $cat_ca ) );
		$out['ca'] = array(
			'pagina'    => $ca ? array( $ca->post_name, $ca->post_title, false !== strpos( $ca->post_content, 'Hola, món' ), $ca->post_excerpt, Wpml::idioma_de( 'page', $ca_id ) ) : null,
			'menu'      => $nav_ca ? array( get_post_field( 'post_name', $nav_ca ), false !== strpos( get_post_field( 'post_content', $nav_ca ), '"id":' . $ca_id ), false !== strpos( get_post_field( 'post_content', $nav_ca ), '"id":' . $cat_ca ) ) : null,
			'coleccion' => $post_ca ? array( get_post_field( 'post_title', $post_ca ), $ca_terms === array( $cat_ca ), false !== strpos( get_post_field( 'post_content', $post_ca ), 'categoria ' . $cat_ca . '.' ) ) : null,
			'termino'   => $ca_slug,
			'paso1'     => (int) $GLOBALS['sitepress']->get_setting( 'existing_content_language_verified' ),
		);
	}

	// 3. Seeding again: nothing new, nothing in conflict.
	$r              = $run( array( 'activar_idioma' => true ) );
	$out['otra_vez'] = array( $r['resumen'], $r['conflictos'] );
	// The second run may still rewrite a menu: the links changed when WPML finished its wizard.
	$r              = $run( array( 'activar_idioma' => true ) );
	$out['tercera'] = array( $r['resumen'], $r['conflictos'] );

	// 4. Edited in the admin, then seeded again: not overwritten.
	wp_update_post( array( 'ID' => $p->ID, 'post_content' => '<!-- wp:paragraph --><p>Editado a mano</p><!-- /wp:paragraph -->' ) );
	update_option( 'blogname', 'Cambiado en el panel' );
	$r                = $run( array() );
	$out['editada']   = array( count( $r['conflictos'] ), false !== strpos( get_post_field( 'post_content', $p->ID ), 'Editado a mano' ), get_option( 'blogname' ), $r['conflictos'] );

	// 5. A dry run with --pisar after editing: still writes nothing.
	$before          = $snapshot();
	$r               = $run( array( 'seco' => true, 'pisar' => array( 'inicio', 'ajustes' ) ) );
	$out['seco2']    = array( $changed( $before, $snapshot() ), false !== strpos( get_post_field( 'post_content', $p->ID ), 'Editado a mano' ) );

	// 6. --pisar: the seed wins again.
	$r              = $run( array( 'pisar' => array( 'inicio', 'ajustes' ) ) );
	$out['pisada']  = array( count( $r['conflictos'] ), false !== strpos( get_post_field( 'post_content', $p->ID ), 'Hola, mundo' ), get_option( 'blogname' ) );
} catch ( Throwable $e ) {
	$out['error'] = $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine();
}
$out['log'] = $log;
echo "\n@@SEMBRAR@@" . wp_json_encode( $out ) . "\n";
