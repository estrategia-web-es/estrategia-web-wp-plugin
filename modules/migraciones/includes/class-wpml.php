<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * What of WPML the «idiomas» phase needs, inside WordPress. It is the sites'
 * idiomas.php (semilla/v1/idiomas, the copy in the first site's repo, which is the
 * union of the four) without the REST route around it: here there is no HTTP,
 * Sembrador calls it directly.
 *
 * - estado():   WPML or not, default and active languages, wizard finished,
 *               how each type is translated.
 * - pareja():   the translation of an element into a language, by its trid
 *               (not by slug: someone may change the translated slug in the
 *               admin, the trid does not change).
 * - modos():    which types and taxonomies WPML translates.
 * - enlazar():  puts the translation in its language with the trid of the
 *               original, and marks it «edited by hand» (a_mano()).
 * - a_mano():   that mark on EVERY translation the seed wrote (it has a
 *               fingerprint). Why (a client site, 17-10-2026): once WPML has
 *               read its block configuration, saving the original REWRITES a
 *               «complete» translation with the original's content; only one
 *               marked as written by hand is spared. So it is called before
 *               writing anything.
 * - cadena():   a String Translation string and its translation (the tagline
 *               is «WP» / «Tagline»).
 * - activar():  finishes WPML's wizard AND sets existing_content_language_verified
 *               = 1, the mark of the wizard's STEP 1 that finish_installation()
 *               does not set. Without it WPML does not hook its public filters:
 *               the front page is not translated and /ca/ redirects to
 *               /ca/<front page slug>/ (a client site, production, until
 *               24-10-2026; web-nueva.md §5). Idempotent.
 *
 * How to maintain: whoever touches the «idiomas» phase. The traps:
 * WPML_Installation and verify_post_translations are WPML internals (5.0.2):
 * if a version changes them, the seed stops with PHP's error, it does not go
 * on half-way. A term is asked for by term_id but WPML keys it by
 * term_taxonomy_id: the conversion is here. Rows are read from the table, not
 * through WPML's filters, which answer from a per-request cache that does not
 * see a row written a moment before (06-10-2026).
 */
final class Wpml {

	public static function activo(): bool {
		return isset( $GLOBALS['sitepress'] ) && is_object( $GLOBALS['sitepress'] ) && class_exists( '\SitePress' ) && $GLOBALS['sitepress'] instanceof \SitePress;
	}

	private static function sp() {
		return $GLOBALS['sitepress'];
	}

	public static function estado(): array {
		if ( ! self::activo() ) {
			return array( 'wpml' => false );
		}
		$sp = self::sp();
		return array(
			'wpml'       => true,
			'defecto'    => $sp->get_default_language(),
			'activos'    => array_keys( (array) $sp->get_active_languages( true ) ),
			'completo'   => (bool) $sp->get_setting( 'setup_complete' ),
			'url'        => (int) $sp->get_setting( 'language_negotiation_type' ),
			'tipos'      => (array) $sp->get_setting( 'custom_posts_sync_option', array() ),
			'taxonomias' => (array) $sp->get_setting( 'taxonomies_sync_option', array() ),
		);
	}

	/** @return array{0:string,1:int} [ element_type, element_id ] */
	public static function elemento( string $clase, string $tipo, int $id ): array {
		if ( 'term' === $clase ) {
			// With SQL: with WPML switched to another language, get_term() hands
			// back THAT language's translation of the term (Playground, 03-12-2026:
			// the pair was then itself, and «not found»).
			global $wpdb;
			$ttid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", $id, $tipo ) );
			if ( ! $ttid ) {
				throw new \RuntimeException( esc_html( "no existe el término {$id} de {$tipo}" ) );
			}
			return array( 'tax_' . $tipo, $ttid );
		}
		if ( ! get_post( $id ) ) {
			throw new \RuntimeException( esc_html( "no existe el post {$id}" ) );
		}
		return array( 'post_' . $tipo, $id );
	}

	public static function fila( string $etype, int $eid ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT trid, language_code FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND element_id = %d", $etype, $eid ) );
	}

	/** The language of a post (its row), or '' with no row. */
	public static function idioma_de( string $tipo, int $id ): string {
		$f = self::fila( 'post_' . $tipo, $id );
		return $f ? (string) $f->language_code : '';
	}

	public static function a_mano_uno( int $post_id ): bool {
		if ( ! class_exists( '\WPML_PB_Last_Translation_Edit_Mode' ) ) {
			return false;
		}
		if ( ! \WPML_PB_Last_Translation_Edit_Mode::is_native_editor( $post_id ) ) {
			\WPML_PB_Last_Translation_Edit_Mode::set_native_editor( $post_id );
		}
		return true;
	}

	private static function en_idioma( string $etype, int $trid, string $lang ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT element_id FROM {$wpdb->prefix}icl_translations WHERE element_type = %s AND trid = %d AND language_code = %s", $etype, $trid, $lang ) );
	}

	private static function refrescar(): void {
		foreach ( array( 'wpml_post_translations', 'wpml_term_translations' ) as $global ) {
			if ( isset( $GLOBALS[ $global ] ) && method_exists( $GLOBALS[ $global ], 'reload' ) ) {
				$GLOBALS[ $global ]->reload();
			}
		}
		if ( function_exists( 'icl_cache_clear' ) ) {
			icl_cache_clear();
		}
		wp_cache_flush();
	}

	/**
	 * Puts an element in a language and trid (0: a new one). With WPML's own
	 * action first; if the row is not there afterwards (terms of a taxonomy just
	 * made translatable, 06-10-2026: the action writes nothing and gives no
	 * error), writes it in the table as WPML does when it sets up a site.
	 */
	private static function poner( string $etype, int $eid, int $trid, string $lang, ?string $source ): int {
		global $wpdb;
		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => $eid,
				'element_type'         => $etype,
				'trid'                 => $trid ? $trid : false,
				'language_code'        => $lang,
				'source_language_code' => $source,
			)
		);
		self::refrescar();
		$fila = self::fila( $etype, $eid );
		if ( $fila && $fila->trid && $fila->language_code === $lang && ( ! $trid || (int) $fila->trid === $trid ) ) {
			return (int) $fila->trid;
		}
		$table = $wpdb->prefix . 'icl_translations';
		$trid  = $trid ? $trid : 1 + (int) $wpdb->get_var( "SELECT MAX(trid) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->delete( $table, array( 'element_type' => $etype, 'element_id' => $eid ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE element_type = %s AND trid = %d AND language_code = %s", $etype, $trid, $lang ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->insert(
			$table,
			array(
				'element_type'         => $etype,
				'element_id'           => $eid,
				'trid'                 => $trid,
				'language_code'        => $lang,
				'source_language_code' => $source,
			)
		);
		self::refrescar();
		return $trid;
	}

	/** The translation of an element into $lang: its id (term_id for a term), or 0. */
	public static function pareja( string $clase, string $tipo, int $id, string $lang ): int {
		list( $etype, $eid ) = self::elemento( $clase, $tipo, $id );
		$fila                = self::fila( $etype, $eid );
		if ( ! $fila || ! $fila->trid ) {
			return 0;
		}
		$found = self::en_idioma( $etype, (int) $fila->trid, $lang );
		$found = $found === $eid ? 0 : $found;
		if ( $found && 'term' === $clase ) {
			// With SQL: get_term_by() goes through WPML's language filter and does
			// not see the term of another language (Playground, 03-12-2026: the
			// pair was never found and it was «adopted» again on every run).
			global $wpdb;
			$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $found ) );
		}
		return $found;
	}

	/** @return string[] what changed */
	public static function modos( array $tipos, array $taxonomias ): array {
		$sp      = self::sp();
		$cambios = array();
		foreach ( array( 'custom_posts_sync_option' => $tipos, 'taxonomies_sync_option' => $taxonomias ) as $setting => $want ) {
			$actual = (array) $sp->get_setting( $setting, array() );
			foreach ( $want as $nombre => $modo ) {
				$antes = isset( $actual[ $nombre ] ) ? (int) $actual[ $nombre ] : null;
				if ( $antes === (int) $modo ) {
					continue;
				}
				$actual[ $nombre ] = (int) $modo;
				$cambios[]         = "{$nombre}: " . ( null === $antes ? '—' : $antes ) . " → {$modo}";
			}
			$sp->set_setting( $setting, $actual );
		}
		$sp->save_settings();
		foreach ( $tipos as $nombre => $modo ) {
			if ( $modo ) {
				$sp->verify_post_translations( $nombre );
			}
		}
		foreach ( $taxonomias as $nombre => $modo ) {
			if ( $modo ) {
				$sp->verify_taxonomy_translations( $nombre );
			}
		}
		return $cambios;
	}

	public static function enlazar( string $clase, string $tipo, int $origen, int $traduccion, string $lang ): int {
		list( $etype, $o ) = self::elemento( $clase, $tipo, $origen );
		list( , $t )       = self::elemento( $clase, $tipo, $traduccion );
		$defecto           = self::sp()->get_default_language();
		$fila              = self::fila( $etype, $o );
		$trid              = ( $fila && $fila->trid ) ? (int) $fila->trid : self::poner( $etype, $o, 0, $defecto, null );
		self::poner( $etype, $t, $trid, $lang, $defecto );
		$check = self::fila( $etype, $t );
		if ( ! $check || (int) $check->trid !== $trid || $check->language_code !== $lang ) {
			throw new \RuntimeException( esc_html( "{$etype} {$t} no quedó enlazado con {$o} (trid {$trid}; tiene " . wp_json_encode( $check ) . ')' ) );
		}
		if ( 'post' === $clase ) {
			self::a_mano_uno( $t );
		}
		return $trid;
	}

	/** @return int[] the translations marked now */
	public static function a_mano(): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			"SELECT t.element_id FROM {$wpdb->prefix}icl_translations t
			JOIN {$wpdb->postmeta} m ON m.post_id = t.element_id AND m.meta_key = '_semilla_huella'
			WHERE t.element_type LIKE 'post_%' AND t.source_language_code IS NOT NULL"
		);
		$marcadas = array();
		foreach ( $ids as $id ) {
			if ( class_exists( '\WPML_PB_Last_Translation_Edit_Mode' ) && ! \WPML_PB_Last_Translation_Edit_Mode::is_native_editor( (int) $id ) && self::a_mano_uno( (int) $id ) ) {
				$marcadas[] = (int) $id;
			}
		}
		return $marcadas;
	}

	public static function cadena( string $contexto, string $nombre, string $valor, string $lang, string $traduccion ): void {
		if ( ! function_exists( 'icl_add_string_translation' ) ) {
			throw new \RuntimeException( 'falta WPML String Translation para traducir el lema' );
		}
		icl_register_string( $contexto, $nombre, $valor, false, self::sp()->get_default_language() );
		$string_id = icl_get_string_id( $valor, $contexto, $nombre );
		if ( ! $string_id ) {
			throw new \RuntimeException( esc_html( "no se pudo registrar la cadena {$contexto} / {$nombre}" ) );
		}
		icl_add_string_translation( $string_id, $lang, $traduccion, ICL_TM_COMPLETE );
	}

	/** @return array{0:bool,1:bool} [ something changed, step-1 mark set now ] */
	public static function activar(): array {
		global $wpdb;
		$sp    = self::sp();
		$marca = ! $sp->get_setting( 'existing_content_language_verified' );
		if ( $marca ) {
			$sp->set_setting( 'existing_content_language_verified', 1, true );
		}
		if ( $sp->get_setting( 'setup_complete' ) ) {
			return array( $marca, $marca );
		}
		( new \WPML_Installation( $wpdb, $sp ) )->finish_installation();
		return array( true, $marca );
	}

	public static function cambiar_idioma( ?string $lang ): void {
		if ( self::activo() ) {
			do_action( 'wpml_switch_language', $lang );
		}
	}
}
