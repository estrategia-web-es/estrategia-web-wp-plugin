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
// Huellas only loads under WP-CLI (module.php); these steps are plain requests.
require_once dirname( __DIR__, 2 ) . '/includes/class-huellas.php';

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
		// The translated child page (19-12-2026): under the translated parent, linked at its real
		// address, and the front page's translation with the template its original has stored.
		if ( isset( $GLOBALS['sitepress'] ) ) {
			$srv_ca = (int) ( ew_post( 'page', 'serveis' )->ID ?? 0 );
			$web_ca = ew_post( 'page', 'disseny-web' );
			$want   = rtrim( (string) ew_opt( 'home' ), '/' ) . '/ca/serveis/disseny-web/'; // Not home_url(): WPML rewrites a path that starts with a language.
			$tpl    = static fn( $id ) => $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_page_template'", (int) $id ) );
			$out['ca']['hija']      = $web_ca ? array( (int) get_post_field( 'post_parent', (int) $web_ca->ID ) === $srv_ca && $srv_ca > 0, false !== strpos( (string) get_post_field( 'post_content', $srv_ca ), 'href="' . $want . '"' ) ) : null;
			$out['ca']['href']      = preg_match_all( '/href="([^"]*)"/', (string) get_post_field( 'post_content', $srv_ca ), $m ) ? $m[1] : array();
			$out['ca']['href_want'] = $want;
			$out['ca']['plantilla'] = array( $tpl( $p->ID ), $tpl( $ca ) );
			// Someone edits the Catalan child page in the admin (must be a CONFLICTO, not
			// overwritten); and the Catalan parent page is left as an older seed wrote it,
			// with its fingerprint (must be refreshed with no --pisar).
			if ( $web_ca ) {
				wp_update_post( array( 'ID' => (int) $web_ca->ID, 'post_content' => '<!-- wp:paragraph --><p>Editado a mano</p><!-- /wp:paragraph -->' ) );
			}
			$wpdb->update( $wpdb->posts, array( 'post_content' => '<!-- wp:paragraph --><p>Text vell</p><!-- /wp:paragraph -->' ), array( 'ID' => $srv_ca ) );
			clean_post_cache( $srv_ca );
			\EstrategiaWeb\Migraciones\Huellas::guardar_entrada( $srv_ca );
		}
		// And now someone edits in the admin: the page and the site's name.
		wp_update_post( array( 'ID' => (int) $p->ID, 'post_content' => '<!-- wp:paragraph --><p>Editado a mano</p><!-- /wp:paragraph -->' ) );
		update_option( 'blogname', 'Cambiado en el panel' );
		break;

	// Right after the FIRST seeding on the empty site: the pilot's cases (lacasadelossmith-web, 03-12-2026).
	case 'piloto':
		$logo = ew_post( 'attachment', 'marca-logo-png' );
		$trab = ew_post( 'eweb_portfolio', 'trabajo-uno' );
		$term = $wpdb->get_row( "SELECT t.term_id, t.name FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'eweb_portfolio_category' AND t.slug = 'pre-post'" );
		$out  = array(
			'entorno'     => wp_get_environment_type(),
			// 4. The type the «tipos» phase creates, used by «colecciones» in the same run.
			'una_siembra' => array( $trab ? $trab->post_title : null, $trab && (int) get_post_meta( (int) $trab->ID, '_thumbnail_id', true ) === (int) $logo->ID, $term ? $term->name : null ),
		);
		// 1. What WPML does when a Catalan entry gets a photo: a Catalan COPY of the
		// attachment, same slug, a translation of the original; the Catalan entry
		// points at it. Made by hand: the WPML copy of the workbench does not
		// duplicate media on its own. Its fingerprint is saved again, as the
		// seeding's own save would have left it.
		if ( isset( $GLOBALS['sitepress'] ) ) {
			global $sitepress;
			$copia = wp_insert_attachment( array( 'post_title' => $logo->post_title, 'post_mime_type' => get_post_mime_type( (int) $logo->ID ), 'post_status' => 'inherit' ), (string) get_attached_file( (int) $logo->ID ) );
			$wpdb->update( $wpdb->posts, array( 'post_name' => 'marca-logo-png' ), array( 'ID' => $copia ) );
			// The language rows by SQL: this WPML does not translate attachments
			// (sitepress' own calls leave no row), the sites' does.
			$icl  = "{$wpdb->prefix}icl_translations";
			$wpdb->query( "DELETE FROM {$icl} WHERE element_type = 'post_attachment' AND element_id IN (" . (int) $logo->ID . ',' . (int) $copia . ')' );
			$trid = 1 + (int) $wpdb->get_var( "SELECT MAX(trid) FROM {$icl}" );
			$wpdb->insert( $icl, array( 'element_type' => 'post_attachment', 'element_id' => (int) $logo->ID, 'trid' => $trid, 'language_code' => 'es', 'source_language_code' => null ) );
			$wpdb->insert( $icl, array( 'element_type' => 'post_attachment', 'element_id' => $copia, 'trid' => $trid, 'language_code' => 'ca', 'source_language_code' => 'es' ) );
			$out['filas'] = $wpdb->get_results( $wpdb->prepare( "SELECT element_id, trid, language_code, source_language_code FROM {$icl} WHERE element_type = 'post_attachment' AND trid = %d", $trid ) );
			$ca_ids = array();
			foreach ( array( array( 'post', 'bienvenida' ), array( 'eweb_portfolio', 'trabajo-uno' ) ) as list( $type, $slug ) ) {
				$es = ew_post( $type, $slug );
				$ca = $es ? ew_pair( "post_{$type}", (int) $es->ID, 'ca' ) : 0;
				if ( $ca ) {
					update_post_meta( $ca, '_thumbnail_id', $copia );
					\EstrategiaWeb\Migraciones\Huellas::guardar_entrada( $ca );
					$ca_ids[] = $ca;
				}
			}
			$out['copia'] = array( $copia, $ca_ids );
			file_put_contents( '/ewout/copia.json', wp_json_encode( array( 'logo' => (int) $logo->ID, 'copia' => $copia, 'ca' => $ca_ids ) ) );
		}
		// 2b. The form as the old load left it: no fingerprint.
		$form = ew_post( 'eweb_form', 'contacto' );
		delete_post_meta( (int) $form->ID, '_semilla_huella' );
		// 2a. The settings fingerprints as the sites' idiomas.php made them: get_option(), not normalised.
		$h = (array) get_option( 'semilla_huellas', array() );
		foreach ( array( 'ajustes', 'portada' ) as $g ) {
			$h[ $g ] = md5( wp_json_encode( array_map( 'get_option', \EstrategiaWeb\Migraciones\Huellas::GRUPOS[ $g ] ) ) );
		}
		$out['vieja_distinta'] = $h['ajustes'] !== \EstrategiaWeb\Migraciones\Huellas::de_grupo( 'ajustes' );
		update_option( 'semilla_huellas', $h, false );
		// 5. The front page's original has a template the seed does not name (tabellium.com:
		// WPML copied it onto the translation after its fingerprint was saved). Its own
		// fingerprint saved again, as if the seed had written it.
		$ini = (int) ew_post( 'page', 'inicio' )->ID;
		update_post_meta( $ini, '_wp_page_template', 'default' );
		\EstrategiaWeb\Migraciones\Huellas::guardar_entrada( $ini );
		break;

	// After the next seeding: nothing of that was a conflict, and nothing moved.
	case 'piloto2':
		$c    = json_decode( (string) file_get_contents( '/ewout/copia.json' ), true ) ?: array();
		$logo = (int) ( $c['logo'] ?? ew_post( 'attachment', 'marca-logo-png' )->ID );
		$p    = ew_post( 'page', 'inicio' );
		$out  = array(
			'es'      => array_map( static fn( $x ) => (int) get_post_meta( (int) ew_post( $x[0], $x[1] )->ID, '_thumbnail_id', true ) === $logo, array( array( 'post', 'bienvenida' ), array( 'eweb_portfolio', 'trabajo-uno' ) ) ),
			'portada' => array( (int) ew_opt( 'site_logo' ) === $logo, false !== strpos( $p->post_content, '"id":' . $logo ) ),
			'ca'      => array_map( static fn( $id ) => (int) get_post_meta( (int) $id, '_thumbnail_id', true ) === (int) ( $c['copia'] ?? -1 ), (array) ( $c['ca'] ?? array() ) ),
			'form'    => '' !== get_post_meta( (int) ew_post( 'eweb_form', 'contacto' )->ID, '_semilla_huella', true ),
			'ajustes' => ( (array) ew_opt( 'semilla_huellas' ) )['ajustes'] === \EstrategiaWeb\Migraciones\Huellas::de_grupo( 'ajustes' ),
		);
		break;

	case 'editada':
		$p              = ew_post( 'page', 'inicio' );
		$out['editada'] = array( false !== strpos( $p->post_content, 'Editado a mano' ), ew_opt( 'blogname' ) );
		if ( isset( $GLOBALS['sitepress'] ) ) {
			$out['ca_editada'] = array( false !== strpos( (string) ( ew_post( 'page', 'disseny-web' )->post_content ?? '' ), 'Editado a mano' ), false !== strpos( (string) ( ew_post( 'page', 'serveis' )->post_content ?? '' ), 'El que feim' ) );
		}
		file_put_contents( '/ewout/s1.json', wp_json_encode( ew_snapshot() ) );
		break;

	case 'seco2':
		$out['cambios'] = ew_changed( 's1.json' );
		break;

	case 'pisada':
		$p             = ew_post( 'page', 'inicio' );
		$out['pisada'] = array( false !== strpos( $p->post_content, 'Hola, mundo' ), ew_opt( 'blogname' ) );
		if ( isset( $GLOBALS['sitepress'] ) ) {
			$out['ca_pisada'] = false !== strpos( (string) ( ew_post( 'page', 'disseny-web' )->post_content ?? '' ), 'Webs a mida' );
		}
		break;
}
file_put_contents( "/ewout/{$step}.json", wp_json_encode( $out ) );
echo "paso {$step}: ok\n";
