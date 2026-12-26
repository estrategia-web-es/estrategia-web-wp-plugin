<?php
namespace EstrategiaWeb\Despliegue;

use EstrategiaWeb\Migraciones\Runner;

defined( 'ABSPATH' ) || exit;

/**
 * The REST routes estrategia-web/v1/despliegue/*. The what and why:
 * modules/despliegue/module.php.
 */
final class Api {

	const NS        = 'estrategia-web/v1';
	const CAP_LEER  = 'estrategia_web_leer';
	const CAP_ESCR  = 'estrategia_web_desplegar';

	public static function hook(): void {
		add_action( 'rest_api_init', array( self::class, 'rutas' ) );
		add_action( 'init', array( self::class, 'roles' ) );
	}

	/**
	 * Two roles that carry ONLY the new capabilities (and not «read», so they
	 * cannot even enter the dashboard): tafona-lectura (estado) and
	 * tafona-despliegue (everything). The client's administrator has neither.
	 */
	public static function roles(): void {
		if ( ! get_role( 'tafona-lectura' ) ) {
			add_role( 'tafona-lectura', 'Tafona (lectura)', array( self::CAP_LEER => true ) );
		}
		if ( ! get_role( 'tafona-despliegue' ) ) {
			add_role( 'tafona-despliegue', 'Tafona (despliegue)', array( self::CAP_LEER => true, self::CAP_ESCR => true ) );
		}
	}

	public static function permiso_leer(): bool {
		return current_user_can( self::CAP_LEER );
	}

	public static function permiso_escribir(): bool {
		return current_user_can( self::CAP_ESCR );
	}

	public static function rutas(): void {
		$base = 'despliegue/';
		register_rest_route( self::NS, $base . 'estado', array( 'methods' => 'GET', 'callback' => array( self::class, 'estado' ), 'permission_callback' => array( self::class, 'permiso_leer' ) ) );
		$post = array(
			'copia'   => array(
				'id' => array( 'type' => 'string', 'required' => false ),
			),
			'paquete' => array(
				// Not «required»: above post_max_size PHP empties the body, and WordPress would answer
				// «missing parameter» before rechazo_envio() can say why.
				'tipo'    => array( 'type' => 'string', 'required' => false, 'enum' => array( 'tema', 'plugin' ) ),
				'slug'    => array( 'type' => 'string', 'required' => false ),
				'sha256'  => array( 'type' => 'string', 'required' => false ),
				'release' => array( 'type' => 'string', 'required' => false ),
			),
			'migrar'  => array(
				'seco' => array( 'type' => 'boolean', 'required' => false, 'default' => true ),
			),
			'deshacer' => array(
				'tipo' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'tema', 'plugin' ) ),
				'slug' => array( 'type' => 'string', 'required' => true ),
			),
			'purgar'  => array(),
		);
		foreach ( $post as $nombre => $args ) {
			register_rest_route(
				self::NS,
				$base . $nombre,
				array(
					'methods'             => 'POST',
					'callback'            => static fn( \WP_REST_Request $r ) => self::con_bloqueo( $nombre, $r ),
					'permission_callback' => array( self::class, 'permiso_escribir' ),
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * Runs one operation holding the lock (one at a time) and logs it.
	 */
	private static function con_bloqueo( string $op, \WP_REST_Request $r ) {
		if ( ! Registro::bloquear() ) {
			return new \WP_REST_Response( array( 'ok' => false, 'detalle' => 'Hay otra operación en curso.' ), 409 );
		}
		try {
			$out = self::$op( $r );
		} catch ( \Throwable $e ) {
			$out = array( 'ok' => false, 'detalle' => $e->getMessage() );
		} finally {
			Registro::liberar();
		}
		return new \WP_REST_Response( $out, ! empty( $out['ok'] ) ? 200 : ( $out['http'] ?? 422 ) );
	}

	public static function estado(): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$tema     = wp_get_theme();
		$plugins  = array();
		$activos  = (array) get_option( 'active_plugins', array() );
		foreach ( get_plugins() as $fichero => $p ) {
			$plugins[] = array( 'fichero' => $fichero, 'version' => $p['Version'], 'activo' => in_array( $fichero, $activos, true ) );
		}
		// The runner is always loaded here (module.php): «modulo» says whether migraciones is switched on.
		$hechas = Runner::done();
		$mig    = array(
			'modulo'     => \EstrategiaWeb\Modules::is_active( 'migraciones' ),
			'pendientes' => Runner::pending_names(),
			'aplicadas'  => count( array_filter( $hechas, static fn( $d ) => 'ok' === ( $d['resultado'] ?? '' ) ) ),
			'fallidas'   => array_keys( array_filter( $hechas, static fn( $d ) => 'ok' !== ( $d['resultado'] ?? '' ) ) ),
		);
		$copias = Copia::lista();
		$dir    = (string) get_option( Copia::OPT_DIR, '' );
		$raices = array(
			'tema'   => Paquete::raiz( 'tema' ),
			'plugin' => Paquete::raiz( 'plugin' ),
		);
		$ant    = array();
		foreach ( $raices as $tipo => $raiz ) {
			foreach ( (array) glob( $raiz . '/*.ant', GLOB_ONLYDIR ) as $d ) {
				$ant[] = array( 'tipo' => $tipo, 'slug' => basename( $d, '.ant' ) );
			}
		}
		return array(
			'ok'          => true,
			'wordpress'   => get_bloginfo( 'version' ),
			'php'         => PHP_VERSION,
			'limites'     => array(
				'max_execution_time' => ini_get( 'max_execution_time' ),
				'memory_limit'       => ini_get( 'memory_limit' ),
				'upload_max_filesize' => ini_get( 'upload_max_filesize' ),
				'post_max_size'      => ini_get( 'post_max_size' ),
			),
			'tema'        => array( 'slug' => $tema->get_stylesheet(), 'version' => (string) $tema->get( 'Version' ) ),
			'plugins'     => $plugins,
			'migraciones' => $mig,
			'copias'      => array(
				'guardadas'     => count( $copias ),
				'ultima'        => $copias ? end( $copias ) : null,
				'fuera_de_raiz' => '' !== $dir && Copia::fuera_de_raiz( $dir ),
			),
			'ant'         => $ant,
			'zip'         => class_exists( '\ZipArchive' ),
		);
	}

	private static function copia( \WP_REST_Request $r ): array {
		$limite = (int) ini_get( 'max_execution_time' );
		$seg    = $limite > 0 ? max( 5, min( 25, $limite - 5 ) ) : 25;
		$id     = (string) $r->get_param( 'id' );
		$res    = Copia::trabajar( '' === $id ? null : $id, $seg );
		Registro::anotar( 'copia', $res['ok'] ? ( $res['completa'] ? 'ok' : 'en curso' ) : 'error', '', $res['sha256'], $res['detalle'] );
		return $res;
	}

	private static function paquete( \WP_REST_Request $r ): array {
		$ficheros = $r->get_file_params();
		$zip      = $ficheros['zip'] ?? null;
		$rechazo  = self::rechazo_envio(
			(int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$zip,
			array_map( static fn( $k ) => (string) $r->get_param( $k ), array( 'tipo' => 'tipo', 'slug' => 'slug', 'sha256' => 'sha256' ) ),
			(string) ini_get( 'post_max_size' ),
			(string) ini_get( 'upload_max_filesize' )
		);
		if ( $rechazo ) {
			Registro::anotar( 'paquete', 'error', (string) $r->get_param( 'release' ), '', $rechazo['detalle'] );
			return $rechazo;
		}
		$res = Paquete::desplegar( (string) $r->get_param( 'tipo' ), (string) $r->get_param( 'slug' ), $zip['tmp_name'], (string) $r->get_param( 'sha256' ) );
		Registro::anotar( 'paquete', $res['ok'] ? 'ok' : ( $res['revertido'] ? 'revertido' : 'error' ), (string) $r->get_param( 'release' ), strtolower( (string) $r->get_param( 'sha256' ) ), $r->get_param( 'tipo' ) . ' ' . $r->get_param( 'slug' ) . ': ' . $res['detalle'] . ' ' . $res['visita'] );
		return $res;
	}

	/**
	 * Why an upload cannot be deployed before even looking at the zip, or null.
	 * A body above post_max_size arrives EMPTY (no fields, no file), and a file
	 * above upload_max_filesize arrives with an error and no content: both must
	 * say so, not «missing field» or «sha256 mismatch».
	 *
	 * @param array<string,mixed>|null $zip    The entry of $_FILES, if any.
	 * @param array<string,string>     $campos tipo, slug and sha256 as received.
	 * @return array{ok:bool,revertido:bool,http:int,detalle:string}|null
	 */
	public static function rechazo_envio( int $bytes, ?array $zip, array $campos, string $post_max, string $upload_max ): ?array {
		$no     = static fn( int $http, string $detalle ) => array( 'ok' => false, 'revertido' => false, 'http' => $http, 'detalle' => $detalle );
		$limite = wp_convert_hr_to_bytes( $post_max ); // 0 = no limit.
		if ( $limite > 0 && $bytes > $limite ) {
			return $no( 413, sprintf( 'El envío (%d bytes) pasa de post_max_size (%s) de este PHP y ha llegado vacío: el zip no cabe.', $bytes, $post_max ) );
		}
		if ( $zip && UPLOAD_ERR_INI_SIZE === (int) ( $zip['error'] ?? 0 ) ) {
			return $no( 413, sprintf( 'El zip pasa de upload_max_filesize (%s) de este PHP.', $upload_max ) );
		}
		if ( ! $zip || ! empty( $zip['error'] ) || empty( $zip['tmp_name'] ) ) {
			return $no( 400, sprintf( 'Falta el zip (campo «zip») o no llegó entero (error de PHP %d).', (int) ( $zip['error'] ?? UPLOAD_ERR_NO_FILE ) ) );
		}
		$faltan = array_keys( array_filter( $campos, static fn( $v ) => '' === $v ) );
		return $faltan ? $no( 400, 'Faltan campos: ' . implode( ', ', $faltan ) . '.' ) : null;
	}

	private static function migrar( \WP_REST_Request $r ): array {
		$seco = (bool) rest_sanitize_boolean( $r->get_param( 'seco' ) );
		$res  = Runner::run( $seco );
		Registro::anotar( $seco ? 'migrar (seco)' : 'migrar', $res['status'], '', '', implode( ',', $res['applied'] ) . ( $res['failed'] ? ' falló ' . $res['failed'] . ': ' . $res['detail'] : '' ) );
		return array( 'ok' => 'ok' === $res['status'], 'seco' => $seco, 'http' => 'locked' === $res['status'] ? 409 : 422 ) + $res;
	}

	private static function deshacer( \WP_REST_Request $r ): array {
		$res = Paquete::deshacer( (string) $r->get_param( 'tipo' ), (string) $r->get_param( 'slug' ) );
		Registro::anotar( 'deshacer', $res['ok'] ? 'ok' : 'error', '', '', $r->get_param( 'tipo' ) . ' ' . $r->get_param( 'slug' ) . ': ' . $res['detalle'] );
		return $res;
	}

	private static function purgar(): array {
		$hecho = Purga::ejecutar();
		Registro::anotar( 'purgar', 'ok', '', '', implode( ',', $hecho ) );
		return array( 'ok' => true, 'purgado' => $hecho );
	}
}
