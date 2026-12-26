<?php
namespace EstrategiaWeb\Despliegue;

defined( 'ABSPATH' ) || exit;

/**
 * Database dump in PHP ($wpdb), in chunks and resumable: a call works until
 * its time budget runs out and says «not finished»; the caller repeats it with
 * the same id and it goes on where it stopped. The last 5 are kept.
 *
 * Where: outside the web root if the folder above WordPress is writable and
 * really outside it (not so when WordPress lives in a subfolder); if not,
 * inside wp-content/ under a random name. Either way with an .htaccess that
 * denies it and an index.php. (nginx ignores .htaccess: the random name is then
 * the only protection, and estado reports which case it is.)
 */
final class Copia {

	const OPT_DIR    = 'estrategia_web_despliegue_dir';
	const OPT_COPIAS = 'estrategia_web_despliegue_copias';
	const OPT_ESTADO = 'estrategia_web_despliegue_copia_en_curso';
	const GUARDAR    = 5;
	const LOTE       = 500;

	const SIN_ESCRIBIR = 'No se pudo escribir la copia: revisa el espacio en disco.';

	/**
	 * The folder for the dumps, created if it does not exist.
	 *
	 * @return array{dir:string,fuera_de_raiz:bool}
	 */
	public static function carpeta( ?string $fuera = null, ?string $dentro = null ): array {
		$guardada = (string) get_option( self::OPT_DIR, '' );
		if ( '' !== $guardada && is_dir( $guardada ) && is_writable( $guardada ) ) {
			return array( 'dir' => $guardada, 'fuera_de_raiz' => self::fuera_de_raiz( $guardada ) );
		}
		$fuera = $fuera ?? dirname( untrailingslashit( ABSPATH ) );
		if ( is_dir( $fuera ) && is_writable( $fuera ) && self::fuera_de_raiz( $fuera ) ) {
			$dir = rtrim( $fuera, '/' ) . '/copias-' . bin2hex( random_bytes( 6 ) );
			if ( wp_mkdir_p( $dir ) ) {
				self::proteger( $dir );
				update_option( self::OPT_DIR, $dir, false );
				return array( 'dir' => $dir, 'fuera_de_raiz' => true );
			}
		}
		$dentro = $dentro ?? WP_CONTENT_DIR;
		$dir    = rtrim( $dentro, '/' ) . '/copias-' . bin2hex( random_bytes( 12 ) );
		wp_mkdir_p( $dir );
		self::proteger( $dir );
		update_option( self::OPT_DIR, $dir, false );
		return array( 'dir' => $dir, 'fuera_de_raiz' => false );
	}

	/**
	 * Whether no URL can reach $ruta: not inside WordPress, wp-content or the
	 * server's DOCUMENT_ROOT (which is above ABSPATH when WordPress is in a subfolder).
	 */
	public static function fuera_de_raiz( string $ruta ): bool {
		$norma  = static fn( string $p ) => rtrim( wp_normalize_path( $p ), '/' ) . '/';
		$raices = array( ABSPATH, WP_CONTENT_DIR, (string) ( $_SERVER['DOCUMENT_ROOT'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( array_filter( $raices ) as $raiz ) {
			// As written and with the links resolved: inside by either is inside.
			foreach ( array( array( $ruta, $raiz ), array( (string) realpath( $ruta ), (string) realpath( $raiz ) ) ) as list( $r, $base ) ) {
				if ( '' !== $r && '' !== $base && 0 === strpos( $norma( $r ), $norma( $base ) ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * The .htaccess that denies the folder and an index.php, wherever it is.
	 */
	private static function proteger( string $dir ): void {
		file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Saved dumps: id => array( fecha, bytes, sha256, archivo ).
	 */
	public static function lista(): array {
		return (array) get_option( self::OPT_COPIAS, array() );
	}

	/**
	 * Works for $segundos on the dump $id (null = start a new one).
	 *
	 * @return array{ok:bool,completa:bool,id:string,detalle:string,bytes:int,sha256:string}
	 */
	public static function trabajar( ?string $id, int $segundos, ?array $carpeta = null ): array {
		global $wpdb;
		$res = array( 'ok' => false, 'completa' => false, 'id' => '', 'detalle' => '', 'bytes' => 0, 'sha256' => '' );
		$fin = microtime( true ) + max( 1, $segundos );

		$carpeta = $carpeta ?? self::carpeta();
		$estado  = (array) get_option( self::OPT_ESTADO, array() );
		if ( null !== $id && '' !== $id ) {
			if ( empty( $estado['id'] ) || $estado['id'] !== $id ) {
				$res['detalle'] = 'No hay una copia en curso con ese id.';
				return $res;
			}
		} else {
			$tablas = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
			// A failed query gives an empty list, and a dump with no tables would pass for complete.
			if ( '' !== (string) $wpdb->last_error || ! $tablas ) {
				$res['detalle'] = 'No se pudo leer la lista de tablas. ' . $wpdb->last_error;
				return $res;
			}
			$estado = array(
				'id'     => bin2hex( random_bytes( 8 ) ),
				'tablas' => array_values( $tablas ),
				'i'      => 0,
				'fila'   => 0,
				'inicio' => gmdate( 'Y-m-d H:i:s' ),
			);
			$nueva    = $carpeta['dir'] . '/copia-' . $estado['id'] . '.sql.part';
			$cabecera = "-- Estrategia Web: copia de {$wpdb->dbname} el {$estado['inicio']} UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";
			if ( strlen( $cabecera ) !== file_put_contents( $nueva, $cabecera ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				if ( is_file( $nueva ) ) {
					unlink( $nueva ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
				$res['detalle'] = self::SIN_ESCRIBIR;
				return $res;
			}
			$estado['bytes'] = strlen( $cabecera );
			update_option( self::OPT_ESTADO, $estado, false );
		}
		$res['id'] = $estado['id'];
		$parte     = $carpeta['dir'] . '/copia-' . $estado['id'] . '.sql.part';
		$fh        = is_file( $parte ) ? fopen( $parte, 'r+b' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		// What is past the last checkpoint was written by a call the host cut: it is written again.
		if ( ! $fh || fstat( $fh )['size'] < $estado['bytes'] || ! ftruncate( $fh, $estado['bytes'] ) || 0 !== fseek( $fh, 0, SEEK_END ) ) {
			$res['detalle'] = 'No se pudo seguir el fichero de la copia: empieza una nueva.';
			return $res;
		}

		$n     = count( $estado['tablas'] );
		$error = '';
		while ( '' === $error && $estado['i'] < $n && microtime( true ) < $fin ) {
			$tabla = $estado['tablas'][ $estado['i'] ];
			$q     = '`' . str_replace( '`', '``', $tabla ) . '`';
			if ( 0 === (int) $estado['fila'] ) {
				$crear = $wpdb->get_row( "SHOW CREATE TABLE $q", ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( '' !== (string) $wpdb->last_error || ! $crear || empty( $crear[1] ) ) {
					$error = 'No se pudo leer la estructura de ' . $tabla . '. ' . $wpdb->last_error;
					break;
				}
				if ( ! self::escribir( $fh, "DROP TABLE IF EXISTS $q;\n{$crear[1]};\n\n" ) ) {
					$error = self::SIN_ESCRIBIR;
					break;
				}
			}
			$orden = self::orden( $q, $tabla );
			if ( null === $orden ) {
				$error = 'Error leyendo las claves de ' . $tabla . ': ' . $wpdb->last_error;
				break;
			}
			do { // At least one batch per visit to a table, so the structure is never written twice.
				$filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $q $orden LIMIT %d OFFSET %d", self::LOTE, (int) $estado['fila'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
				// With ARRAY_A a failed query gives array(), like the end of the table: only last_error tells.
				if ( '' !== (string) $wpdb->last_error ) {
					$error = 'Error leyendo ' . $tabla . ': ' . $wpdb->last_error;
					break;
				}
				if ( ! $filas ) {
					if ( ! self::escribir( $fh, "\n" ) ) {
						$error = self::SIN_ESCRIBIR;
						break;
					}
					$estado['i']++;
					$estado['fila'] = 0;
					if ( ! self::apuntar( $fh, $estado ) ) {
						$error = self::SIN_ESCRIBIR;
					}
					break;
				}
				$valores = array();
				foreach ( $filas as $fila ) {
					$valores[] = '(' . implode( ',', array_map( array( self::class, 'literal' ), $fila ) ) . ')';
				}
				if ( ! self::escribir( $fh, "INSERT INTO $q VALUES\n" . implode( ",\n", $valores ) . ";\n" ) ) {
					$error = self::SIN_ESCRIBIR;
					break;
				}
				$estado['fila'] += count( $filas );
				if ( ! self::apuntar( $fh, $estado ) ) {
					$error = self::SIN_ESCRIBIR;
					break;
				}
			} while ( microtime( true ) < $fin );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		// The last checkpoint stays: the same id goes on from there.
		if ( '' !== $error ) {
			$res['detalle'] = $error;
			return $res;
		}

		if ( $estado['i'] < $n ) {
			$res['ok']      = true;
			$res['detalle'] = sprintf( 'En curso: tabla %d de %d. Repite la petición con este id.', $estado['i'] + 1, $n );
			return $res;
		}

		$final = $carpeta['dir'] . '/copia-' . $estado['id'] . '.sql';
		if ( ! rename( $parte, $final ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			$res['detalle'] = 'No se pudo cerrar el fichero de la copia.';
			return $res;
		}
		delete_option( self::OPT_ESTADO );
		$res['ok']       = true;
		$res['completa'] = true;
		$res['bytes']    = (int) filesize( $final );
		$res['sha256']   = (string) hash_file( 'sha256', $final );
		$res['detalle']  = 'Copia completa.';
		$copias          = self::lista();
		$copias[ $estado['id'] ] = array(
			'fecha'   => gmdate( 'Y-m-d H:i:s' ),
			'bytes'   => $res['bytes'],
			'sha256'  => $res['sha256'],
			'archivo' => basename( $final ),
		);
		$copias = self::recortar( $copias, $carpeta['dir'] );
		update_option( self::OPT_COPIAS, $copias, false );
		return $res;
	}

	/**
	 * Whether all of $texto reached the file (not so with the disk or the quota full).
	 *
	 * @param resource $fh    The .part.
	 * @param string   $texto What to add.
	 */
	private static function escribir( $fh, string $texto ): bool {
		return strlen( $texto ) === fwrite( $fh, $texto ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	}

	/**
	 * Checkpoint after each batch: where to go on and how long the .part is by then.
	 * False, and nothing noted, if the batch could not be flushed to the file.
	 *
	 * @param resource            $fh     The .part.
	 * @param array<string,mixed> $estado State of the dump.
	 */
	private static function apuntar( $fh, array $estado ): bool {
		if ( ! fflush( $fh ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fflush
			return false;
		}
		$estado['bytes'] = (int) ftell( $fh );
		update_option( self::OPT_ESTADO, $estado, false );
		return true;
	}

	/**
	 * Keeps the last GUARDAR dumps and deletes the files of the rest.
	 */
	public static function recortar( array $copias, string $dir ): array {
		uasort( $copias, static fn( $a, $b ) => strcmp( (string) $a['fecha'], (string) $b['fecha'] ) );
		while ( count( $copias ) > self::GUARDAR ) {
			$viejo = array_key_first( $copias );
			@unlink( $dir . '/' . basename( (string) $copias[ $viejo ]['archivo'] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			unset( $copias[ $viejo ] );
		}
		return $copias;
	}

	/**
	 * Stable order for LIMIT/OFFSET: the primary key if the table has one; null if the keys could not be read.
	 */
	private static function orden( string $q, string $tabla ): ?string {
		global $wpdb;
		$claves = (array) $wpdb->get_results( "SHOW KEYS FROM $q WHERE Key_name = 'PRIMARY'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		if ( ! $claves ) {
			return '';
		}
		usort( $claves, static fn( $a, $b ) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index'] );
		return 'ORDER BY ' . implode( ',', array_map( static fn( $k ) => '`' . str_replace( '`', '``', $k['Column_name'] ) . '`', $claves ) );
	}

	/**
	 * One value as an SQL literal.
	 *
	 * @param mixed $v Value.
	 */
	public static function literal( $v ): string {
		global $wpdb;
		if ( null === $v ) {
			return 'NULL';
		}
		// _real_escape() turns every % into a placeholder that only $wpdb->query() removes: this goes to a file.
		return "'" . $wpdb->remove_placeholder_escape( $wpdb->_real_escape( (string) $v ) ) . "'"; // phpcs:ignore WordPress.DB.RestrictedFunctions
	}
}
