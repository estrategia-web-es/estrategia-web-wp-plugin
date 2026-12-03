<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * Applies a SEED (a site's starting content, in files) inside WordPress:
 * «wp estrategia sembrar <folder>». The what, why and how to maintain:
 * modules/migraciones/module.php and README.md of the module. The seed's
 * format: README.md, «La semilla».
 *
 * Idempotent: everything is looked up by slug (media by its media_slug()),
 * created if missing, updated if the seed's fingerprint says nobody touched
 * it since (Huellas), and left alone otherwise (CONFLICTO, --pisar to force).
 * With --seco it only reads and says what it would do.
 */
final class Sembrador {

	/** The built-in phases, in order (each uses what the previous ones left). */
	const FASES = array( 'tipos', 'ajustes', 'medios', 'colecciones', 'formularios', 'bloques', 'paginas', 'menus', 'portada', 'cookies', 'idiomas' );

	const LOCK     = 'estrategia_web_sembrar_lock';
	const LOCK_TTL = 900;
	const FORM     = 'eweb_form';

	/** @var Semilla */
	private $s;
	private $seco;
	private $pisar;
	private $fases;
	private $activar;
	private $local;
	private $primera;
	private $decir;

	public $resumen    = array( 'crear' => 0, 'actualizar' => 0, 'igual' => 0 );
	public $conflictos = array();

	private $empresa;
	private $paginas;
	private $media       = null;
	private $media_index = null;
	private $pages       = null;
	private $blocks      = null;
	private $forms       = null;
	private $terms       = array();
	private $markers     = array();
	private $collections = null;

	/**
	 * @param array $opts seco (bool), pisar (string[]), fases (string[]|null: all),
	 *                    activar_idioma (bool), local (bool|null: from wp_get_environment_type()).
	 */
	public function __construct( string $dir, array $opts = array(), ?callable $decir = null ) {
		$this->s       = new Semilla( $dir );
		$this->seco    = ! empty( $opts['seco'] );
		$this->pisar   = array_values( array_filter( (array) ( $opts['pisar'] ?? array() ) ) );
		$this->fases   = $opts['fases'] ?? null;
		$this->activar = ! empty( $opts['activar_idioma'] );
		$this->local   = $opts['local'] ?? in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
		// FIRST SEEDING: never seeded (no option fingerprint at all). The settings
		// always exist (WordPress installs a blogname), so without this a new site
		// would refuse its own name. Only for settings: an ENTRY that exists
		// without a fingerprint was made by hand and still is a CONFLICTO.
		$this->primera = false === get_option( Huellas::OPCION, false );
		$this->decir   = $decir ?? static function ( string $line ) {};
		$this->empresa = $this->s->json( 'empresa.json' );
		$this->paginas = $this->s->json( 'paginas.json' );
	}

	// ------------------------------------------------------------ the run

	/** @return array{resumen:array,conflictos:string[],fases:string[]} */
	public function run(): array {
		$ext   = $this->extensiones();
		$order = array();
		foreach ( self::FASES as $f ) {
			$order[] = $f;
			foreach ( $ext as $name => $fase ) {
				if ( $fase->despues() === $f ) {
					$order[] = $name;
				}
			}
		}
		$wanted  = null === $this->fases ? $order : array_values( $this->fases );
		$unknown = array_diff( $wanted, $order );
		if ( $unknown ) {
			throw new \RuntimeException( 'Fases desconocidas: ' . implode( ', ', $unknown ) . '. Valen: ' . implode( ', ', $order ) );
		}
		if ( ! $this->seco && ! $this->lock() ) {
			throw new \RuntimeException( 'Otra siembra tiene el bloqueo (caduca a los ' . ( self::LOCK_TTL / 60 ) . ' minutos).' );
		}
		$ran = array();
		try {
			$this->as_admin();
			$this->log( ( $this->seco ? 'EN SECO (no se escribe nada) — ' : '' ) . 'Siembra de ' . $this->s->dir() );
			if ( ! $this->seco && Wpml::activo() ) {
				// Before writing ANYTHING in the main language (Wpml::a_mano()).
				$m = Wpml::a_mano();
				if ( $m ) {
					$this->log( '  WPML: ' . count( $m ) . ' traducciones de la siembra marcadas como editadas a mano (#' . implode( ', #', $m ) . ')' );
				}
			}
			foreach ( $order as $f ) {
				if ( ! in_array( $f, $wanted, true ) ) {
					continue;
				}
				$this->log( "\n· {$f}" );
				if ( isset( $ext[ $f ] ) ) {
					$ext[ $f ]->aplicar( $this );
				} else {
					$this->{'fase_' . $f}();
				}
				$ran[] = $f;
			}
		} finally {
			if ( ! $this->seco ) {
				$this->unlock();
			}
		}
		if ( ! $this->seco && ( $this->resumen['crear'] || $this->resumen['actualizar'] ) && function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		return array( 'resumen' => $this->resumen, 'conflictos' => $this->conflictos, 'fases' => $ran );
	}

	/** The seed's own phases: fases/<name>.php, each returning a Fase. */
	private function extensiones(): array {
		$out = array();
		foreach ( $this->s->files( 'fases', '.php' ) as $file ) {
			$name = basename( $file, '.php' );
			if ( in_array( $name, self::FASES, true ) || ! preg_match( '/^[a-z0-9-]+$/', $name ) ) {
				throw new \RuntimeException( "fases/{$file}: el nombre choca con una fase propia o no es [a-z0-9-]" );
			}
			$fase = require $this->s->path( "fases/{$file}" );
			if ( ! $fase instanceof Fase ) {
				throw new \RuntimeException( "fases/{$file} tiene que devolver un objeto que extienda Fase" );
			}
			if ( ! in_array( $fase->despues(), self::FASES, true ) ) {
				throw new \RuntimeException( "fases/{$file}: despues() = «{$fase->despues()}» no es una fase" );
			}
			$out[ $name ] = $fase;
		}
		return $out;
	}

	private function as_admin(): void {
		if ( current_user_can( 'manage_options' ) ) {
			return;
		}
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ID' ) );
		if ( ! $admins ) {
			throw new \RuntimeException( 'No hay ningún administrador con el que sembrar' );
		}
		wp_set_current_user( (int) $admins[0] );
	}

	private function lock(): bool {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		if ( time() - (int) get_option( self::LOCK ) > self::LOCK_TTL ) {
			delete_option( self::LOCK );
			return add_option( self::LOCK, time(), '', false );
		}
		return false;
	}

	private function unlock(): void {
		delete_option( self::LOCK );
	}

	// ------------------------------------------------------------ helpers (also for fases/*.php)

	public function semilla(): Semilla {
		return $this->s;
	}

	public function seco(): bool {
		return $this->seco;
	}

	public function pisa( string $clave ): bool {
		return in_array( $clave, $this->pisar, true );
	}

	public function log( string $line ): void {
		( $this->decir )( $line );
	}

	/** One line «crear|actualizar|igual  what», counted in the summary. */
	public function say( string $verb, string $what ): void {
		$this->resumen[ $verb ] = ( $this->resumen[ $verb ] ?? 0 ) + 1;
		$this->log( '  ' . ( $this->seco && 'igual' !== $verb ? '(seco) ' : '' ) . str_pad( $verb, 10 ) . ' ' . $what );
	}

	public function conflicto( string $label, string $why, string $clave ): void {
		$this->conflictos[] = "{$label}: {$why}; no se pisa (--pisar={$clave} para pisarlo)";
		$this->log( "  CONFLICTO  {$label}: no se pisa" );
	}

	/** A plugin key («portfolio») → its registered name («eweb_portfolio»); anything else, as is. */
	public static function tipo( string $key ): string {
		if ( class_exists( '\EstrategiaWeb\Site\Type_Names' ) ) {
			return \EstrategiaWeb\Site\Type_Names::name( $key );
		}
		$keys = array( 'client', 'client_sector', 'testimonial', 'location', 'project', 'project_category', 'portfolio', 'portfolio_category' );
		return in_array( $key, $keys, true ) ? 'eweb_' . $key : $key;
	}

	/**
	 * The plugin keys → registered names inside the JSON of the query,
	 * post-terms, navigation-link and navigation-submenu blocks (aNombres() of
	 * the sites' tipos.mjs). Only there: «location» in a page's text is not
	 * touched. Applied AFTER the markers, when a taxQuery is real JSON.
	 */
	public static function a_nombres( string $html ): string {
		$keys = array( 'client', 'client_sector', 'testimonial', 'location', 'project', 'project_category', 'portfolio', 'portfolio_category' );
		usort( $keys, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		$names = implode( '|', $keys );
		$attrs = array(
			'query'              => array( 'postType' ),
			'post-terms'         => array( 'term' ),
			'navigation-link'    => array( 'type' ),
			'navigation-submenu' => array( 'type' ),
		);
		return (string) preg_replace_callback(
			'/<!--\s+wp:(?:core\/)?(query|post-terms|navigation-link|navigation-submenu)\s+(\{.*?\})\s+(\/?)-->/s',
			static function ( $m ) use ( $names, $attrs ) {
				$json = $m[2];
				foreach ( $attrs[ $m[1] ] as $attr ) {
					$json = preg_replace_callback( '/("' . $attr . '"\s*:\s*")(' . $names . ')"/', static fn( $x ) => $x[1] . self::tipo( $x[2] ) . '"', $json );
				}
				if ( 'query' === $m[1] ) {
					$json = preg_replace_callback(
						'/("taxQuery"\s*:\s*\{)(.*?)(\}\s*[,}])/s',
						static fn( $x ) => $x[1] . preg_replace_callback( '/"(' . $names . ')"(\s*:\s*\[)/', static fn( $y ) => '"' . self::tipo( $y[1] ) . '"' . $y[2], $x[2] ) . $x[3],
						$json
					);
				}
				return str_replace( $m[2], $json, $m[0] );
			},
			$html
		);
	}

	// ------------------------------------------------------------ entries

	/** The entry of a type by slug in the main language (any status but trash), or null. */
	public function buscar( string $tipo, string $slug ): ?\WP_Post {
		$found = $this->por_slug( $tipo, $slug );
		if ( count( $found ) > 1 && Wpml::activo() ) {
			$def = $GLOBALS['sitepress']->get_default_language();
			foreach ( $found as $p ) {
				$l = Wpml::idioma_de( $tipo, $p->ID );
				if ( '' === $l || $l === $def ) {
					return $p;
				}
			}
		}
		return $found[0] ?? null;
	}

	/**
	 * Every entry of a type with that slug, in any language, oldest first.
	 * With SQL and not get_posts(): with WPML switched to another language
	 * (the «idiomas» phase), get_posts() with suppress_filters still came back
	 * empty for an entry of the main language (measured in Playground,
	 * 03-12-2026: the Catalan entry was then «adopted» with no original).
	 */
	private function por_slug( string $tipo, string $slug, array $status = array( 'publish', 'draft', 'pending', 'private', 'future' ) ): array {
		global $wpdb;
		$in  = implode( ',', array_fill( 0, count( $status ), '%s' ) );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status IN ({$in}) ORDER BY ID", array_merge( array( $tipo, $slug ), $status ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return array_values( array_filter( array_map( 'get_post', array_map( 'intval', (array) $ids ) ) ) );
	}

	private function papelera( string $tipo, string $slug ): ?\WP_Post {
		foreach ( array( "{$slug}__trashed", $slug ) as $s ) {
			$found = $this->por_slug( $tipo, $s, array( 'trash' ) );
			if ( $found ) {
				return $found[0];
			}
		}
		return null;
	}

	/**
	 * Creates or updates an entry by slug. $datos: wp_insert_post fields
	 * (post_title, post_content, post_excerpt, post_status, menu_order,
	 * post_parent, page_template, post_date, post_author, comment_status…)
	 * plus «meta» (key => value), «thumbnail» (attachment id; 0 removes it)
	 * and «terms» (taxonomy => term ids).
	 *
	 * @return array{id:int,link:string,skipped:bool}
	 */
	public function guardar( string $tipo, string $slug, array $datos, string $label ): array {
		$existing = $this->buscar( $tipo, $slug );
		if ( $existing ) {
			return $this->guardar_id( $existing->ID, $tipo, $slug, $datos, $label );
		}
		$trashed = $this->papelera( $tipo, $slug );
		if ( $trashed ) {
			$this->say( 'igual', "{$label}: está en la PAPELERA (#{$trashed->ID}); no se crea otra ni se restaura" );
			return array( 'id' => $trashed->ID, 'link' => '', 'skipped' => true );
		}
		$this->say( 'crear', $label );
		if ( $this->seco ) {
			return array( 'id' => 0, 'link' => home_url( "/{$slug}/" ), 'skipped' => false );
		}
		$id = $this->escribir( 0, $tipo, $slug, $datos );
		return array( 'id' => $id, 'link' => $this->enlace( $id ), 'skipped' => false );
	}

	/** Updates THAT entry (with its fingerprint check), giving it $slug. */
	public function guardar_id( int $id, string $tipo, string $slug, array $datos, string $label ): array {
		if ( ! $this->puede_entrada( $id, $label ) ) {
			return array( 'id' => $id, 'link' => $this->enlace( $id ), 'skipped' => true );
		}
		if ( $this->seco ) {
			$this->say( 'actualizar', "{$label} (#{$id})" );
			return array( 'id' => $id, 'link' => $this->enlace( $id ), 'skipped' => false );
		}
		$before = Huellas::de_entrada( get_post( $id ) );
		$this->escribir( $id, $tipo, $slug, $datos );
		$after = Huellas::de_entrada( get_post( $id ) );
		$this->say( $before === $after ? 'igual' : 'actualizar', "{$label} (#{$id})" );
		return array( 'id' => $id, 'link' => $this->enlace( $id ), 'skipped' => false );
	}

	private function puede_entrada( int $id, string $label ): bool {
		list( $guardada, $actual ) = Huellas::entrada( $id );
		$slug                      = (string) get_post_field( 'post_name', $id );
		list( $ok, $why )          = Huellas::decidir( $guardada, $actual, $slug, $this->pisar, $this->local );
		if ( ! $ok ) {
			$this->conflicto( "{$label} (#{$id})", $why, $slug );
		}
		return $ok;
	}

	private function escribir( int $id, string $tipo, string $slug, array $datos ): int {
		$fields = array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'menu_order', 'post_parent', 'page_template', 'post_date', 'post_author', 'comment_status', 'ping_status' );
		$args   = array_intersect_key( $datos, array_flip( $fields ) );
		$args   = array_merge( $args, array( 'post_type' => $tipo, 'post_name' => $slug ) );
		if ( $id ) {
			$args['ID'] = $id;
		} elseif ( ! isset( $args['post_status'] ) ) {
			$args['post_status'] = 'publish';
		}
		$r = wp_insert_post( wp_slash( $args ), true );
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( "{$tipo} {$slug}: " . $r->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		$r = (int) $r;
		foreach ( (array) ( $datos['meta'] ?? array() ) as $k => $v ) {
			update_post_meta( $r, (string) $k, wp_slash( $v ) );
		}
		if ( array_key_exists( 'thumbnail', $datos ) ) {
			if ( (int) $datos['thumbnail'] ) {
				update_post_meta( $r, '_thumbnail_id', (int) $datos['thumbnail'] );
			} else {
				delete_post_meta( $r, '_thumbnail_id' );
			}
		}
		foreach ( (array) ( $datos['terms'] ?? array() ) as $tax => $ids ) {
			wp_set_object_terms( $r, array_map( 'intval', (array) $ids ), (string) $tax );
		}
		if ( isset( $datos['sticky'] ) && 'post' === $tipo ) {
			$datos['sticky'] ? stick_post( $r ) : unstick_post( $r );
		}
		Huellas::guardar_entrada( $r );
		return $r;
	}

	private function enlace( int $id ): string {
		$p = $id ? get_post( $id ) : null;
		if ( ! $p ) {
			return '';
		}
		if ( 'publish' === $p->post_status ) {
			return (string) get_permalink( $p );
		}
		// A draft has no pretty link yet: built (/%postname%/; a child page under its parent).
		$parent = $p->post_parent ? get_post_field( 'post_name', $p->post_parent ) . '/' : '';
		return home_url( "/{$parent}{$p->post_name}/" );
	}

	// ------------------------------------------------------------ settings

	/**
	 * Writes options as a group with its fingerprint (Huellas::GRUPOS); a
	 * group that is not there has no protection (cookies, posts_per_page…).
	 */
	public function guardar_opciones( string $grupo, array $valores, string $label ): bool {
		$known = isset( Huellas::GRUPOS[ $grupo ] );
		if ( $known ) {
			list( $guardada, $actual ) = Huellas::grupo( $grupo );
			list( $ok, $why )          = Huellas::decidir( $guardada, $actual, $grupo, $this->pisar, $this->local || $this->primera );
			if ( ! $ok ) {
				$this->conflicto( $label, $why, $grupo );
				return false;
			}
		}
		// What is stored before and after: a setting the plugin completes on save
		// (estrategia_web_site gets every key) never equals the seed's, so
		// «igual» is decided on what is left, not on what is sent.
		$stored = static fn() => wp_json_encode( Huellas::normalizar( array_map( array( Huellas::class, 'opcion' ), array_keys( $valores ) ) ) );
		if ( $this->seco ) {
			$same = Huellas::normalizar( array_map( array( Huellas::class, 'opcion' ), array_keys( $valores ) ) ) === Huellas::normalizar( array_values( $valores ) );
			$this->say( $same ? 'igual' : 'actualizar', $label );
			return true;
		}
		$before = $stored();
		foreach ( $valores as $k => $v ) {
			update_option( $k, $v );
		}
		$this->say( $stored() === $before ? 'igual' : 'actualizar', $label );
		if ( $known ) {
			Huellas::guardar_grupo( $grupo );
		}
		return true;
	}

	// ------------------------------------------------------------ terms

	public function buscar_termino( string $tax, string $slug ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s ORDER BY t.term_id LIMIT 1", $tax, $slug ) );
	}

	/**
	 * Creates a term, or renames it. Renaming one that exists is the admin's
	 * business outside a local WordPress: only with --pisar=<taxonomy key>.
	 *
	 * @return array{id:int,link:string}
	 */
	public function termino( string $tax, string $slug, string $nombre, string $label, int $padre = 0, string $clave = '' ): array {
		$id = $this->buscar_termino( $tax, $slug );
		if ( $id ) {
			$term = get_term( $id, $tax );
			if ( $term && ! is_wp_error( $term ) && $term->name !== $nombre ) {
				if ( ! $this->local && ! $this->pisa( $clave ? $clave : $tax ) ) {
					$this->conflicto( "{$label} (#{$id})", "se llama «{$term->name}» en el panel", $clave ? $clave : $tax );
				} else {
					$this->say( 'actualizar', "{$label} (#{$id})" );
					if ( ! $this->seco ) {
						wp_update_term( $id, $tax, array( 'name' => $nombre ) );
					}
				}
			} else {
				$this->say( 'igual', "{$label} (#{$id})" );
			}
			return array( 'id' => $id, 'link' => $this->enlace_termino( $id, $tax ) );
		}
		$this->say( 'crear', $label );
		if ( $this->seco ) {
			return array( 'id' => 0, 'link' => '' );
		}
		$r = wp_insert_term( $nombre, $tax, array( 'slug' => $slug, 'parent' => $padre ) );
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( "{$label}: " . $r->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		return array( 'id' => (int) $r['term_id'], 'link' => $this->enlace_termino( (int) $r['term_id'], $tax ) );
	}

	private function enlace_termino( int $id, string $tax ): string {
		$link = get_term_link( $id, $tax );
		return is_wp_error( $link ) ? '' : (string) $link;
	}

	// ------------------------------------------------------------ media

	/** slug => [ [id, url], … ] of EVERY attachment, read with SQL: no WPML filter (Lavandería, 06-10-2026). */
	private function indice_medios(): array {
		if ( null === $this->media_index ) {
			global $wpdb;
			$this->media_index = array();
			foreach ( (array) $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status NOT IN ('trash','auto-draft') ORDER BY ID" ) as $row ) {
				$this->media_index[ $row->post_name ][] = array( (int) $row->ID, (string) wp_get_attachment_url( (int) $row->ID ) );
			}
		}
		return $this->media_index;
	}

	/** The attachment of a slug: with a repeated slug, the last one (highest ID). */
	private function medio_existente( string $slug ): ?array {
		$all = $this->indice_medios()[ $slug ] ?? array();
		if ( count( $all ) > 1 ) {
			$this->log( '  AVISO: ' . count( $all ) . " medios con el slug {$slug}: se usa #" . end( $all )[0] );
		}
		return $all ? end( $all ) : null;
	}

	private function cargar_medios(): void {
		if ( null !== $this->media ) {
			return;
		}
		$this->media = array();
		foreach ( $this->s->media_files() as $rel ) {
			$m                   = $this->medio_existente( Semilla::media_slug( $rel ) );
			$this->media[ $rel ] = $m ? $m : array( 0, $this->seco ? "(seco:{$rel})" : '' );
		}
	}

	/** The attachment id of media/<rel> (0 in --seco if it is not uploaded yet). */
	public function medio_id( string $rel, string $where ): int {
		if ( '' === $rel ) {
			return 0;
		}
		$this->cargar_medios();
		if ( ! isset( $this->media[ $rel ] ) ) {
			throw new \RuntimeException( "{$where}: falta la foto media/{$rel}" );
		}
		return (int) $this->media[ $rel ][0];
	}

	private function subir( string $rel, string $slug ): array {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ext = strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
		$tmp = wp_tempnam( "{$slug}.{$ext}" );
		copy( $this->s->path( "media/{$rel}" ), $tmp );
		$id = media_handle_sideload( array( 'name' => "{$slug}.{$ext}", 'tmp_name' => $tmp ), 0 );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			throw new \RuntimeException( "medio {$rel}: " . $id->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		if ( get_post_field( 'post_name', $id ) !== $slug ) {
			wp_update_post( array( 'ID' => $id, 'post_name' => $slug ) );
		}
		return array( (int) $id, (string) wp_get_attachment_url( $id ) );
	}

	// ------------------------------------------------------------ markers

	private function contexto(): array {
		$this->cargar_medios();
		return array(
			'pages'  => $this->cargar_paginas(),
			'blocks' => $this->cargar_slugs( 'bloques', 'wp_block', $this->blocks ),
			'forms'  => $this->cargar_slugs( 'formularios', self::FORM, $this->forms ),
			'terms'  => $this->terms,
		);
	}

	/**
	 * Replaces the {{…}} markers and fails on one it cannot resolve. Only
	 * these: the {{nombre}}, {{email}}… of the forms' notices are the forms
	 * module's and stay.
	 *   {{tema}}                    the active (child) theme's URL: DESIGN photos
	 *   {{media:ruta}} {{media-id:ruta}}  an attachment of media/: CONTENT photos
	 *   {{pagina:slug}} {{bloque:slug}} {{formulario:id}}
	 *   {{termino:taxonomia/slug}}  a term id; a taxonomy of colecciones/ can
	 *                               name its own marker («sector» → {{sector:slug}})
	 */
	public function rellenar( string $html, string $where, ?array $ctx = null ): string {
		$this->cargar_colecciones();
		$ctx   = $ctx ?? $this->contexto();
		$kinds = array_merge( array( 'tema', 'media-id', 'media', 'pagina', 'bloque', 'formulario', 'termino' ), array_keys( $this->markers ) );
		usort( $kinds, static fn( $a, $b ) => strlen( $b ) <=> strlen( $a ) );
		$out = preg_replace_callback(
			'/\{\{(' . implode( '|', array_map( 'preg_quote', $kinds ) ) . ')(?::([^}]+))?\}\}/',
			function ( $m ) use ( $ctx, $where ) {
				$kind  = $m[1];
				$key   = $m[2] ?? '';
				$value = null;
				if ( 'tema' === $kind ) {
					$value = get_stylesheet_directory_uri();
				} elseif ( 'media' === $kind || 'media-id' === $kind ) {
					// Not uploaded (id 0): a placeholder in --seco, an error otherwise.
					$media = $this->media[ $key ] ?? null;
					$value = $media && ( $media[0] || $this->seco ) ? ( 'media' === $kind ? $media[1] : $media[0] ) : null;
				} elseif ( 'pagina' === $kind ) {
					$value = $ctx['pages'][ $key ]['link'] ?? null;
				} elseif ( 'bloque' === $kind ) {
					$value = $ctx['blocks'][ $key ] ?? null;
				} elseif ( 'formulario' === $kind ) {
					$value = $ctx['forms'][ $key ] ?? null;
				} else {
					list( $tax, $slug ) = 'termino' === $kind ? array_pad( explode( '/', $key, 2 ), 2, '' ) : array( $this->markers[ $kind ], $key );
					$value              = ( $ctx['terms'][ $tax ][ $slug ]['id'] ?? 0 ) ? $ctx['terms'][ $tax ][ $slug ]['id'] : null;
					if ( null === $value ) {
						$id    = $this->buscar_termino( $tax, $slug );
						$value = $id ? $id : ( $this->seco ? 0 : null );
					}
				}
				if ( null === $value || ( '' === $value && ! $this->seco ) ) {
					throw new \RuntimeException( "{$where}: no sé resolver {$m[0]}" );
				}
				return (string) $value;
			},
			$html
		);
		return self::a_nombres( (string) $out );
	}

	/** slug => id of the entries made from the .html of a folder (bloques/, formularios/). */
	private function cargar_slugs( string $dir, string $tipo, ?array &$cache ): array {
		if ( null === $cache ) {
			$cache = array();
			foreach ( $this->s->files( $dir, '.html' ) as $f ) {
				$slug           = basename( $f, '.html' );
				$p              = $this->buscar( $tipo, $slug );
				$cache[ $slug ] = $p ? $p->ID : 0;
			}
		}
		return $cache;
	}

	/** slug => [id, link] of the pages of paginas.json that exist. */
	private function cargar_paginas(): array {
		if ( null === $this->pages ) {
			$this->pages = array();
			foreach ( (array) ( $this->paginas['paginas'] ?? array() ) as $p ) {
				$found = $this->buscar( 'page', (string) $p['slug'] );
				if ( $found ) {
					$this->pages[ $p['slug'] ] = array( 'id' => $found->ID, 'link' => $this->enlace( $found->ID ) );
				} elseif ( $this->seco ) {
					$this->pages[ $p['slug'] ] = array( 'id' => 0, 'link' => home_url( '/' . ( empty( $p['padre'] ) ? '' : $p['padre'] . '/' ) . $p['slug'] . '/' ) );
				}
			}
		}
		return $this->pages;
	}

	/** Creates (as drafts) the pages that do not exist yet, so every {{pagina:…}} has a URL. */
	private function asegurar_paginas(): void {
		$this->cargar_paginas();
		foreach ( (array) ( $this->paginas['paginas'] ?? array() ) as $p ) {
			$slug = (string) $p['slug'];
			if ( ! empty( $this->pages[ $slug ]['id'] ) ) {
				continue;
			}
			if ( $this->papelera( 'page', $slug ) ) {
				$this->say( 'igual', "página {$slug}: está en la PAPELERA; no se crea otra ni se restaura" );
				continue;
			}
			$this->say( 'crear', "página {$slug} (vacía, para tener su URL)" );
			if ( ! $this->seco ) {
				$id                 = $this->escribir( 0, 'page', $slug, array( 'post_title' => (string) $p['titulo'], 'post_status' => 'draft' ) );
				$this->pages[ $slug ] = array( 'id' => $id, 'link' => $this->enlace( $id ) );
			}
		}
	}

	// ------------------------------------------------------------ phases

	/** TIPOS: tipos-contenido/<name>.json through the content-types module (its route, its checks). */
	private function fase_tipos(): void {
		$files = $this->s->files( 'tipos-contenido', '.json' );
		if ( ! $files ) {
			$this->log( '  (sin tipos-contenido/)' );
			return;
		}
		$list   = $this->rest( 'GET', '/estrategia-web/v1/content-types' );
		$stored = array();
		foreach ( (array) ( $list['types'] ?? array() ) as $t ) {
			if ( 'database' === ( $t['source'] ?? '' ) ) {
				$stored[ $t['name'] ] = $t;
			}
		}
		foreach ( $files as $file ) {
			$def = $this->s->json( "tipos-contenido/{$file}" );
			unset( $def['$schema'] );
			$label = 'tipo ' . ( $def['name'] ?? '?' );
			if ( "{$def['name']}.json" !== $file ) {
				throw new \RuntimeException( "tipos-contenido/{$file} declara «{$def['name']}»: el fichero se llama como el nombre interno" );
			}
			$have = $stored[ $def['name'] ] ?? null;
			if ( $have && self::same_json( (array) $have['definition'], $def ) ) {
				$this->say( 'igual', "{$label} (#{$have['id']})" );
				continue;
			}
			if ( $have && ! $this->puede_entrada( (int) $have['id'], $label ) ) {
				continue;
			}
			$this->say( $have ? 'actualizar' : 'crear', $label . ( $have ? " (#{$have['id']})" : '' ) );
			if ( ! $this->seco ) {
				$written = $this->rest( 'POST', '/estrategia-web/v1/content-types' . ( $have ? '/' . $def['name'] : '' ), array( 'definition' => $def, 'confirm' => true ) );
				if ( ! empty( $written['id'] ) ) {
					Huellas::guardar_entrada( (int) $written['id'] );
				}
			}
		}
	}

	private function fase_ajustes(): void {
		$sitio = (array) ( $this->empresa['sitio'] ?? array() );
		$site  = array_filter( (array) ( $this->empresa['estrategia_web_site'] ?? array() ), static fn( $k ) => 0 !== strpos( (string) $k, '_' ), ARRAY_FILTER_USE_KEY );
		$this->guardar_opciones(
			'ajustes',
			array(
				'blogname'            => (string) ( $sitio['nombre'] ?? '' ),
				'blogdescription'     => (string) ( $sitio['lema'] ?? '' ),
				'estrategia_web_site' => array_merge( $site, array( 'allow_svg' => true ) ),
			),
			'ajustes: «' . ( $sitio['nombre'] ?? '' ) . '», lema y datos de la empresa'
		);
		$tipo = $this->empresa['negocio_local']['tipo'] ?? '';
		if ( $tipo ) {
			$this->guardar_opciones( 'negocio', array( 'estrategia_web_local_business_type' => $tipo ), "tipo de negocio (schema.org): {$tipo}" );
		}
		$redes = array_values( array_filter( (array) ( $this->empresa['redes']['lista'] ?? array() ), static fn( $r ) => ! empty( $r['url'] ) ) );
		if ( $redes ) {
			$this->guardar_opciones( 'redes', array( 'estrategia_web_social_links' => $redes ), 'redes: ' . count( $redes ) );
		}
	}

	/** MEDIOS: uploads media/** (slug media_slug()); never deletes. The alt text, from media/alt.json. */
	private function fase_medios(): void {
		$alts        = $this->s->json( 'media/alt.json', array() );
		$this->media = array();
		foreach ( $this->s->media_files() as $rel ) {
			$slug = Semilla::media_slug( $rel );
			$have = $this->medio_existente( $slug );
			if ( $have ) {
				$this->say( 'igual', "medio {$rel} (#{$have[0]})" );
				$this->media[ $rel ] = $have;
				continue;
			}
			$this->say( 'crear', "medio {$rel}" );
			if ( $this->seco ) {
				$this->media[ $rel ] = array( 0, "(seco:{$rel})" );
				continue;
			}
			$this->media[ $rel ] = $this->subir( $rel, $slug );
			if ( ! empty( $alts[ $rel ] ) ) {
				update_post_meta( $this->media[ $rel ][0], '_wp_attachment_image_alt', wp_slash( (string) $alts[ $rel ] ) );
			}
			$this->media_index[ $slug ] = array( $this->media[ $rel ] );
		}
	}

	/** The collections' files, and the markers their taxonomies name. */
	private function cargar_colecciones(): array {
		if ( null === $this->collections ) {
			$this->collections = array();
			foreach ( $this->s->files( 'colecciones', '.json' ) as $f ) {
				$c = $this->s->json( "colecciones/{$f}" );
				if ( empty( $c['tipo'] ) ) {
					throw new \RuntimeException( "colecciones/{$f}: falta «tipo»" );
				}
				foreach ( (array) ( $c['taxonomias'] ?? array() ) as $tax => $def ) {
					if ( ! empty( $def['marcador'] ) ) {
						$this->markers[ (string) $def['marcador'] ] = self::tipo( (string) $tax );
					}
				}
				$this->collections[ basename( $f, '.json' ) ] = $c;
			}
		}
		return $this->collections;
	}

	/** Loads the ids and links of the collections' terms already in WordPress. */
	private function cargar_terminos(): void {
		foreach ( $this->cargar_colecciones() as $c ) {
			foreach ( (array) ( $c['taxonomias'] ?? array() ) as $key => $def ) {
				$tax = self::tipo( (string) $key );
				foreach ( (array) ( $def['terminos'] ?? array() ) as $t ) {
					if ( ! isset( $this->terms[ $tax ][ $t['slug'] ] ) ) {
						$id                                 = $this->buscar_termino( $tax, (string) $t['slug'] );
						$this->terms[ $tax ][ $t['slug'] ] = array( 'id' => $id, 'link' => $id ? $this->enlace_termino( $id, $tax ) : '' );
					}
				}
			}
		}
	}

	/**
	 * COLECCIONES: colecciones/<name>.json, entries of any type (the plugin's
	 * client, testimonial, location, portfolio…, or post) with their terms,
	 * photo, meta and order. What used to be one phase per site (sedes,
	 * historias, clientes, opiniones, portfolio, entradas) is this with data.
	 */
	private function fase_colecciones(): void {
		foreach ( $this->cargar_colecciones() as $name => $c ) {
			$tipo = self::tipo( (string) $c['tipo'] );
			if ( ! $this->seco && ! post_type_exists( $tipo ) ) {
				throw new \RuntimeException( "colecciones/{$name}.json: no existe el tipo «{$tipo}» (¿módulo apagado o tipo sin activar en enabled_types?)" );
			}
			foreach ( (array) ( $c['taxonomias'] ?? array() ) as $key => $def ) {
				$tax = self::tipo( (string) $key );
				foreach ( (array) ( $def['terminos'] ?? array() ) as $t ) {
					$padre                             = empty( $t['padre'] ) ? 0 : (int) ( $this->terms[ $tax ][ $t['padre'] ]['id'] ?? 0 );
					$this->terms[ $tax ][ $t['slug'] ] = $this->termino( $tax, (string) $t['slug'], (string) $t['nombre'], "{$name}: término {$t['slug']}", $padre, (string) $key );
				}
			}
			foreach ( array_values( (array) ( $c['elementos'] ?? array() ) ) as $i => $e ) {
				if ( empty( $e['slug'] ) ) {
					throw new \RuntimeException( "colecciones/{$name}.json: el elemento " . ( $i + 1 ) . ' no tiene «slug»' );
				}
				$this->guardar( $tipo, (string) $e['slug'], $this->datos_elemento( $c, $e, $i, "colecciones/{$name}.json {$e['slug']}" ), "{$name} {$e['slug']}" );
			}
		}
	}

	/** One element of a collection → guardar()'s $datos. */
	private function datos_elemento( array $c, array $e, int $i, string $where, ?array $ctx = null ): array {
		$d = array(
			'post_title'  => (string) ( $e['titulo'] ?? $e['slug'] ),
			'post_status' => (string) ( $e['estado'] ?? 'publish' ),
			'menu_order'  => (int) ( $e['orden'] ?? $i + 1 ),
		);
		if ( isset( $e['contenido_fichero'] ) ) {
			$d['post_content'] = $this->rellenar( $this->s->text( (string) $e['contenido_fichero'] ), $where, $ctx );
		} elseif ( isset( $e['contenido'] ) ) {
			$d['post_content'] = $this->rellenar( (string) $e['contenido'], $where, $ctx );
		}
		foreach ( array( 'extracto' => 'post_excerpt', 'fecha' => 'post_date', 'plantilla' => 'page_template' ) as $from => $to ) {
			if ( isset( $e[ $from ] ) ) {
				$d[ $to ] = (string) $e[ $from ];
			}
		}
		if ( array_key_exists( 'imagen', $e ) ) {
			$d['thumbnail'] = $this->medio_id( (string) $e['imagen'], $where );
		}
		if ( isset( $e['meta'] ) ) {
			$d['meta'] = (array) $e['meta'];
		}
		if ( isset( $e['comentarios'] ) ) {
			$d['comment_status'] = $e['comentarios'] ? 'open' : 'closed';
			$d['ping_status']    = $d['comment_status'];
		}
		if ( isset( $e['destacada'] ) ) {
			$d['sticky'] = (bool) $e['destacada'];
		}
		if ( ! empty( $e['autor'] ) ) {
			$u = get_user_by( 'login', (string) $e['autor'] );
			if ( $u ) {
				$d['post_author'] = $u->ID;
			}
		}
		if ( ! empty( $e['padre'] ) ) {
			$parent           = $this->buscar( self::tipo( (string) $c['tipo'] ), (string) $e['padre'] );
			$d['post_parent'] = $parent ? $parent->ID : 0;
		}
		$terms = $ctx['terms'] ?? $this->terms;
		foreach ( (array) ( $e['terminos'] ?? array() ) as $key => $slugs ) {
			$tax                 = self::tipo( (string) $key );
			$d['terms'][ $tax ] = array_values( array_filter( array_map( static fn( $s ) => (int) ( $terms[ $tax ][ $s ]['id'] ?? 0 ), (array) $slugs ) ) );
		}
		return $d;
	}

	/** FORMULARIOS: formularios/<formId>.html as eweb_form entries, slug = formId. */
	private function fase_formularios(): void {
		foreach ( $this->s->files( 'formularios', '.html' ) as $file ) {
			$id                        = basename( $file, '.html' );
			list( $title, $markup )    = Semilla::header( $this->s->text( "formularios/{$file}" ), $id );
			$content                   = $this->rellenar( $markup, "formularios/{$file}" );
			if ( false === strpos( $content, "\"formId\":\"{$id}\"" ) ) {
				throw new \RuntimeException( "formularios/{$file}: el bloque Formulario no tiene \"formId\":\"{$id}\" (el fichero se llama como su formId)" );
			}
			$r                         = $this->guardar( self::FORM, $id, array( 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $content ), "formulario «{$title}»" );
			$this->forms               = $this->forms ?? array();
			$this->forms[ $id ]        = $r['id'];
		}
	}

	/** BLOQUES: the synced patterns of bloques/*.html. */
	private function fase_bloques(): void {
		foreach ( $this->s->files( 'bloques', '.html' ) as $file ) {
			if ( false !== strpos( $this->s->text( "bloques/{$file}" ), '{{pagina:' ) ) {
				$this->asegurar_paginas();
				break;
			}
		}
		foreach ( $this->s->files( 'bloques', '.html' ) as $file ) {
			$slug                   = basename( $file, '.html' );
			list( $title, $markup ) = Semilla::header( $this->s->text( "bloques/{$file}" ), $slug );
			$r                      = $this->guardar( 'wp_block', $slug, array( 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $this->rellenar( $markup, "bloques/{$file}" ) ), "patrón sincronizado «{$title}»" );
			$this->blocks           = $this->blocks ?? array();
			$this->blocks[ $slug ]  = $r['id'];
		}
	}

	/** PAGINAS: paginas.json with their markup (paginas/<slug>.html) and «descripcion» as excerpt. */
	private function fase_paginas(): void {
		$this->asegurar_paginas();
		foreach ( array_values( (array) ( $this->paginas['paginas'] ?? array() ) ) as $i => $p ) {
			$slug = (string) $p['slug'];
			$page = $this->pages[ $slug ] ?? null;
			$file = "paginas/{$slug}.html";
			$html = $this->rellenar( $this->s->text( $file ), $file );
			if ( ! $page || ! $page['id'] ) {
				continue;
			}
			$d = array(
				'post_title'   => (string) $p['titulo'],
				'post_status'  => 'publish',
				'post_parent'  => empty( $p['padre'] ) ? 0 : (int) ( $this->pages[ $p['padre'] ]['id'] ?? 0 ),
				'menu_order'   => $i,
				'post_content' => $html,
			);
			if ( isset( $p['plantilla'] ) ) {
				$d['page_template'] = (string) $p['plantilla'];
			}
			if ( isset( $p['descripcion'] ) ) {
				$d['post_excerpt'] = (string) $p['descripcion'];
			}
			$r                    = $this->guardar_id( (int) $page['id'], 'page', $slug, $d, "página {$slug}" );
			$this->pages[ $slug ] = array( 'id' => $r['id'], 'link' => $r['link'] );
		}
	}

	private static function attr( string $text ): string {
		return substr( (string) wp_json_encode( $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 1, -1 );
	}

	/**
	 * One menu item: a page («pagina»), a term («termino» + «taxonomia», or
	 * «categoria» when the collections declare ONE taxonomy), a link («url»);
	 * «clase» optional, «hijos» for a submenu. A term goes with its id and
	 * "kind":"taxonomy": that is what marks it active on its archive.
	 */
	private function item_menu( string $menu, array $item, array $pages, array $terms ): string {
		$cls = empty( $item['clase'] ) ? '' : ',"className":"' . self::attr( (string) $item['clase'] ) . '"';
		$txt = self::attr( (string) ( $item['texto'] ?? '' ) );
		if ( isset( $item['termino'] ) || isset( $item['categoria'] ) ) {
			$tax  = $this->taxonomia_menu( $menu, $item );
			$slug = (string) ( $item['termino'] ?? $item['categoria'] );
			$t    = $terms[ $tax ][ $slug ] ?? null;
			if ( empty( $t['id'] ) ) {
				if ( $this->seco ) {
					return "<!-- (seco) término {$slug} aún sin crear -->";
				}
				throw new \RuntimeException( "menú {$menu}: no existe el término {$tax}/{$slug}" );
			}
			return '<!-- wp:navigation-link {"label":"' . $txt . '","type":"' . $tax . '","id":' . (int) $t['id'] . ',"kind":"taxonomy","url":"' . self::attr( $t['link'] ) . '"' . $cls . '} /-->';
		}
		$url   = '';
		$extra = '"kind":"custom"';
		if ( isset( $item['pagina'] ) ) {
			$page = $pages[ $item['pagina'] ] ?? null;
			if ( ! $page ) {
				if ( $this->seco ) {
					return "<!-- (seco) página {$item['pagina']} aún sin crear -->";
				}
				throw new \RuntimeException( "menú {$menu}: no existe la página {$item['pagina']}" );
			}
			$url   = $page['link'];
			$extra = empty( $page['castellana'] ) ? '"type":"page","id":' . (int) $page['id'] . ',"kind":"post-type"' : '"kind":"custom"';
		} else {
			$url = (string) ( $item['url'] ?? '' );
		}
		if ( ! empty( $item['hijos'] ) ) {
			$inner = implode( "\n", array_map( fn( $h ) => $this->item_menu( $menu, $h, $pages, $terms ), (array) $item['hijos'] ) );
			return '<!-- wp:navigation-submenu {"label":"' . $txt . '"' . ( $url ? ',"url":"' . self::attr( $url ) . '",' . $extra : '' ) . $cls . "} -->\n{$inner}\n<!-- /wp:navigation-submenu -->";
		}
		return '<!-- wp:navigation-link {"label":"' . $txt . '",' . $extra . ',"url":"' . self::attr( $url ) . '"' . $cls . '} /-->';
	}

	private function taxonomia_menu( string $menu, array $item ): string {
		if ( ! empty( $item['taxonomia'] ) ) {
			return self::tipo( (string) $item['taxonomia'] );
		}
		$all = array();
		foreach ( $this->cargar_colecciones() as $c ) {
			foreach ( array_keys( (array) ( $c['taxonomias'] ?? array() ) ) as $k ) {
				$all[ self::tipo( (string) $k ) ] = true;
			}
		}
		if ( 1 !== count( $all ) ) {
			throw new \RuntimeException( "menú {$menu}: «" . ( $item['termino'] ?? $item['categoria'] ) . '» necesita «taxonomia» (las colecciones declaran ' . count( $all ) . ')' );
		}
		return (string) array_key_first( $all );
	}

	/** MENUS: menus.json as wp_navigation by slug. WordPress's fallback navigation is reused as the first missing one. */
	private function fase_menus(): void {
		$menus = (array) ( $this->s->json( 'menus.json', array( 'menus' => array() ) )['menus'] ?? array() );
		if ( ! $menus ) {
			return;
		}
		$pages = $this->cargar_paginas();
		$this->cargar_terminos();
		$ours     = array_map( static fn( $m ) => (string) $m['slug'], $menus );
		$fallback = null;
		foreach ( get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => array( 'publish', 'draft' ), 'numberposts' => 100, 'suppress_filters' => true ) ) as $n ) { // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters
			if ( ! in_array( $n->post_name, $ours, true ) && '<!-- wp:page-list /-->' === trim( $n->post_content ) ) {
				$fallback = $n;
				break;
			}
		}
		foreach ( $menus as $menu ) {
			$items = array_map( fn( $it ) => $this->item_menu( (string) $menu['slug'], $it, $pages, $this->terms ), (array) $menu['elementos'] );
			$data  = array( 'post_title' => (string) $menu['titulo'], 'post_status' => 'publish', 'post_content' => implode( "\n", $items ) );
			$label = "menú {$menu['slug']} (" . count( $items ) . ' elementos)';
			if ( $fallback && ! $this->buscar( 'wp_navigation', (string) $menu['slug'] ) ) {
				$this->guardar_id( $fallback->ID, 'wp_navigation', (string) $menu['slug'], $data, "{$label} sobre la navegación de reserva de WordPress" );
				$fallback = null;
				continue;
			}
			$this->guardar( 'wp_navigation', (string) $menu['slug'], $data, $label );
		}
	}

	/** PORTADA: logo and icon (CONTENT photos: the client changes them), front page, blog, privacy. */
	private function fase_portada(): void {
		$this->cargar_medios();
		$pages   = $this->cargar_paginas();
		$sitio   = (array) ( $this->empresa['sitio'] ?? array() );
		$front   = $pages[ $this->paginas['portada'] ?? '' ]['id'] ?? 0;
		$blog    = empty( $this->paginas['blog'] ) ? 0 : ( $pages[ $this->paginas['blog'] ]['id'] ?? 0 );
		$privacy = empty( $this->paginas['privacidad'] ) ? 0 : ( $pages[ $this->paginas['privacidad'] ]['id'] ?? 0 );
		if ( ! empty( $this->paginas['privacidad'] ) && ! $privacy && ! $this->seco ) {
			throw new \RuntimeException( "portada: no existe la página «{$this->paginas['privacidad']}» (privacidad en paginas.json); siembra antes la fase «paginas»" );
		}
		$this->guardar_opciones(
			'portada',
			array(
				'show_on_front'              => 'page',
				'page_on_front'              => (int) $front,
				'page_for_posts'             => (int) $blog,
				'wp_page_for_privacy_policy' => (int) $privacy,
				'site_logo'                  => empty( $sitio['logo'] ) ? 0 : $this->medio_id( (string) $sitio['logo'], 'empresa.json sitio.logo' ),
				'site_icon'                  => empty( $sitio['icono'] ) ? 0 : $this->medio_id( (string) $sitio['icono'], 'empresa.json sitio.icono' ),
				'posts_per_page'             => (int) ( $this->paginas['entradas_por_pagina'] ?? 9 ),
			),
			'portada «' . ( $this->paginas['portada'] ?? '' ) . '», blog, privacidad, logo e icono'
		);
	}

	/**
	 * COOKIES: cookies.json CONFIRMED in Estrategia Web › Cookies (the consent
	 * module's route). A confirmed cookie changed in the admin is not
	 * overwritten without --pisar=cookies.
	 */
	private function fase_cookies(): void {
		$list = (array) ( $this->s->json( 'cookies.json', array( 'cookies' => array() ) )['cookies'] ?? array() );
		if ( ! $list ) {
			$this->log( '  (sin cookies.json)' );
			return;
		}
		$known = (array) ( $this->rest( 'GET', '/estrategia-web/v1/cookies' )['cookies'] ?? array() );
		foreach ( $list as $c ) {
			$want = array( 'provider' => $c['proveedor'] ?? '', 'category' => $c['categoria'] ?? '', 'purpose' => $c['finalidad'] ?? '', 'duration' => $c['duracion'] ?? '', 'status' => 'confirmed' );
			$have = $known[ $c['nombre'] ] ?? null;
			if ( $have && array_reduce( array_keys( $want ), static fn( $ok, $k ) => $ok && (string) ( $have[ $k ] ?? '' ) === (string) $want[ $k ], true ) ) {
				$this->say( 'igual', "cookie {$c['nombre']}" );
				continue;
			}
			if ( 'confirmed' === ( $have['status'] ?? '' ) && ! $this->pisa( 'cookies' ) ) {
				$this->conflicto( "cookie {$c['nombre']}", 'ya confirmada con otros datos en el panel', 'cookies' );
				continue;
			}
			$this->say( $have ? 'actualizar' : 'crear', "cookie {$c['nombre']} ({$want['category']}, confirmada)" );
			if ( ! $this->seco ) {
				$this->rest( 'POST', '/estrategia-web/v1/cookies', array_merge( array( 'name' => $c['nombre'] ), $want ) );
			}
		}
	}

	// ------------------------------------------------------------ idiomas

	/**
	 * IDIOMAS: each <language>/ folder of the seed, with WPML. Only if WPML is
	 * active (if not, it says so and goes on). Creates and LINKS to its original
	 * (same trid) the pages, forms, patterns, collection entries and terms and
	 * menus; found by their pair, not by slug, so running it twice duplicates
	 * nothing. A translated page that ALREADY exists is not touched (translations
	 * are made in WPML) unless --pisar=<language>/<slug>. The pages of
	 * «sin_traducir» have no pair: the translated menu links to the original.
	 */
	private function fase_idiomas(): void {
		$langs = $this->s->languages();
		if ( ! $langs ) {
			$this->log( '  (la semilla no tiene otros idiomas)' );
			return;
		}
		$status = Wpml::estado();
		if ( ! $status['wpml'] ) {
			$this->log( '  (sin WPML en este WordPress: ' . implode( ', ', $langs ) . ' no se siembran)' );
			return;
		}
		foreach ( $langs as $lang ) {
			if ( ! in_array( $lang, $status['activos'], true ) || 1 !== $status['url'] ) {
				throw new \RuntimeException( "idiomas: WPML tiene que tener «{$lang}» activo y el idioma por directorio (url 1); tiene " . implode( ',', $status['activos'] ) . " y url {$status['url']}" );
			}
		}
		$this->modos_wpml( $status );
		foreach ( $langs as $lang ) {
			$this->log( "  — {$lang}" );
			Wpml::cambiar_idioma( $lang );
			try {
				$this->idioma( $lang );
			} finally {
				Wpml::cambiar_idioma( $status['defecto'] );
			}
		}
		if ( $this->activar ) {
			if ( $this->seco ) {
				$this->say( $status['completo'] ? 'igual' : 'actualizar', 'WPML: asistente terminado y marca del paso 1' );
			} else {
				list( $changed ) = Wpml::activar();
				$this->say( $changed ? 'actualizar' : 'igual', 'WPML: asistente terminado y marca del paso 1 (existing_content_language_verified)' );
			}
		} elseif ( ! $status['completo'] ) {
			$this->log( '  (los idiomas quedan sembrados pero INVISIBLES: WPML sin terminar; --activar-idioma)' );
		}
	}

	/** Which types WPML translates: pages 1, patterns and menus 2, forms 1, collections 2, overridden by wpml.json. */
	private function modos_wpml( array $status ): void {
		$want = array(
			'tipos'      => array( 'page' => 1, 'wp_block' => 2, 'wp_navigation' => 2, self::FORM => 1 ),
			'taxonomias' => array(),
		);
		foreach ( $this->cargar_colecciones() as $c ) {
			$want['tipos'][ self::tipo( (string) $c['tipo'] ) ] = 2;
			foreach ( array_keys( (array) ( $c['taxonomias'] ?? array() ) ) as $k ) {
				$want['taxonomias'][ self::tipo( (string) $k ) ] = 2;
			}
		}
		$own = $this->s->json( 'wpml.json', array() );
		foreach ( array( 'tipos', 'taxonomias' ) as $g ) {
			foreach ( (array) ( $own[ $g ] ?? array() ) as $k => $v ) {
				$want[ $g ][ self::tipo( (string) $k ) ] = (int) $v;
			}
		}
		$pending = array();
		foreach ( $want as $g => $modes ) {
			foreach ( $modes as $name => $mode ) {
				if ( (int) ( $status[ $g ][ $name ] ?? -1 ) !== $mode ) {
					$pending[] = "{$name} " . ( $status[ $g ][ $name ] ?? '—' ) . " → {$mode}";
				}
			}
		}
		if ( ! $pending ) {
			$this->say( 'igual', 'WPML, modos de traducción' );
			return;
		}
		$this->say( 'actualizar', 'WPML, modos de traducción: ' . implode( ', ', $pending ) );
		if ( ! $this->seco ) {
			Wpml::modos( $want['tipos'], $want['taxonomias'] );
		}
	}

	/**
	 * The translation of a post or term, found by its pair (trid); an orphan
	 * with its slug (a load cut half-way) is ADOPTED and linked, not duplicated.
	 *
	 * @return int its id (0 in --seco if it does not exist)
	 */
	private function traduccion( string $clase, string $tipo, int $origen, array $datos, string $slug, string $label, string $lang ): int {
		if ( ! $origen && ! $this->seco ) {
			throw new \RuntimeException( "{$label}: no existe el original (siembra antes su fase)" );
		}
		$pair = $origen ? Wpml::pareja( $clase, $tipo, $origen, $lang ) : 0;
		if ( $pair ) {
			if ( 'term' === $clase ) {
				$this->termino_traducido( $pair, $tipo, $datos['name'], $label );
				return $pair;
			}
			return $this->guardar_id( $pair, $tipo, $slug, $datos, "{$label}, pareja de #{$origen}" )['id'];
		}
		$orphan = 0;
		if ( 'term' === $clase ) {
			$orphan = $this->buscar_termino( $tipo, $slug );
		} else {
			// The original may have the same slug (a page «reservar» in both languages): not that one.
			foreach ( $this->por_slug( $tipo, $slug ) as $p ) {
				if ( $p->ID !== $origen ) {
					$orphan = $p->ID;
					break;
				}
			}
		}
		if ( $orphan && $orphan !== $origen ) {
			$this->say( 'actualizar', "{$label} (#{$orphan}, estaba sin enlazar: se enlaza con #{$origen})" );
			if ( ! $this->seco ) {
				'term' === $clase ? wp_update_term( $orphan, $tipo, array( 'name' => $datos['name'] ) ) : $this->escribir( $orphan, $tipo, $slug, $datos );
				Wpml::enlazar( $clase, $tipo, $origen, $orphan, $lang );
			}
			return $orphan;
		}
		$this->say( 'crear', "{$label} (pareja de #" . ( $origen ? $origen : '?' ) . ')' );
		if ( $this->seco || ! $origen ) {
			return 0;
		}
		if ( 'term' === $clase ) {
			$r = wp_insert_term( $datos['name'], $tipo, array( 'slug' => $slug ) );
			if ( is_wp_error( $r ) ) {
				throw new \RuntimeException( "{$label}: " . $r->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			$id = (int) $r['term_id'];
		} else {
			$id = $this->escribir( 0, $tipo, $slug, $datos );
		}
		Wpml::enlazar( $clase, $tipo, $origen, $id, $lang );
		return $id;
	}

	private function termino_traducido( int $id, string $tax, string $name, string $label ): void {
		$term = get_term( $id, $tax );
		if ( $term && ! is_wp_error( $term ) && $term->name === $name ) {
			$this->say( 'igual', "{$label} (#{$id})" );
			return;
		}
		$this->say( 'actualizar', "{$label} (#{$id})" );
		if ( ! $this->seco ) {
			wp_update_term( $id, $tax, array( 'name' => $name ) );
		}
	}

	private function idioma( string $lang ): void {
		$base  = (string) ( $this->paginas['portada'] ?? '' );
		$src   = $this->contexto();
		$lp    = $this->s->json( "{$lang}/paginas.json" );
		$sin   = (array) ( $lp['sin_traducir'] ?? array() );
		$tr    = array( 'pages' => array(), 'blocks' => array(), 'forms' => array(), 'terms' => $this->terms );
		$made  = array();
		$par   = function ( string $slug ) use ( $lp, $lang ) {
			foreach ( (array) ( $lp['paginas'] ?? array() ) as $p ) {
				if ( ( $p['origen'] ?? '' ) === $slug ) {
					return $p;
				}
			}
			throw new \RuntimeException( "idiomas: la página «{$slug}» no tiene pareja en {$lang}/paginas.json (ni está en «sin_traducir»)" );
		};

		// 1. Pages: first they all exist (so {{pagina:…}} leads to the translated one).
		foreach ( (array) ( $this->paginas['paginas'] ?? array() ) as $p ) {
			$slug = (string) $p['slug'];
			if ( in_array( $slug, $sin, true ) ) {
				$tr['pages'][ $slug ] = array_merge( $src['pages'][ $slug ] ?? array( 'id' => 0, 'link' => home_url( "/{$slug}/" ) ), array( 'castellana' => true ) );
				continue;
			}
			$t      = $par( $slug );
			$origen = (int) ( $src['pages'][ $slug ]['id'] ?? 0 );
			$id     = $origen ? Wpml::pareja( 'post', 'page', $origen, $lang ) : 0;
			if ( ! $id ) {
				$made[ $slug ] = true;
				$id            = $this->traduccion( 'post', 'page', $origen, array( 'post_title' => (string) $t['titulo'], 'post_status' => 'publish' ), (string) $t['slug'], "página {$lang}/{$t['slug']} (vacía)", $lang );
			}
			$tr['pages'][ $slug ] = array( 'id' => $id, 'link' => home_url( "/{$lang}/" . ( $slug === $base ? '' : "{$t['slug']}/" ) ) );
		}

		// 2. Forms and 3. synced patterns: the original with the pairs of <lang>/formularios|bloques/<slug>.json.
		foreach ( array( array( 'formularios', self::FORM, 'forms', 'formulario' ), array( 'bloques', 'wp_block', 'blocks', 'patrón sincronizado' ) ) as list( $dir, $tipo, $key, $what ) ) {
			foreach ( $this->s->files( $dir, '.html' ) as $file ) {
				$slug                   = basename( $file, '.html' );
				$tabla                  = "{$lang}/{$dir}/{$slug}.json";
				$translated             = Traduccion::traducir( $this->s->text( "{$dir}/{$file}" ), $this->s->json( $tabla ), $tabla );
				list( $title, $markup ) = Semilla::header( $translated, $slug );
				$content                = $this->rellenar( $markup, $tabla, $tr );
				$tr[ $key ][ $slug ]    = $this->traduccion( 'post', $tipo, (int) ( $src[ $key ][ $slug ] ?? 0 ), array( 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $content ), "{$slug}-{$lang}", "{$what} {$lang} «{$title}»", $lang );
			}
		}

		// 4. Collections: <lang>/colecciones/<name>.json (terms by slug, elements by slug).
		foreach ( $this->cargar_colecciones() as $name => $c ) {
			$file = "{$lang}/colecciones/{$name}.json";
			if ( ! $this->s->has( $file ) ) {
				$this->log( "  (sin {$file}: la colección {$name} no se traduce)" );
				continue;
			}
			$t    = $this->s->json( $file );
			$tipo = self::tipo( (string) $c['tipo'] );
			foreach ( (array) ( $c['taxonomias'] ?? array() ) as $k => $def ) {
				$tax = self::tipo( (string) $k );
				foreach ( (array) ( $def['terminos'] ?? array() ) as $term ) {
					$nombre = $t['terminos'][ $k ][ $term['slug'] ] ?? null;
					if ( null === $nombre ) {
						throw new \RuntimeException( "idiomas: el término «{$term['slug']}» no tiene nombre en {$file} (terminos.{$k})" );
					}
					$id                                     = $this->traduccion( 'term', $tax, (int) ( $this->terms[ $tax ][ $term['slug'] ]['id'] ?? 0 ), array( 'name' => (string) $nombre ), "{$term['slug']}-{$lang}", "{$name}: término {$lang} {$nombre}", $lang );
					$tr['terms'][ $tax ][ $term['slug'] ] = array( 'id' => $id, 'link' => $id ? $this->enlace_termino( $id, $tax ) : '' );
				}
			}
			$sin_c = (array) ( $t['sin_traducir'] ?? array() );
			foreach ( array_values( (array) ( $c['elementos'] ?? array() ) ) as $i => $e ) {
				if ( in_array( $e['slug'], $sin_c, true ) ) {
					continue;
				}
				$over = $t['elementos'][ $e['slug'] ] ?? null;
				if ( null === $over ) {
					throw new \RuntimeException( "idiomas: «{$e['slug']}» no está en {$file} (elementos) ni en «sin_traducir»" );
				}
				$merged = array_merge( $e, array_intersect_key( (array) $over, array_flip( array( 'titulo', 'extracto', 'contenido', 'meta' ) ) ) );
				if ( isset( $over['textos'] ) ) {
					$raw                     = isset( $e['contenido_fichero'] ) ? $this->s->text( (string) $e['contenido_fichero'] ) : (string) ( $e['contenido'] ?? '' );
					$merged['contenido']     = Traduccion::traducir( $raw, (array) $over, "{$file} {$e['slug']}" );
					unset( $merged['contenido_fichero'] );
				}
				if ( isset( $over['meta'] ) ) {
					$merged['meta'] = array_merge( (array) ( $e['meta'] ?? array() ), (array) $over['meta'] );
				}
				unset( $merged['padre'] );
				$origen = $this->buscar( $tipo, (string) $e['slug'] );
				$this->traduccion( 'post', $tipo, $origen ? $origen->ID : 0, $this->datos_elemento( $c, $merged, $i, "{$file} {$e['slug']}", $tr ), "{$e['slug']}-{$lang}", "{$name} {$lang} {$e['slug']}", $lang );
			}
		}

		// 5. The content of the translated pages: the original with the pairs of <lang>/paginas/<slug>.json.
		foreach ( array_values( (array) ( $this->paginas['paginas'] ?? array() ) ) as $i => $p ) {
			$slug = (string) $p['slug'];
			if ( in_array( $slug, $sin, true ) ) {
				continue;
			}
			$t    = $par( $slug );
			$page = $tr['pages'][ $slug ];
			if ( empty( $made[ $slug ] ) && ! $this->pisa( "{$lang}/{$t['slug']}" ) ) {
				$this->say( 'igual', "página {$lang}/{$t['slug']} (#{$page['id']}): ya existe; las traducciones se hacen en WPML (--pisar={$lang}/{$t['slug']} para reescribirla)" );
				continue;
			}
			$tabla   = "{$lang}/paginas/{$slug}.json";
			$content = $this->rellenar( Traduccion::traducir( $this->s->text( "paginas/{$slug}.html" ), $this->s->json( $tabla ), $tabla ), $tabla, $tr );
			$d       = array( 'post_title' => (string) $t['titulo'], 'post_status' => 'publish', 'post_parent' => 0, 'menu_order' => $i, 'post_content' => $content );
			if ( isset( $p['plantilla'] ) ) {
				$d['page_template'] = (string) $p['plantilla'];
			}
			if ( isset( $t['descripcion'] ) ) {
				$d['post_excerpt'] = (string) $t['descripcion'];
			}
			if ( ! $page['id'] ) {
				$this->say( 'actualizar', "página {$lang}/{$t['slug']}" );
				continue;
			}
			$this->guardar_id( (int) $page['id'], 'page', (string) $t['slug'], $d, "página {$lang}/{$t['slug']}" );
		}

		// 6. Menus: the same items with their translated text and the translated page (or the original's link).
		$menus  = (array) ( $this->s->json( 'menus.json', array( 'menus' => array() ) )['menus'] ?? array() );
		$tmenus = (array) ( $this->s->json( "{$lang}/menus.json", array( 'menus' => array() ) )['menus'] ?? array() );
		foreach ( $menus as $menu ) {
			$t = null;
			foreach ( $tmenus as $m ) {
				if ( $m['slug'] === $menu['slug'] ) {
					$t = $m;
				}
			}
			$same = $t && count( $t['elementos'] ) === count( $menu['elementos'] );
			foreach ( $same ? $t['elementos'] : array() as $k => $it ) {
				$o    = $menu['elementos'][ $k ];
				$same = $same && ( $it['pagina'] ?? null ) === ( $o['pagina'] ?? null ) && ( $it['url'] ?? null ) === ( $o['url'] ?? null ) && ( $it['categoria'] ?? $it['termino'] ?? null ) === ( $o['categoria'] ?? $o['termino'] ?? null );
			}
			if ( ! $same ) {
				throw new \RuntimeException( "idiomas: el menú «{$menu['slug']}» de {$lang}/menus.json no tiene los mismos elementos que el original" );
			}
			$items    = array_map( fn( $it ) => $this->item_menu( "{$menu['slug']}-{$lang}", $it, $tr['pages'], $tr['terms'] ), (array) $t['elementos'] );
			$original = $this->buscar( 'wp_navigation', (string) $menu['slug'] );
			$this->traduccion( 'post', 'wp_navigation', $original ? $original->ID : 0, array( 'post_title' => (string) $t['titulo'], 'post_status' => 'publish', 'post_content' => implode( "\n", $items ) ), "{$menu['slug']}-{$lang}", "menú {$menu['slug']}-{$lang} (" . count( $items ) . ' enlaces)', $lang );
		}

		// 7. The tagline (String Translation «WP» / «Tagline»), if there is one.
		$lema = (string) ( $this->s->json( "{$lang}/empresa.json", array() )['sitio']['lema'] ?? '' );
		$orig = (string) ( $this->empresa['sitio']['lema'] ?? '' );
		if ( $orig && $lema ) {
			$this->say( 'actualizar', "lema en {$lang}: «{$lema}»" );
			if ( ! $this->seco ) {
				Wpml::cadena( 'WP', 'Tagline', $orig, $lang, $lema );
			}
		}
	}

	// ------------------------------------------------------------ util

	/** A request to one of the plugin's own routes, inside WordPress (no HTTP). */
	private function rest( string $method, string $route, ?array $body = null ): array {
		$req = new \WP_REST_Request( $method, $route );
		if ( null !== $body ) {
			$req->set_header( 'content-type', 'application/json' );
			$req->set_body( (string) wp_json_encode( $body ) );
		}
		$res  = rest_do_request( $req );
		$data = rest_get_server()->response_to_data( $res, false );
		if ( $res->is_error() || $res->get_status() >= 300 ) {
			throw new \RuntimeException( "{$method} {$route} → {$res->get_status()}: " . substr( (string) wp_json_encode( $data ), 0, 300 ) . ( 404 === $res->get_status() ? ' (¿módulo apagado?)' : '' ) );
		}
		return (array) $data;
	}

	private static function sort_keys( $v ) {
		if ( ! is_array( $v ) ) {
			return $v;
		}
		if ( array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
			ksort( $v );
		}
		return array_map( array( self::class, 'sort_keys' ), $v );
	}

	public static function same_json( array $a, array $b ): bool {
		return wp_json_encode( self::sort_keys( $a ) ) === wp_json_encode( self::sort_keys( $b ) );
	}
}
