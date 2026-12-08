<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * FINGERPRINTS (huellas): what keeps a seed from overwriting what was edited
 * in the admin. After writing an entry (or a group of settings) Sembrador
 * stores the fingerprint of how it was LEFT in the database; before writing it
 * again it compares the stored one with the current one. Different: someone
 * edited it since, and it is not touched unless --pisar names it.
 *
 * The SAME keys as the sites' idiomas.php (meta _semilla_huella, option
 * semilla_huellas, the four groups), on purpose: a site loaded with cargar.mjs
 * moves to «wp estrategia sembrar» and its stored fingerprints keep working.
 * The computation is NOT always the same, and the pilot of
 * a client site's repo (03-12-2026) showed it: its idiomas.php does not
 * normalise option values (casar() accepts both forms), and its old load left
 * some entries without a fingerprint (decidir() adopts them when the seed
 * would not change them). The fingerprint is computed on what is STORED,
 * never on what is sent: WordPress rewrites on save (kses, block
 * serialisation, meta sanitising) and a fingerprint of the input would never
 * match.
 *
 * What goes in an entry's: title, content, excerpt, status, order, parent,
 * its estrategia_web_* meta, template, featured image and terms.
 *
 * The trap (a client site's repo, 25-11-2026): option scalars go in as TEXT. A
 * value just written stays in the request's cache as an integer (40) and is
 * read back from the database as text («40»): same option, other fingerprint,
 * and the front page showed as «edited in the admin» with nobody touching it.
 * A site whose stored fingerprint was made without this (a client site's repo
 * until it moves) used to get false conflicts on «ajustes» and «portada» the
 * first time; since 2.23.1 casar() takes that old form as untouched.
 */
final class Huellas {

	const META   = '_semilla_huella';
	const OPCION = 'semilla_huellas';

	/** The settings each option fingerprint protects. */
	const GRUPOS = array(
		'ajustes' => array( 'blogname', 'blogdescription', 'estrategia_web_site' ),
		'redes'   => array( 'estrategia_web_social_links' ),
		'negocio' => array( 'estrategia_web_local_business_type' ),
		'portada' => array( 'show_on_front', 'page_on_front', 'wp_page_for_privacy_policy', 'site_logo', 'site_icon' ),
	);

	public static function normalizar( $v ) {
		if ( is_array( $v ) ) {
			return array_map( array( self::class, 'normalizar' ), $v );
		}
		return is_scalar( $v ) ? (string) $v : $v;
	}

	/**
	 * The meta and the terms are read from the TABLES, not with get_post_meta()
	 * and wp_get_object_terms(): with WPML, those answer in the CURRENT language
	 * (the featured image of a Catalan post read from Spanish was null, its term
	 * the Spanish one), so a fingerprint saved during the «idiomas» phase never
	 * matched again (WP-CLI in Playground, 03-12-2026). Same values and order
	 * (meta by meta_id, terms by name) as those functions give in the main
	 * language, so fingerprints saved by the sites' idiomas.php still match.
	 */
	public static function de_entrada( \WP_Post $p ): string {
		global $wpdb;
		$meta = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $p->ID ) ) as $row ) {
			if ( 0 === strpos( (string) $row->meta_key, 'estrategia_web_' ) || in_array( $row->meta_key, array( '_wp_page_template', '_thumbnail_id' ), true ) ) {
				$meta[ $row->meta_key ][] = $row->meta_value;
			}
		}
		ksort( $meta );
		$terms = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE r.object_id = %d ORDER BY t.name ASC", $p->ID ) ) );
		return md5( (string) wp_json_encode( array( $p->post_title, $p->post_content, $p->post_excerpt, $p->post_status, $p->menu_order, $p->post_parent, $meta, $terms ) ) );
	}

	public static function de_grupo( string $grupo ): string {
		return self::de_valores( self::valores( $grupo ) );
	}

	/** The group's options as stored. */
	private static function valores( string $grupo ): array {
		return array_map( array( self::class, 'opcion' ), self::GRUPOS[ $grupo ] ?? array() );
	}

	/** The fingerprint of some option values: normalised (ours), or as they are (the old idiomas.php). */
	public static function de_valores( array $valores, bool $normalizar = true ): string {
		return md5( (string) wp_json_encode( $normalizar ? self::normalizar( $valores ) : $valores ) );
	}

	/**
	 * The current fingerprint of option values, to compare with the stored one:
	 * computed BOTH ways, and the one the stored fingerprint matches wins.
	 *
	 * Why both (a client site's repo, 03-12-2026): its idiomas.php fingerprints
	 * the values as get_option() gives them, without semilla_huella_normalizar()
	 * (a client site's has it). They differ wherever a value is not text — the
	 * booleans of estrategia_web_site («ajustes»), an option that does not
	 * exist (false, e.g. site_icon, in «portada») — so a site loaded with that
	 * copy showed «edited in the admin» with nobody touching it. Accepting the
	 * old form as «untouched» costs nothing: an edit changes both. And it heals
	 * itself: guardar_opciones() saves the NEW form after seeding the group, so
	 * the old one is only ever matched once per site.
	 * No match (edited, or no fingerprint): the new form, the one that is saved.
	 */
	public static function casar( string $guardada, array $valores ): string {
		$nueva = self::de_valores( $valores );
		return '' !== $guardada && $guardada !== $nueva && self::de_valores( $valores, false ) === $guardada ? $guardada : $nueva;
	}

	/**
	 * An option as STORED, read from the table and not with get_option(). The
	 * trap (Playground with WPML String Translation, 03-12-2026): right after
	 * update_option( 'blogname' ), get_option() still answered the OLD name
	 * for the rest of the request (WPML keeps its own copy of the strings it
	 * translates), so the fingerprint saved was of the old value and the next
	 * seeding saw «edited in the admin» with nobody touching it. In the main
	 * language and a fresh request both read the same, so a fingerprint saved
	 * by the sites' idiomas.php still matches.
	 */
	public static function opcion( string $name ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		return null === $raw ? false : maybe_unserialize( $raw );
	}

	/** [ stored, current ] of an entry. */
	public static function entrada( int $id ): array {
		$p = get_post( $id );
		return array( (string) get_post_meta( $id, self::META, true ), $p ? self::de_entrada( $p ) : '' );
	}

	/** [ stored, current ] of a settings group. */
	public static function grupo( string $grupo ): array {
		$guardada = (string) ( ( (array) get_option( self::OPCION, array() ) )[ $grupo ] ?? '' );
		return array( $guardada, self::casar( $guardada, self::valores( $grupo ) ) );
	}

	public static function guardar_entrada( int $id ): void {
		$p = get_post( $id );
		if ( $p ) {
			update_post_meta( $id, self::META, self::de_entrada( $p ) );
		}
	}

	public static function guardar_grupo( string $grupo ): void {
		$all            = (array) get_option( self::OPCION, array() );
		$all[ $grupo ]  = self::de_grupo( $grupo );
		update_option( self::OPCION, $all, false );
	}

	/**
	 * May the seed write over it? Stored fingerprint equal to the current one:
	 * yes. Different: no (edited in the admin) unless --pisar names $clave.
	 * No stored fingerprint: yes if the seed would not change it ($cambia
	 * false: it is ADOPTED, and the caller saves its fingerprint), on a local
	 * WordPress (there the seed made it) or with --pisar; otherwise it counts
	 * as made by hand.
	 *
	 * Adopting (2.23.1, a client site's repo): its old load left the forms
	 * without a fingerprint, and the first seeding asked --pisar for forms
	 * nobody had touched. Only WITHOUT a fingerprint: one that exists and
	 * differs stays a CONFLICTO even if the seed's fields are equal, because
	 * the edit may be in what the seed does not write (a term, a meta), and
	 * adopting would let the next seed change overwrite it.
	 *
	 * @return array{0:bool,1:string} [ write, why not ]
	 */
	public static function decidir( string $guardada, string $actual, string $clave, array $pisar, bool $local, bool $cambia = true ): array {
		if ( '' !== $guardada && $guardada === $actual ) {
			return array( true, '' );
		}
		if ( '' === $guardada && ! $cambia ) {
			return array( true, '' );
		}
		if ( in_array( $clave, $pisar, true ) || ( '' === $guardada && $local ) ) {
			return array( true, '' );
		}
		return array( false, '' !== $guardada ? 'editado en el panel después de la última siembra' : 'sin huella (cargado antes del 07-10-2026 o hecho a mano)' );
	}
}
