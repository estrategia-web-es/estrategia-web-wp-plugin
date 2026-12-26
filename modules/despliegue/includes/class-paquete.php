<?php
namespace EstrategiaWeb\Despliegue;

defined( 'ABSPATH' ) || exit;

/**
 * Puts a theme or plugin zip in place with a swap of folders, visits the site
 * and, if it answers with an error, puts the old one back IN THAT SAME REQUEST.
 *
 * THE TRAP (issue #43): this process keeps the OLD code in memory, which is why
 * the roll-back works even when what is deployed is this very plugin. But
 * after the swap, nothing here may load a class or a file that is not already
 * loaded: it would read the new one (or not find it). So: every class of the
 * module is loaded by module.php before anything runs, the code after the swap
 * (visitar, revertir, borrar) is in THIS class and uses only PHP and WordPress
 * core functions, and it does not translate (__() could read the new
 * languages/ files). Do not add a require, an autoloader, a class_exists() that
 * triggers one, or a function of another plugin after intercambiar().
 */
final class Paquete {

	const MAX_BYTES = 536870912; // 512 MB uncompressed: a zip bomb stops here.

	/**
	 * Folder where themes or plugins live.
	 */
	public static function raiz( string $tipo ): string {
		return 'tema' === $tipo ? get_theme_root() : WP_PLUGIN_DIR;
	}

	public static function slug_valido( string $slug ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/', $slug );
	}

	/**
	 * Is this path inside «<slug>/»? No absolute path, no «..», no backslash,
	 * no drive letter, no NUL.
	 */
	public static function ruta_segura( string $name, string $slug ): bool {
		if ( '' === $name || false !== strpos( $name, "\0" ) || false !== strpos( $name, '\\' ) ) {
			return false;
		}
		if ( '/' === $name[0] || ( strlen( $name ) > 1 && ':' === $name[1] ) ) {
			return false;
		}
		if ( 0 !== strpos( $name, $slug . '/' ) ) {
			return false;
		}
		foreach ( explode( '/', $name ) as $part ) {
			if ( '..' === $part ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Checks the zip WITHOUT extracting. Returns '' if it is fine, or why not.
	 */
	public static function revisar_zip( string $zip_path, string $slug ): string {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return 'Este PHP no tiene la extensión zip.';
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return 'No es un zip válido.';
		}
		$total = 0;
		$base  = false;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$st   = $zip->statIndex( $i );
			$name = (string) ( $st['name'] ?? '' );
			if ( ! self::ruta_segura( $name, $slug ) ) {
				$zip->close();
				return 'Una ruta del zip sale de su carpeta: ' . substr( $name, 0, 120 );
			}
			if ( $zip->getExternalAttributesIndex( $i, $os, $attr ) && \ZipArchive::OPSYS_UNIX === $os && 0120000 === ( ( $attr >> 16 ) & 0170000 ) ) {
				$zip->close();
				return 'El zip lleva un enlace simbólico: ' . substr( $name, 0, 120 );
			}
			$total += (int) $st['size'];
			if ( $total > self::MAX_BYTES ) {
				$zip->close();
				return 'El zip descomprimido pasa de 512 MB.';
			}
			if ( '/' !== substr( $name, -1 ) ) {
				$base = true;
			}
		}
		$zip->close();
		return $base ? '' : 'El zip no lleva ningún fichero.';
	}

	/**
	 * Extracts «<slug>/…» into $dest (without the «<slug>/» level).
	 */
	public static function extraer( string $zip_path, string $slug, string $dest ): string {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return 'No es un zip válido.';
		}
		if ( ! wp_mkdir_p( $dest ) ) {
			$zip->close();
			return 'No se pudo crear ' . basename( $dest );
		}
		$real = realpath( $dest );
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			$rel  = substr( $name, strlen( $slug ) + 1 );
			if ( '' === $rel ) {
				continue;
			}
			$target = $dest . '/' . $rel;
			if ( '/' === substr( $name, -1 ) ) {
				wp_mkdir_p( $target );
				continue;
			}
			wp_mkdir_p( dirname( $target ) );
			$dir = realpath( dirname( $target ) );
			if ( false === $dir || ( $dir !== $real && 0 !== strpos( $dir, $real . DIRECTORY_SEPARATOR ) ) ) {
				$zip->close();
				return 'Una ruta del zip sale de su carpeta: ' . substr( $name, 0, 120 );
			}
			$in  = $zip->getStream( $name );
			$out = $in ? fopen( $target, 'wb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! $in || ! $out || false === stream_copy_to_stream( $in, $out ) ) {
				$zip->close();
				return 'No se pudo escribir ' . substr( $rel, 0, 120 );
			}
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$zip->close();
		return '';
	}

	/**
	 * Deploys a zip. $visitar($raiz_http) returns '' (fine), 'AVISO: …'
	 * (could not check: it is not a failure) or the reason for the failure.
	 *
	 * @return array{ok:bool,revertido:bool,detalle:string,visita:string}
	 */
	public static function desplegar( string $tipo, string $slug, string $zip_path, string $sha256, ?string $raiz = null, ?callable $visitar = null ): array {
		$res = array( 'ok' => false, 'revertido' => false, 'detalle' => '', 'visita' => '' );
		if ( ! in_array( $tipo, array( 'tema', 'plugin' ), true ) || ! self::slug_valido( $slug ) ) {
			$res['detalle'] = 'Tipo (tema|plugin) o slug no válidos.';
			return $res;
		}
		$real_sha = is_readable( $zip_path ) ? hash_file( 'sha256', $zip_path ) : false;
		if ( ! $real_sha || ! hash_equals( $real_sha, strtolower( $sha256 ) ) ) {
			$res['detalle'] = 'El sha256 del zip no coincide con el de la petición.';
			return $res;
		}
		$malo = self::revisar_zip( $zip_path, $slug );
		if ( '' !== $malo ) {
			$res['detalle'] = $malo;
			return $res;
		}
		$raiz   = $raiz ?? self::raiz( $tipo );
		$actual = $raiz . '/' . $slug;
		$nou    = $actual . '.nou';
		$ant    = $actual . '.ant';
		self::borrar( $nou );
		$malo = self::extraer( $zip_path, $slug, $nou );
		if ( '' === $malo ) {
			$malo = self::comprobar_contenido( $tipo, $nou );
		}
		if ( '' !== $malo ) {
			self::borrar( $nou );
			$res['detalle'] = $malo;
			return $res;
		}

		// ---- The swap. From here on, see THE TRAP in the header. ----
		$habia = is_dir( $actual );
		self::borrar( $ant );
		if ( $habia && ! rename( $actual, $ant ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			self::borrar( $nou );
			$res['detalle'] = 'No se pudo mover la carpeta actual a .ant.';
			return $res;
		}
		if ( ! rename( $nou, $actual ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( $habia ) {
				rename( $ant, $actual ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
			$res['detalle'] = 'No se pudo poner .nou como actual; queda como estaba.';
			return $res;
		}
		Purga::opcache();

		$visita = $visitar ? $visitar() : self::visitar();
		if ( '' === $visita || 0 === strpos( $visita, 'AVISO' ) ) {
			$res['ok']     = true;
			$res['visita'] = $visita;
			return $res;
		}
		$res['visita']    = $visita;
		$res['revertido'] = self::revertir( $actual, $ant, $habia );
		$res['detalle']   = $res['revertido'] ? 'La web contestó con error; se ha vuelto a poner la versión anterior.' : 'La web contestó con error y NO se pudo volver atrás: mira ' . basename( $ant ) . '.';
		return $res;
	}

	/**
	 * Puts «.ant» back as the current one, and the current one becomes «.ant»
	 * (doing it twice returns to where it was).
	 *
	 * @return array{ok:bool,detalle:string}
	 */
	public static function deshacer( string $tipo, string $slug, ?string $raiz = null ): array {
		if ( ! in_array( $tipo, array( 'tema', 'plugin' ), true ) || ! self::slug_valido( $slug ) ) {
			return array( 'ok' => false, 'detalle' => 'Tipo (tema|plugin) o slug no válidos.' );
		}
		$raiz   = $raiz ?? self::raiz( $tipo );
		$actual = $raiz . '/' . $slug;
		$ant    = $actual . '.ant';
		$tmp    = $actual . '.tmp';
		if ( ! is_dir( $ant ) ) {
			return array( 'ok' => false, 'detalle' => 'No hay .ant de ' . $slug . '.' );
		}
		self::borrar( $tmp );
		if ( is_dir( $actual ) && ! rename( $actual, $tmp ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			return array( 'ok' => false, 'detalle' => 'No se pudo apartar la carpeta actual.' );
		}
		if ( ! rename( $ant, $actual ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( is_dir( $tmp ) ) {
				rename( $tmp, $actual ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			}
			return array( 'ok' => false, 'detalle' => 'No se pudo poner .ant como actual; queda como estaba.' );
		}
		if ( is_dir( $tmp ) ) {
			rename( $tmp, $ant ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		}
		Purga::opcache();
		return array( 'ok' => true, 'detalle' => 'Vuelto a .ant.' );
	}

	/**
	 * Roll-back after a failed visit: the broken one is removed and .ant
	 * becomes current. Only PHP functions and this class (see THE TRAP).
	 */
	private static function revertir( string $actual, string $ant, bool $habia ): bool {
		$roto = $actual . '.fallo';
		self::borrar( $roto );
		if ( ! rename( $actual, $roto ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			return false;
		}
		if ( $habia && ! rename( $ant, $actual ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			rename( $roto, $actual ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			return false;
		}
		self::borrar( $roto );
		Purga::opcache();
		return true;
	}

	/**
	 * A theme has a style.css; a plugin, at least a .php at its root.
	 */
	private static function comprobar_contenido( string $tipo, string $dir ): string {
		if ( 'tema' === $tipo ) {
			return is_file( $dir . '/style.css' ) ? '' : 'El zip de un tema debe llevar style.css en su carpeta.';
		}
		return array() !== glob( $dir . '/*.php' ) ? '' : 'El zip de un plugin debe llevar un .php en su carpeta.';
	}

	/**
	 * Visits the front page and /wp-json/. A 5xx (or the PHP «critical error»
	 * page) is a failure. A request that cannot even connect (a host that does
	 * not resolve itself) proves nothing: it is an AVISO, not a roll-back.
	 */
	public static function visitar(): string {
		$aviso = '';
		foreach ( array( home_url( '/' ), home_url( '/wp-json/' ) ) as $url ) {
			$r = wp_remote_get(
				add_query_arg( 'tafona-visita', (string) time(), $url ),
				array(
					'timeout'     => 20,
					'redirection' => 3,
					'headers'     => array( 'Cache-Control' => 'no-cache' ),
				)
			);
			if ( is_wp_error( $r ) ) {
				$aviso = 'AVISO: no se pudo visitar ' . $url . ' (' . $r->get_error_message() . ').';
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $r );
			if ( $code >= 500 ) {
				return $url . ' contesta ' . $code . '.';
			}
		}
		return $aviso;
	}

	/**
	 * Recursive delete of a folder (and nothing outside it: symlinks are
	 * removed, never followed).
	 */
	public static function borrar( string $path ): void {
		if ( is_link( $path ) || is_file( $path ) ) {
			@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( (array) scandir( $path ) as $f ) {
			if ( '.' !== $f && '..' !== $f ) {
				self::borrar( $path . '/' . $f );
			}
		}
		@rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rmdir_rmdir
	}
}
