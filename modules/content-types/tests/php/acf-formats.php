<?php
/**
 * Called by tests/acf-formats.test.mjs with the machine's PHP (no WordPress):
 * the «gallery» and «group» field types and the «Ymd» date storage, with the
 * data ACF Pro left in gastronomicament.cat as the starting point (issue #36).
 * Input JSON on stdin (or a file path as the first argument), output JSON on stdout.
 *
 *     php acf-formats.php    stdin: [{fn, args: […]}, …]  → [result, …]
 *
 *   fn: sanitize (field, value)         Registrar::sanitizer( normalized field )( value )
 *       rest (field, stored)            what REST shows for the stored value (prepare_callback)
 *       serialized (field, value)       what the database would hold: serialize() of the sanitized value
 *       ids (value)                     Gallery::ids()
 *       normalize (definition)          the names, types and storage of the fields Schema::normalize() makes
 *       validate (definition)           Schema::validate(): the list of errors
 *       format (field, stored, attr, args)  Field_Format::format()
 *       repeater_rows (field, value)    Repeater::rows(): what the existing repeater reads
 *   «field» is RAW, as in a definition: Schema::normalize_field() first.
 *
 * The WordPress functions are shimmed as simply as the cases need:
 * wp_attachment_is_image() says yes to the IDs of the constant IMAGES.
 *
 * How to maintain: a new public function of Gallery or Group gets its case here.
 */

define( 'ABSPATH', __DIR__ . '/' );

const IMAGES = array( 120026, 120030, 120031 );

function __( $text, $domain = 'default' ) {
	return $text;
}
function wp_attachment_is_image( $id ) {
	return in_array( (int) $id, IMAGES, true );
}
function sanitize_text_field( $s ) {
	return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) );
}
function sanitize_textarea_field( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_url_raw( $url, $protocols = null ) {
	$protocols ??= array( 'http', 'https' );
	$scheme      = strtolower( (string) parse_url( (string) $url, PHP_URL_SCHEME ) );
	return in_array( $scheme, $protocols, true ) ? (string) $url : '';
}

require __DIR__ . '/../../includes/class-schema.php';
require __DIR__ . '/../../includes/class-field-format.php';
require __DIR__ . '/../../includes/class-registrar.php';

use EstrategiaWeb\ContentTypes\Field_Format;
use EstrategiaWeb\ContentTypes\Gallery;
use EstrategiaWeb\ContentTypes\Registrar;
use EstrategiaWeb\ContentTypes\Repeater;
use EstrategiaWeb\ContentTypes\Schema;

$input = isset( $argv[1] ) ? (string) file_get_contents( $argv[1] ) : (string) stream_get_contents( STDIN );
$cases = json_decode( $input, true );
$env   = array(
	'locale' => 'ca',
	'date'   => static fn( $ymd, $format ) => "D:$ymd|$format",
	'image'  => static fn( $id, $size ) => in_array( $id, IMAGES, true ) ? array( 'id' => $id, 'url' => "https://example.test/$id-$size.jpg", 'alt' => '', 'title' => '' ) : null,
);
$out   = array();
foreach ( $cases as $case ) {
	$a     = $case['args'];
	$f     = static fn( $raw ) => Schema::normalize_field( $raw );
	$out[] = match ( $case['fn'] ) {
		'sanitize'      => Registrar::sanitizer( $f( $a[0] ) )( $a[1] ),
		'rest'          => call_user_func( Registrar::rest( $f( $a[0] ) )['prepare_callback'], $a[1] ),
		'serialized'    => serialize( Registrar::sanitizer( $f( $a[0] ) )( $a[1] ) ),
		'ids'           => Gallery::ids( $a[0] ),
		'normalize'     => array_map(
			static fn( $x ) => array( 'name' => $x['name'], 'type' => $x['type'], 'meta_type' => $x['meta_type'], 'storage' => $x['storage'], 'parent' => $x['parent'] ),
			Schema::normalize( $a[0] )['fields']
		),
		'validate'      => Schema::validate( $a[0] ),
		'format'        => Field_Format::format( $f( $a[0] ), $a[1], $a[2], $a[3] ?? array(), $env ),
		'repeater_rows' => Repeater::rows( $a[1], $f( $a[0] ) ),
	};
}
echo json_encode( $out, JSON_UNESCAPED_UNICODE );
