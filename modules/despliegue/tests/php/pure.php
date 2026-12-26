<?php
/**
 * Called by pure.test.mjs with the machine's PHP (no WordPress). Runs the
 * classes of modules/despliegue against stubs and temp folders; prints JSON.
 */
define( 'ABSPATH', sys_get_temp_dir() . '/dsp-' . getmypid() . '/wp/' );
define( 'WP_PLUGIN_DIR', ABSPATH . 'wp-content/plugins' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
$T = sys_get_temp_dir() . '/dsp-' . getmypid();
mkdir( ABSPATH . 'wp-content/plugins', 0777, true );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'ARRAY_N', 'ARRAY_N' );

// A full disk: Copia's unqualified calls find these first. Declared before any call,
// because PHP keeps the function it resolved the first time.
$GLOBALS['lleno'] = array();
eval( 'namespace EstrategiaWeb\Despliegue;
function corto( $que ) {
	return isset( $GLOBALS["lleno"][ $que ] ) && 0 === --$GLOBALS["lleno"][ $que ];
}
function fwrite( $h, $s ) {
	return corto( "fwrite" ) ? \fwrite( $h, substr( $s, 0, intdiv( strlen( $s ), 2 ) ) ) : \fwrite( $h, $s );
}
function fflush( $h ) {
	return corto( "fflush" ) ? false : \fflush( $h );
}
function file_put_contents( $f, $s, $flags = 0 ) {
	return corto( "cabecera" ) ? \file_put_contents( $f, substr( $s, 0, 5 ), $flags ) : \file_put_contents( $f, $s, $flags );
}' );
$GLOBALS['opts']    = array();
$GLOBALS['actions'] = array();
function add_option( $k, $v ) {
	if ( array_key_exists( $k, $GLOBALS['opts'] ) ) {
		return false;
	}
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function get_option( $k, $d = false ) {
	return $GLOBALS['opts'][ $k ] ?? $d;
}
function update_option( $k, $v ) {
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['opts'][ $k ] );
}
function do_action( $h ) {
	$GLOBALS['actions'][] = $h;
}
function wp_cache_flush() {
	$GLOBALS['actions'][] = 'flush';
}
function sg_cachepress_purge_cache() {
	$GLOBALS['actions'][] = 'sg';
}
function w3tc_flush_all() {
	$GLOBALS['actions'][] = 'w3tc';
}
function wp_get_current_user() {
	return new class() {
		public $user_login = 'tafona';
		public function exists() {
			return true;
		}
	};
}
function wp_json_encode( $v ) {
	return json_encode( $v );
}
function wp_mkdir_p( $d ) {
	return is_dir( $d ) || mkdir( $d, 0777, true );
}
function wp_normalize_path( $p ) {
	return str_replace( '\\', '/', $p );
}
function untrailingslashit( $p ) {
	return rtrim( $p, '/' );
}
function get_theme_root() {
	return ABSPATH . 'wp-content/themes';
}
function wp_convert_hr_to_bytes( $v ) {
	$unit = array( 'k' => 1024, 'm' => 1048576, 'g' => 1073741824 );
	return (int) $v * ( $unit[ strtolower( substr( trim( $v ), -1 ) ) ] ?? 1 );
}
function home_url( $p ) {
	return 'http://x' . $p;
}
function add_query_arg( $k, $v, $u ) {
	return $u . '?' . $k . '=' . $v;
}
// What the visit gets: one status code, or null for «cannot connect», per call.
$GLOBALS['respuestas'] = array();
function wp_remote_get() {
	$code = array_shift( $GLOBALS['respuestas'] );
	return null === $code ? new class() {
		public function get_error_message() {
			return 'sin conexión';
		}
	} : $code;
}
function is_wp_error( $r ) {
	return is_object( $r );
}
function wp_remote_retrieve_response_code( $r ) {
	return $r;
}

// A PHP without the zip extension (the run container) gets a stand-in with the
// few methods the module uses, so the swap and roll-back are still tested. It is
// NOT a real zip: with the extension, the real class is used.
if ( ! class_exists( 'ZipArchive' ) ) {
	class ZipArchive {
		const CREATE     = 1;
		const OPSYS_UNIX = 3;
		public $numFiles = 0;
		private $files   = array();
		private $path    = '';
		private $writing = false;
		public function open( $path, $flags = 0 ) {
			$this->path    = $path;
			$this->writing = (bool) ( $flags & self::CREATE );
			$this->files   = $this->writing ? array() : @unserialize( (string) file_get_contents( $path ) );
			if ( ! is_array( $this->files ) ) {
				return false;
			}
			$this->numFiles = count( $this->files );
			return true;
		}
		public function addFromString( $name, $content ) {
			$this->files[ $name ] = $content;
		}
		public function close() {
			if ( $this->writing ) {
				file_put_contents( $this->path, serialize( $this->files ) );
			}
		}
		public function getNameIndex( $i ) {
			return array_keys( $this->files )[ $i ];
		}
		public function statIndex( $i ) {
			return array( 'name' => $this->getNameIndex( $i ), 'size' => strlen( $this->files[ $this->getNameIndex( $i ) ] ) );
		}
		public function getExternalAttributesIndex() {
			return false;
		}
		public function getStream( $name ) {
			$s = fopen( 'php://temp', 'w+b' );
			fwrite( $s, $this->files[ $name ] );
			rewind( $s );
			return $s;
		}
	}
}

// What estado() reads.
require __DIR__ . '/stubs-estado.php';
mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/plugin.php', '<?php function get_plugins() { return array(); }' );
function get_bloginfo() {
	return '6.9';
}
function wp_get_theme() {
	return new class() {
		public function get_stylesheet() {
			return 'mitema';
		}
		public function get() {
			return '1.0';
		}
	};
}

require dirname( __DIR__, 2 ) . '/includes/class-api.php';
require dirname( __DIR__, 2 ) . '/includes/class-registro.php';
require dirname( __DIR__, 2 ) . '/includes/class-purga.php';
require dirname( __DIR__, 2 ) . '/includes/class-copia.php';
require dirname( __DIR__, 2 ) . '/includes/class-paquete.php';
use EstrategiaWeb\Despliegue\Api;
use EstrategiaWeb\Despliegue\Copia;
use EstrategiaWeb\Despliegue\Paquete;
use EstrategiaWeb\Despliegue\Purga;
use EstrategiaWeb\Despliegue\Registro;

ini_set( 'error_log', $T . '/php.log' );
$out = array();

// ---- Paths ----
$out['rutas'] = array(
	'ok'        => Paquete::ruta_segura( 'tema/a/b.php', 'tema' ),
	'dir'       => Paquete::ruta_segura( 'tema/', 'tema' ),
	'sube'      => Paquete::ruta_segura( 'tema/../x.php', 'tema' ),
	'sube2'     => Paquete::ruta_segura( 'tema/a/../../x.php', 'tema' ),
	'absoluta'  => Paquete::ruta_segura( '/etc/passwd', 'tema' ),
	'otra'      => Paquete::ruta_segura( 'otro/a.php', 'tema' ),
	'prefijo'   => Paquete::ruta_segura( 'tema2/a.php', 'tema' ),
	'barra_inv' => Paquete::ruta_segura( 'tema\\..\\a.php', 'tema' ),
	'unidad'    => Paquete::ruta_segura( 'C:/x.php', 'tema' ),
	'nul'       => Paquete::ruta_segura( "tema/a\0.php", 'tema' ),
);

// ---- Deploy, swap, roll-back, undo ----
$raiz = ABSPATH . 'wp-content/themes';
mkdir( $raiz . '/mitema', 0777, true );
file_put_contents( $raiz . '/mitema/style.css', 'v0' );
$zip = static function ( string $name, array $files ) use ( $T ): string {
	$p = $T . '/' . $name . '.zip';
	@unlink( $p );
	$z = new ZipArchive();
	$z->open( $p, ZipArchive::CREATE );
	foreach ( $files as $f => $c ) {
		$z->addFromString( $f, $c );
	}
	$z->close();
	return $p;
};
$sha  = static fn( $p ) => hash_file( 'sha256', $p );
$ok   = static fn() => '';
$cont = static fn( $f ) => is_file( $f ) ? file_get_contents( $f ) : null;

$z1 = $zip( 'v1', array( 'mitema/style.css' => 'v1', 'mitema/inc/a.php' => '<?php // a' ) );
$r  = Paquete::desplegar( 'tema', 'mitema', $z1, str_repeat( '0', 64 ), null, $ok );
$out['sha_mal'] = array( $r['ok'], $cont( "$raiz/mitema/style.css" ), is_dir( "$raiz/mitema.nou" ) );

$zmal = $zip( 'mal', array( 'mitema/style.css' => 'x', 'mitema/../../evil.php' => '<?php' ) );
$r    = Paquete::desplegar( 'tema', 'mitema', $zmal, $sha( $zmal ), null, $ok );
$out['ruta_sale'] = array( $r['ok'], $r['detalle'], $cont( "$raiz/mitema/style.css" ), file_exists( ABSPATH . 'wp-content/evil.php' ), file_exists( "$raiz/evil.php" ), is_dir( "$raiz/mitema.nou" ) );

$zotra = $zip( 'otra', array( 'otra/style.css' => 'x' ) );
$r     = Paquete::desplegar( 'tema', 'mitema', $zotra, $sha( $zotra ), null, $ok );
$out['otra_carpeta'] = array( $r['ok'], $cont( "$raiz/mitema/style.css" ) );

$zsin = $zip( 'sin', array( 'mitema/index.php' => '<?php' ) );
$r    = Paquete::desplegar( 'tema', 'mitema', $zsin, $sha( $zsin ), null, $ok );
$out['sin_style'] = array( $r['ok'], $cont( "$raiz/mitema/style.css" ), is_dir( "$raiz/mitema.nou" ) );

$r = Paquete::desplegar( 'tema', 'mitema', $z1, $sha( $z1 ), null, $ok );
$out['v1'] = array( $r['ok'], $cont( "$raiz/mitema/style.css" ), $cont( "$raiz/mitema/inc/a.php" ), $cont( "$raiz/mitema.ant/style.css" ), is_dir( "$raiz/mitema.nou" ) );

$z2 = $zip( 'v2', array( 'mitema/style.css' => 'v2' ) );
$r  = Paquete::desplegar( 'tema', 'mitema', $z2, strtoupper( $sha( $z2 ) ), null, static fn() => 'AVISO: sin conexión' );
$out['v2'] = array( $r['ok'], $r['visita'], $cont( "$raiz/mitema/style.css" ), $cont( "$raiz/mitema.ant/style.css" ), file_exists( "$raiz/mitema/inc/a.php" ) );

// A visit that fails: the old one is back, in that same call, and the broken one is gone.
$z3 = $zip( 'v3', array( 'mitema/style.css' => 'v3-roto' ) );
$r  = Paquete::desplegar( 'tema', 'mitema', $z3, $sha( $z3 ), null, static fn() => 'http://x/ contesta 500.' );
$out['revierte'] = array( $r['ok'], $r['revertido'], $cont( "$raiz/mitema/style.css" ), is_dir( "$raiz/mitema.fallo" ), is_dir( "$raiz/mitema.nou" ) );

// Undo, and undo again (it swaps). A roll-back leaves no .ant, so one more good deploy first.
$z5 = $zip( 'v4', array( 'mitema/style.css' => 'v4' ) );
Paquete::desplegar( 'tema', 'mitema', $z5, $sha( $z5 ), null, $ok );
$d1 = Paquete::deshacer( 'tema', 'mitema' );
$out['deshacer'] = array( $d1['ok'], $cont( "$raiz/mitema/style.css" ), $cont( "$raiz/mitema.ant/style.css" ) );
$d2 = Paquete::deshacer( 'tema', 'mitema' );
$out['deshacer_2'] = array( $d2['ok'], $cont( "$raiz/mitema/style.css" ), $cont( "$raiz/mitema.ant/style.css" ) );
$out['deshacer_sin_ant'] = Paquete::deshacer( 'tema', 'otro-que-no-existe' )['ok'];
$out['slug_malo'] = array( Paquete::deshacer( 'tema', '../x' )['ok'], Paquete::desplegar( 'tema', '../x', $z1, $sha( $z1 ) )['ok'], Paquete::desplegar( 'cosa', 'x', $z1, $sha( $z1 ) )['ok'] );

// A first install (nothing there before) that fails the visit leaves nothing behind.
$z4 = $zip( 'nuevo', array( 'nuevo/style.css' => 'n' ) );
$r  = Paquete::desplegar( 'tema', 'nuevo', $z4, $sha( $z4 ), null, static fn() => 'roto' );
$out['nuevo_roto'] = array( $r['ok'], $r['revertido'], file_exists( "$raiz/nuevo" ), file_exists( "$raiz/nuevo.fallo" ) );

// ---- The visit: only a 5xx is a failure ----
$visita = static function ( ...$codigos ) {
	$GLOBALS['respuestas'] = $codigos;
	return Paquete::visitar();
};
$out['visita'] = array( $visita( 200, 200 ), $visita( 404, 403 ), $visita( 200, 500 ), $visita( 503 ), substr( $visita( null, 200 ), 0, 5 ), $visita( null, 500 ) );

// ---- An upload that did not arrive whole ----
$campos = array( 'tipo' => 'tema', 'slug' => 'mitema', 'sha256' => 'abc' );
$vacios = array( 'tipo' => '', 'slug' => '', 'sha256' => '' );
$bueno  = array( 'error' => 0, 'tmp_name' => '/tmp/x' );
$envio  = static function ( $bytes, $zip, $c, $post = '8M' ) {
	$r = Api::rechazo_envio( $bytes, $zip, $c, $post, '2M' );
	return $r ? array( $r['http'], $r['detalle'] ) : null;
};
$out['envio'] = array(
	$envio( 9000000, null, $vacios ),
	$envio( 3000000, array( 'error' => UPLOAD_ERR_INI_SIZE, 'tmp_name' => '' ), $campos ),
	$envio( 100, null, $campos ),
	$envio( 100, $bueno, array( 'sha256' => '' ) + $campos ),
	$envio( 100, $bueno, $campos ),
	$envio( 9000000, $bueno, $campos, '0' ),
);

// ---- Lock and log ----
$out['bloqueo'] = array( Registro::bloquear(), Registro::bloquear() );
Registro::liberar();
$out['bloqueo_libre'] = Registro::bloquear();
$GLOBALS['opts'][ Registro::OPT_LOCK ] = time() - 10000;
$out['bloqueo_caducado'] = Registro::bloquear();
Registro::liberar();
Registro::anotar( 'paquete', 'ok', 'v1.2.3', 'abc', 'x' );
$lin = Registro::lineas()[0];
$out['registro'] = array( $lin['quien'], $lin['operacion'], $lin['release'], $lin['hash'], (bool) preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $lin['cuando'] ) );

// ---- Purge ----
$GLOBALS['actions'] = array();
$out['purga'] = array( Purga::ejecutar(), $GLOBALS['actions'] );

// ---- Dump: folder, chunks, resume, last 5 ----
class FakeWpdb {
	public $prefix = 'wp_';
	public $dbname = 'db';
	public $last_error = '';
	public $pausa = 0;
	public $corta = 0; // Dies on the Nth get_results() from now.
	public $falla = ''; // A query containing this fails, like core: empty result and last_error.
	public $sin_tablas = false;
	// Like core, every query clears last_error first.
	private function falla( $q ) {
		$this->last_error = '' !== $this->falla && false !== strpos( $q, $this->falla ) ? 'boom' : '';
		return '' !== $this->last_error;
	}
	public $datos = array(
		'wp_a' => array( array( 'id' => 1, 'v' => "it's" ), array( 'id' => 2, 'v' => null ) ),
		'wp_b' => array( array( 'id' => 1, 'v' => '/%postname%/ a%20b' ) ),
		'wp_c' => array( array( 'id' => 1, 'v' => 'y' ) ),
	);
	public function esc_like( $s ) {
		return $s;
	}
	public function prepare( $q, ...$a ) {
		$i = 0;
		return preg_replace_callback( '/%[sd]/', static function ( $m ) use ( &$i, $a ) { return "'" . $a[ $i++ ] . "'"; }, $q );
	}
	public function get_col( $q ) {
		return $this->falla( $q ) || $this->sin_tablas ? array() : array_keys( $this->datos );
	}
	public function get_row( $q, $m = null ) {
		if ( $this->falla( $q ) ) {
			return null;
		}
		preg_match( '/`(\w+)`/', $q, $t );
		return array( $t[1], "CREATE TABLE `{$t[1]}` (id int)" );
	}
	public function get_results( $q, $m = null ) {
		usleep( $this->pausa );
		if ( $this->corta && 0 === --$this->corta ) {
			throw new RuntimeException( 'the host cuts the request' );
		}
		if ( $this->falla( $q ) ) {
			return array();
		}
		if ( false !== strpos( $q, 'SHOW KEYS' ) ) {
			return array( array( 'Column_name' => 'id', 'Seq_in_index' => 1 ) );
		}
		preg_match( '/FROM `(\w+)`.*LIMIT \'(\d+)\' OFFSET \'(\d+)\'/', $q, $x );
		return array_slice( $this->datos[ $x[1] ], (int) $x[3], (int) $x[2] );
	}
	// Like core: every % comes out as a placeholder that only query() removes.
	public function _real_escape( $s ) {
		return str_replace( '%', '{ph0123}', addslashes( $s ) );
	}
	public function remove_placeholder_escape( $s ) {
		return str_replace( '{ph0123}', '%', $s );
	}
}
$wpdb = new FakeWpdb();

$c = Copia::carpeta( $T . '/no-existe-ni-se-puede-escribir', $T . '/dentro' );
$out['carpeta_dentro'] = array(
	false === $c['fuera_de_raiz'],
	preg_match( '#/copias-[0-9a-f]{24}$#', $c['dir'] ) === 1,
	is_file( $c['dir'] . '/.htaccess' ) && false !== strpos( file_get_contents( $c['dir'] . '/.htaccess' ), 'Deny from all' ),
	is_file( $c['dir'] . '/index.php' ),
);
// A folder above WordPress that is still inside the web root (WordPress in a subfolder) is not «outside».
$GLOBALS['opts'] = array();
mkdir( $T . '/docroot' );
$_SERVER['DOCUMENT_ROOT'] = $T . '/docroot/';
$c3 = Copia::carpeta( $T . '/docroot', $T . '/dentro3' );
$out['carpeta_en_docroot'] = array( $c3['fuera_de_raiz'], strpos( $c3['dir'], $T . '/dentro3/copias-' ) === 0, is_file( $c3['dir'] . '/.htaccess' ), count( glob( $T . '/docroot/copias-*' ) ) );
// The same for a folder already saved, both in carpeta() and in what estado says.
mkdir( $T . '/docroot/copias-abc' );
$GLOBALS['opts'] = array( Copia::OPT_DIR => $T . '/docroot/copias-abc' );
$out['guardada_en_docroot'] = array( Copia::carpeta()['fuera_de_raiz'], Api::estado()['copias']['fuera_de_raiz'] );

// estado: «modulo» is whether migraciones is switched on, not whether the runner is loaded.
$m_off = Api::estado()['migraciones'];
\EstrategiaWeb\Modules::$activos = array( 'migraciones' );
$m_on  = Api::estado()['migraciones'];
$out['estado_migraciones'] = array( $m_off['modulo'], $m_off['pendientes'], $m_on['modulo'], $m_on['pendientes'] );

$GLOBALS['opts'] = array();
mkdir( $T . '/fuera' );
$c2 = Copia::carpeta( $T . '/fuera', $T . '/dentro2' );
$out['carpeta_fuera'] = array( $c2['fuera_de_raiz'], strpos( $c2['dir'], $T . '/fuera/copias-' ) === 0, is_dir( $T . '/dentro2' ), is_file( $c2['dir'] . '/.htaccess' ) );
$carp = $c2;

// All in one go.
$entera = Copia::trabajar( null, 30, $carp );
$sql    = file_get_contents( $carp['dir'] . '/copia-' . $entera['id'] . '.sql' );
$out['copia_entera'] = array( $entera['ok'], $entera['completa'], $entera['bytes'] === strlen( $sql ), $entera['sha256'] === hash( 'sha256', $sql ), substr_count( $sql, 'DROP TABLE' ) );
$out['copia_porcentaje'] = array( false !== strpos( $sql, "('1','/%postname%/ a%20b')" ), false !== strpos( $sql, '{ph0123}' ) );
$out['copia_sql'] = array( false !== strpos( $sql, "('1','it\\'s')" ), false !== strpos( $sql, "('2',NULL)" ), is_file( $carp['dir'] . '/copia-' . $entera['id'] . '.sql.part' ) );

// In pieces: each call stops by time and the next one goes on.
$wpdb->pausa = 700000;
$partes = 0;
$r      = Copia::trabajar( null, 1, $carp );
$id     = $r['id'];
$primera = array( $r['ok'], $r['completa'] );
while ( ! $r['completa'] && $partes < 20 ) {
	$partes++;
	$r = Copia::trabajar( $id, 1, $carp );
}
$trozos = file_get_contents( $carp['dir'] . '/copia-' . $id . '.sql' );
$norm   = static fn( $s ) => preg_replace( '/^-- .*$/m', '', $s );
$out['copia_trozos'] = array( $primera, $partes > 0, $r['completa'], $norm( $trozos ) === $norm( $sql ) );
$out['copia_id_malo'] = Copia::trabajar( 'no-existe', 1, $carp )['ok'];

// Cut in the middle of a call: the structure of wp_b is already in the .part, plus half a line.
$wpdb->pausa = 0;
$wpdb->corta = 4; // SHOW KEYS and two SELECTs of wp_a, then SHOW KEYS of wp_b dies.
$id          = '';
try {
	Copia::trabajar( null, 30, $carp );
} catch ( RuntimeException $e ) {
	$id = $GLOBALS['opts'][ Copia::OPT_ESTADO ]['id'] ?? '';
}
file_put_contents( $carp['dir'] . '/copia-' . $id . '.sql.part', 'INSERT INTO `wp_b` VAL', FILE_APPEND );
$r       = Copia::trabajar( $id, 30, $carp );
$cortada = $r['completa'] ? file_get_contents( $carp['dir'] . '/copia-' . $id . '.sql' ) : '';
$out['copia_cortada'] = array( $r['completa'], $norm( $cortada ) === $norm( $sql ) );

// Only the last 5 are kept.
$wpdb->pausa = 0;
for ( $i = 0; $i < 6; $i++ ) {
	Copia::trabajar( null, 30, $carp );
}
$out['cinco'] = array( count( Copia::lista() ), count( glob( $carp['dir'] . '/copia-*.sql' ) ) );

// ---- A failed query or a short write never passes for a complete dump ----
$foto = static function () use ( $carp ) {
	return array( glob( $carp['dir'] . '/copia-*.sql' ), array_keys( Copia::lista() ) );
};
// Breaks, runs, mends and resumes with the same id.
$fallo = static function ( $romper ) use ( $wpdb, $carp, $foto, $norm, $sql ) {
	$antes = $foto();
	$romper();
	$r                = Copia::trabajar( null, 30, $carp );
	$sin_rastro       = $foto() === $antes;
	$estado           = $GLOBALS['opts'][ Copia::OPT_ESTADO ] ?? array();
	$wpdb->falla      = '';
	$GLOBALS['lleno'] = array();
	$s                = Copia::trabajar( $r['id'], 30, $carp );
	$igual            = $s['completa'] && $norm( file_get_contents( $carp['dir'] . '/copia-' . $r['id'] . '.sql' ) ) === $norm( $sql );
	return array( $r['ok'], $r['completa'], $sin_rastro, $estado['i'] ?? null, $estado['fila'] ?? null, $igual );
};
$consulta = static function ( $trozo ) use ( $wpdb, $fallo ) {
	return $fallo( static function () use ( $wpdb, $trozo ) { $wpdb->falla = $trozo; } );
};
$disco = static function ( $que, $cual ) use ( $fallo ) {
	return $fallo( static function () use ( $que, $cual ) { $GLOBALS['lleno'] = array( $que => $cual ); } );
};
$out['falla_select']     = $consulta( 'FROM `wp_b` ORDER' );
$out['falla_estructura'] = $consulta( 'SHOW CREATE TABLE `wp_b`' );
$out['falla_claves']     = $consulta( 'SHOW KEYS FROM `wp_b`' );
// wp_a writes: 1 structure, 2 INSERT, 3 the line between tables.
$out['corta_estructura'] = $disco( 'fwrite', 1 );
$out['corta_insert']     = $disco( 'fwrite', 2 );
$out['corta_salto']      = $disco( 'fwrite', 3 );
$out['corta_fflush']     = $disco( 'fflush', 2 );

// With no table list or no header there is nothing to resume: no .part and no state.
$todo      = static function () use ( $carp, $foto ) {
	return array( $foto(), glob( $carp['dir'] . '/*.part' ), $GLOBALS['opts'][ Copia::OPT_ESTADO ] ?? null );
};
$sin_lista = static function () use ( $carp, $todo ) {
	$antes = $todo();
	$r     = Copia::trabajar( null, 30, $carp );
	return array( $r['ok'], $r['completa'], $todo() === $antes );
};
$wpdb->falla           = 'SHOW TABLES';
$out['falla_tablas']   = $sin_lista();
$wpdb->falla           = '';
$wpdb->sin_tablas      = true;
$out['sin_tablas']     = $sin_lista();
$wpdb->sin_tablas      = false;
$GLOBALS['lleno']      = array( 'cabecera' => 1 );
$out['corta_cabecera'] = $sin_lista();
$GLOBALS['lleno']      = array();

// ---- Uninstall: dumps, options and roles go ----
$GLOBALS['roles'] = array();
function remove_role( $r ) {
	$GLOBALS['roles'][] = $r;
}
define( 'WP_UNINSTALL_PLUGIN', true );
require dirname( __DIR__, 2 ) . '/uninstall.php';
$out['desinstalar'] = array( is_dir( $carp['dir'] ), count( preg_grep( '/^estrategia_web_despliegue_/', array_keys( $GLOBALS['opts'] ) ) ), $GLOBALS['roles'] );

echo json_encode( $out );
