<?php
/**
 * Called by modules/security-headers/tests/pure.test.mjs with the machine's
 * PHP (no WordPress). Loads module.php against stubs, keeps the callbacks it
 * hooks and writes what they return as JSON; the assertions are in the .mjs.
 *
 * The stubs: add_filter/add_action record the callback by hook,
 * apply_filters runs $GLOBALS['filter'] when a case sets one, and is_ssl()
 * returns $GLOBALS['https']. headers_list() is PHP's own, empty in the CLI.
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['hooks']  = array();
$GLOBALS['filter'] = null;
$GLOBALS['https']  = true;
$GLOBALS['admin']  = false;
$GLOBALS['all']    = array(); // hook => priority => callback (several per hook).

function add_filter( $hook, $cb, $prio = 10 ) {
	$GLOBALS['hooks'][ $hook ]        = array( $cb, $prio );
	$GLOBALS['all'][ $hook ][ $prio ] = $cb;
}
function add_action( $hook, $cb, $prio = 10 ) {
	add_filter( $hook, $cb, $prio );
}
function apply_filters( $hook, $value ) {
	return $GLOBALS['filter'] ? ( $GLOBALS['filter'] )( $value ) : $value;
}
function remove_action( $hook, $cb ) {
	$GLOBALS['removed'][] = array( $hook, $cb );
}
function is_admin() {
	return $GLOBALS['admin'];
}
function wp_hash( $data ) {
	return md5( 'salt' . $data );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}
// The part of WordPress' get_file_data() that Modules::read_header() needs.
function get_file_data( $file, $headers ) {
	$head = file_get_contents( $file, false, null, 0, 8192 );
	$data = array();
	foreach ( $headers as $key => $name ) {
		$data[ $key ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $name, '/' ) . ':(.*)$/mi', $head, $m ) ? trim( $m[1] ) : '';
	}
	return $data;
}
function is_ssl() {
	return $GLOBALS['https'];
}

require dirname( __DIR__, 2 ) . '/module.php';

use function EstrategiaWeb\SecurityHeaders\missing;

$wp_headers = $GLOBALS['hooks']['wp_headers'][0];
$out        = array(
	'priority'   => $GLOBALS['hooks']['wp_headers'][1],
	'send_hook'  => isset( $GLOBALS['hooks']['send_headers'] ),
	// Nothing sent by anyone, over https: all five.
	'empty'      => $wp_headers( array( 'Content-Type' => 'text/html' ) ),
	// Another plugin (SiteGround Security) already put nosniff, in another case
	// (all capitals: lower case would match a lowercased lookup by chance).
	'sg'         => $wp_headers( array( 'X-CONTENT-TYPE-OPTIONS' => 'nosniff', 'X-XSS-Protection' => '1; mode=block' ) ),
	// Already queued by PHP with header() (headers_list() lines).
	'queued'     => missing( array(), array( 'X-Frame-Options: DENY', 'Referrer-Policy:no-referrer' ), true ),
);
$GLOBALS['https'] = false;
$out['http']      = $wp_headers( array() );
$GLOBALS['https'] = true;
// A site leaves one header out and changes another.
$GLOBALS['filter'] = static function ( $h ) {
	unset( $h['Permissions-Policy'] );
	$h['X-Frame-Options'] = 'DENY';
	return $h;
};
$out['filtered'] = missing( array(), array(), true );

// WPML: its generator tag is unhooked on «wp».
class FakeSitePress {
	public function meta_generator_tag() {}
}
$sitepress = new FakeSitePress();
$GLOBALS['hooks']['wp'][0]();
$out['wpml'] = array_map( static fn( $r ) => array( $r[0], $r[1][1] ), $GLOBALS['removed'] ?? array() );

// The head, through the buffer callbacks as WordPress would run them.
$head = '<meta charset="utf-8">' . "\n"
	. '<meta name="generator" content="WordPress 6.9" />' . "\n"
	. '<meta name="generator" content="WPML ver:5.4.2 stt:8,1,4;" />' . "\n"
	. "<meta name='generator' content='Site Kit by Google 1.194.0' />\n"
	. '<meta name="generator" content="Elementor 3.0">' . "\n"
	. '<meta name="description" content="Site Kit by Google and WPML ver:1">' . "\n";
foreach ( array( 'wp_head', 'login_head' ) as $hook ) {
	ob_start();
	$GLOBALS['all'][ $hook ][ PHP_INT_MIN ]();
	echo $head;
	$GLOBALS['all'][ $hook ][ PHP_INT_MAX ]();
	$out[ $hook ] = ob_get_clean();
}
// Someone leaves a buffer open inside the head: nothing is touched or closed.
$level = ob_get_level();
ob_start();
$GLOBALS['all']['wp_head'][ PHP_INT_MIN ]();
ob_start();
echo $head;
$GLOBALS['all']['wp_head'][ PHP_INT_MAX ]();
$out['open_levels'] = ob_get_level() - $level;
ob_end_flush(); // The stray one.
ob_end_flush(); // The module's own.
$out['open'] = ob_get_clean();

// Scripts and styles.
$urls = array(
	'script' => array( 'script_loader_src', 'https://example.org/wp-content/plugins/sitepress-multilingual-cms/res/js/a.js?ver=5.4.2' ),
	'style'  => array( 'style_loader_src', 'https://example.org/wp-content/plugins/wpml-string-translation/a.css?x=1&ver=3.3.0' ),
	'other'  => array( 'script_loader_src', 'https://example.org/wp-content/plugins/other/a.js?ver=5.4.2' ),
	'no_ver' => array( 'style_loader_src', 'https://example.org/wp-content/plugins/wpml-string-translation/a.css' ),
	'false'  => array( 'script_loader_src', false ),
);
foreach ( $urls as $key => list( $hook, $src ) ) {
	$out['src'][ $key ] = array( $src, $GLOBALS['hooks'][ $hook ][0]( $src ), $GLOBALS['hooks'][ $hook ][0]( $src ) );
}
$GLOBALS['admin'] = true;
$out['src_admin'] = $GLOBALS['hooks']['script_loader_src'][0]( $urls['script'][1] );

// Off by default: what the loader would load on a site.
require dirname( __DIR__, 4 ) . '/includes/class-modules.php';
$slug      = 'security-headers';
$available = array( $slug => \EstrategiaWeb\Modules::read_header( dirname( __DIR__, 2 ) . '/module.php' ) );
foreach (
	array(
		'new'   => array( null, null ),
		'off'   => array( array(), array( $slug ) ),
		'saved' => array( array( $slug ), array( $slug ) ),
	) as $key => list( $saved, $known )
) {
	$out['loaded'][ $key ] = \EstrategiaWeb\Modules::resolve( $available, \EstrategiaWeb\Modules::wanted( $available, $saved, $known ) )[0];
}

echo json_encode( $out );
