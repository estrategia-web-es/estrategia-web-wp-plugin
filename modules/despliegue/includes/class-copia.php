<?php
namespace EstrategiaWeb\Despliegue;

defined( 'ABSPATH' ) || exit;

/**
 * Database dump in PHP ($wpdb), in chunks and resumable: a call works until
 * its time budget runs out and says «not finished»; the caller repeats it with
 * the same id and it goes on where it stopped. The last 5 are kept.
 *
 * Where: outside the web root if the folder above WordPress is writable; if
 * not, inside wp-content/ under a random name, with an .htaccess that denies
 * it and an index.php. (nginx ignores .htaccess: the random name is then the
 * only protection, and estado reports which case it is.)
 */
final class Copia {

	const OPT_DIR    = 'estrategia_web_despliegue_dir';
	const OPT_COPIAS = 'estrategia_web_despliegue_copias';
	const OPT_ESTADO = 'estrategia_web_despliegue_copia_en_curso';
	const GUARDAR    = 5;
	const LOTE       = 500;

	/**
	 * The folder for the dumps, created if it does not exist.
	 *
	 * @return array{dir:string,fuera_de_raiz:bool}
	 */
	public static function carpeta( ?string $fuera = null, ?string $dentro = null ): array {
		$guardada = (string) get_option( self::OPT_DIR, '' );
		if ( '' !== $guardada && is_dir( $guardada ) && is_writable( $guardada ) ) {
			return array( 'dir' => $guardada, 'fuera_de_raiz' => false === strpos( wp_normalize_path( $guardada ), wp_normalize_path( ABSPATH ) ) );
		}
		$fuera = $fuera ?? dirname( untrailingslashit( ABSPATH ) );
		if ( is_dir( $fuera ) && is_writable( $fuera ) ) {
			$dir = rtrim( $fuera, '/' ) . '/copias-' . bin2hex( random_bytes( 6 ) );
			if ( wp_mkdir_p( $dir ) ) {
				file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				update_option( self::OPT_DIR, $dir, false );
				return array( 'dir' => $dir, 'fuera_de_raiz' => true );
			}
		}
		$dentro = $dentro ?? WP_CONTENT_DIR;
		$dir    = rtrim( $dentro, '/' ) . '/copias-' . bin2hex( random_bytes( 12 ) );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $dir . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		update_option( self::OPT_DIR, $dir, false );
		return array( 'dir' => $dir, 'fuera_de_raiz' => false );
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
			$estado = array(
				'id'     => bin2hex( random_bytes( 8 ) ),
				'tablas' => array_values( $tablas ),
				'i'      => 0,
				'fila'   => 0,
				'inicio' => gmdate( 'Y-m-d H:i:s' ),
			);
			file_put_contents( $carpeta['dir'] . '/copia-' . $estado['id'] . '.sql.part', "-- Estrategia Web: copia de {$wpdb->dbname} el {$estado['inicio']} UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$res['id'] = $estado['id'];
		$parte     = $carpeta['dir'] . '/copia-' . $estado['id'] . '.sql.part';
		$fh        = fopen( $parte, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			$res['detalle'] = 'No se pudo escribir en la carpeta de copias.';
			return $res;
		}

		$n = count( $estado['tablas'] );
		while ( $estado['i'] < $n && microtime( true ) < $fin ) {
			$tabla = $estado['tablas'][ $estado['i'] ];
			$q     = '`' . str_replace( '`', '``', $tabla ) . '`';
			if ( 0 === (int) $estado['fila'] ) {
				$crear = $wpdb->get_row( "SHOW CREATE TABLE $q", ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( ! $crear || empty( $crear[1] ) ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					$res['detalle'] = 'No se pudo leer la estructura de ' . $tabla . '.';
					return $res;
				}
				fwrite( $fh, "DROP TABLE IF EXISTS $q;\n{$crear[1]};\n\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			}
			$orden = self::orden( $q, $tabla );
			do { // At least one batch per visit to a table, so the structure is never written twice.
				$filas = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $q $orden LIMIT %d OFFSET %d", self::LOTE, (int) $estado['fila'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnsupportedPlaceholder
				if ( null === $filas ) {
					fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					$res['detalle'] = 'Error leyendo ' . $tabla . ': ' . $wpdb->last_error;
					return $res;
				}
				if ( ! $filas ) {
					$estado['i']++;
					$estado['fila'] = 0;
					fwrite( $fh, "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					break;
				}
				$valores = array();
				foreach ( $filas as $fila ) {
					$valores[] = '(' . implode( ',', array_map( array( self::class, 'literal' ), $fila ) ) . ')';
				}
				fwrite( $fh, "INSERT INTO $q VALUES\n" . implode( ",\n", $valores ) . ";\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				$estado['fila'] += count( $filas );
			} while ( microtime( true ) < $fin );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( $estado['i'] < $n ) {
			update_option( self::OPT_ESTADO, $estado, false );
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
	 * Stable order for LIMIT/OFFSET: the primary key if the table has one.
	 */
	private static function orden( string $q, string $tabla ): string {
		global $wpdb;
		$claves = (array) $wpdb->get_results( "SHOW KEYS FROM $q WHERE Key_name = 'PRIMARY'", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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
		return "'" . $wpdb->_real_escape( (string) $v ) . "'"; // phpcs:ignore WordPress.DB.RestrictedFunctions
	}
}
