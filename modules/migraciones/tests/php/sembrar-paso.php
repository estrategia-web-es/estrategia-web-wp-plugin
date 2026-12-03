<?php
/**
 * One step of tests/sembrar-playground.mjs, a runPHP step of its blueprint
 * with $argv = array( '', '<step>' ); writes /ewout/<step>.json.
 *
 * The «wp estrategia sembrar» commands run in between, each as its own
 * request, through the real WP-CLI (wp-cli.phar): this file only prepares
 * and LOOKS.
 * It reads with SQL, not get_option()/get_posts(): WPML answers those from
 * caches and in the current language (see the module's header).
 */
require '/wordpress/wp-load.php';
wp_set_current_user( 1 );
global $wpdb;

$step = $argv[1] ?? '';
$out  = array();

/** What a dry run must not change: posts, postmeta, terms, options (minus transients and cron). */
function ew_snapshot(): array {
	global $wpdb;
	$s = array();
	foreach ( $wpdb->get_results( "SELECT ID, post_name, post_status, post_modified, md5(post_content) c FROM {$wpdb->posts} ORDER BY ID" ) as $r ) {
		$s[ "post {$r->ID}" ] = md5( wp_json_encode( $r ) );
	}
	foreach ( $wpdb->get_results( "SELECT post_id, meta_key, md5(meta_value) v FROM {$wpdb->postmeta} ORDER BY meta_id" ) as $r ) {
		$s[ "meta {$r->post_id} {$r->meta_key}" ] = $r->v;
	}
	foreach ( $wpdb->get_results( "SELECT term_id, name, slug FROM {$wpdb->terms} ORDER BY term_id" ) as $r ) {
		$s[ "term {$r->term_id}" ] = md5( wp_json_encode( $r ) );
	}
	// Only the options sembrar writes: every request of a WordPress with WPML writes
	// its own (_icl_cache, the installer's, rewrite_rules…), seeding or not (measured 03-12-2026).
	$mine = array( 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy', 'site_logo', 'site_icon', 'posts_per_page', 'semilla_huellas' );
	foreach ( $wpdb->get_results( "SELECT option_name, md5(option_value) v FROM {$wpdb->options} WHERE option_name LIKE 'estrategia\_web\_%' OR option_name IN ('" . implode( "','", $mine ) . "') ORDER BY option_name" ) as $r ) {
		$s[ "option {$r->option_name}" ] = $r->v;
	}
	if ( isset( $GLOBALS['sitepress'] ) ) {
		foreach ( $wpdb->get_results( "SELECT element_type, element_id, trid, language_code FROM {$wpdb->prefix}icl_translations WHERE element_type LIKE 'post\_%' OR element_type LIKE 'tax\_%' ORDER BY translation_id" ) as $r ) {
			$s[ "icl {$r->element_type} {$r->element_id}" ] = "{$r->trid} {$r->language_code}";
		}
	}
	return $s;
}
function ew_changed( string $file ): array {
	$a = json_decode( (string) file_get_contents( "/ewout/{$file}" ), true );
	$b = ew_snapshot();
	return array_keys( array_merge( array_diff_assoc( $a, $b ), array_diff_assoc( $b, $a ) ) );
}
function ew_opt( string $name ) {
	global $wpdb;
	return maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ) );
}
function ew_post( string $type, string $slug ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_title, post_status, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status <> 'trash' ORDER BY ID LIMIT 1", $type, $slug ) );
}
function ew_pair( string $etype, int $id, string $lang ): int {
	global $wpdb;
	$trid = $wpdb->get_var( $wpdb->prepare( "SELECT trid FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND element_id = %d", $etype, $id ) );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND trid = %d AND language_code = %s", $etype, $trid, $lang ) );
}

switch ( $step ) {
	case 'inicio':
		$out['wpml']    = isset( $GLOBALS['sitepress'] );
		$out['modulos'] = \EstrategiaWeb\Modules::is_active( 'migraciones' );
		file_put_contents( '/ewout/s0.json', wp_json_encode( ew_snapshot() ) );
		break;

	case 'seco1':
		$out['cambios'] = ew_changed( 's0.json' );
		break;

	case 'siembra':
		$p    = ew_post( 'page', 'inicio' );
		$logo = ew_post( 'attachment', 'marca-logo-png' );
		$nav  = ew_post( 'wp_navigation', 'primary' );
		$post = ew_post( 'post', 'bienvenida' );
		$cat  = (int) $wpdb->get_var( "SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'category' AND t.slug = 'avisos'" );
		$out  = array(
			'pagina'    => $p ? array( $p->post_status, $p->post_title, false !== strpos( $p->post_content, 'Hola, mundo' ), $p->post_excerpt ) : null,
			'medio'     => $p && $logo ? array( false !== strpos( $p->post_content, (string) wp_get_attachment_url( (int) $logo->ID ) ), false !== strpos( $p->post_content, '"id":' . $logo->ID ) ) : null,
			'opcion'    => ew_opt( 'blogname' ),
			'portada'   => array( ew_opt( 'show_on_front' ), (int) ew_opt( 'page_on_front' ) === (int) ( $p->ID ?? -1 ), (int) ew_opt( 'site_logo' ) === (int) ( $logo->ID ?? -1 ) ),
			'menu'      => $nav ? array( false !== strpos( $nav->post_content, '"id":' . $p->ID ), false !== strpos( $nav->post_content, '"kind":"taxonomy"' ) ) : null,
			'coleccion' => $post ? array( $post->post_title, (int) get_post_meta( (int) $post->ID, '_thumbnail_id', true ) === (int) ( $logo->ID ?? -1 ), false !== strpos( $post->post_content, "categoría {$cat}." ) ) : null,
			'huella'    => $p && '' !== get_post_meta( (int) $p->ID, '_semilla_huella', true ),
		);
		if ( isset( $GLOBALS['sitepress'] ) ) {
			$ca      = ew_pair( 'post_page', (int) $p->ID, 'ca' );
			$cap     = $ca ? get_post( $ca ) : null;
			$cat_tt  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $cat ) );
			$cat_ca  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", ew_pair( 'tax_category', $cat_tt, 'ca' ) ) );
			$nav_ca  = $nav ? ew_pair( 'post_wp_navigation', (int) $nav->ID, 'ca' ) : 0;
			$post_ca = $post ? ew_pair( 'post_post', (int) $post->ID, 'ca' ) : 0;
			$out['ca'] = array(
				'pagina'    => $cap ? array( $cap->post_name, $cap->post_title, false !== strpos( $cap->post_content, 'Hola, món' ), $cap->post_excerpt ) : null,
				'menu'      => $nav_ca ? array( get_post_field( 'post_name', $nav_ca ), false !== strpos( get_post_field( 'post_content', $nav_ca ), '"id":' . $ca ), false !== strpos( get_post_field( 'post_content', $nav_ca ), '"id":' . $cat_ca ) ) : null,
				'coleccion' => $post_ca ? array( get_post_field( 'post_title', $post_ca ), false !== strpos( get_post_field( 'post_content', $post_ca ), "categoria {$cat_ca}." ) ) : null,
				'termino'   => $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->terms} WHERE term_id = %d", $cat_ca ) ),
				'paso1'     => (int) ( ew_opt( 'icl_sitepress_settings' )['existing_content_language_verified'] ?? 0 ),
			);
		}
		// And now someone edits in the admin: the page and the site's name.
		wp_update_post( array( 'ID' => (int) $p->ID, 'post_content' => '<!-- wp:paragraph --><p>Editado a mano</p><!-- /wp:paragraph -->' ) );
		update_option( 'blogname', 'Cambiado en el panel' );
		break;

	case 'editada':
		$p              = ew_post( 'page', 'inicio' );
		$out['editada'] = array( false !== strpos( $p->post_content, 'Editado a mano' ), ew_opt( 'blogname' ) );
		file_put_contents( '/ewout/s1.json', wp_json_encode( ew_snapshot() ) );
		break;

	case 'seco2':
		$out['cambios'] = ew_changed( 's1.json' );
		break;

	case 'pisada':
		$p             = ew_post( 'page', 'inicio' );
		$out['pisada'] = array( false !== strpos( $p->post_content, 'Hola, mundo' ), ew_opt( 'blogname' ) );
		break;
}
file_put_contents( "/ewout/{$step}.json", wp_json_encode( $out ) );
echo "paso {$step}: ok\n";
