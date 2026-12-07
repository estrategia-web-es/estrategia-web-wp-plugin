<?php
namespace EstrategiaWeb\ContentTypes;

defined( 'ABSPATH' ) || exit;

/**
 * THE «gallery» FIELD TYPE (issue #36): several images of the media library,
 * in an order the editor chooses. Made to READ AND WRITE what ACF Pro's
 * gallery field stored, without migrating it (a site that leaves ACF keeps
 * its data: declare the field with "adopt": true and its old meta name).
 *
 * THE STORED VALUE, ACF's: ONE meta, named as the field, whose value is a PHP
 * ARRAY of attachment IDs AS STRINGS. WordPress serializes the array when it
 * saves it, so the database holds
 *
 *     gallery = a:2:{i:0;s:6:"120026";i:1;s:6:"120030";}
 *
 * and get_post_meta( $id, 'gallery', true ) returns array( '120026', '120030' ).
 * Writing an ARRAY (never the serialized text: update_post_meta() would
 * serialize that text a second time) gives the same bytes ACF wrote, so ACF
 * and this module can read each other's value. The IDs are strings on
 * purpose (s:6:"120026", not i:120026): that is how ACF keeps them.
 *
 *   - sanitize(): whatever comes in (the array, ACF's serialized text, a
 *     comma list «1,2» from the classic form, REST's list of integers) →
 *     the array of ID strings: positive whole numbers, no repeats (the first
 *     one stays), the order kept. With $is_image (the registrar passes
 *     wp_attachment_is_image) an ID that is not an image is dropped.
 *   - Empty = array() (ACF stores "" for an emptied gallery: reading "" gives
 *     no images too).
 *   - REST shows and takes a LIST OF INTEGERS (rest_value(), the registrar's
 *     prepare_callback): what the block editor panel (assets/fields-panel.js,
 *     GalleryField) edits. The classic screen's box is a text field with the
 *     IDs separated by commas.
 *
 * FOR THE BLOCK: the content-field binding shows a gallery through the «id»
 * attribute as the comma list of IDs (Field_Format::format()) and through
 * «url» as the first image's URL; a template that needs the whole gallery
 * reads ids() / get_post_meta(). Painting a core/gallery block from it is not
 * done here.
 *
 * Pure PHP (the level 1 test, tests/php/acf-formats.php): tests/acf-formats.test.mjs.
 *
 * How to maintain: whoever changes the stored shape keeps it ACF's (the test
 * «the stored value is ACF's» fails otherwise) and tells the sites that use
 * it first: their existing entries are read with it.
 */
final class Gallery {

	/**
	 * The attachment IDs in $value, as positive integers, in order, without
	 * repeats; nothing that is not an ID.
	 *
	 * @param mixed $value An array, a serialized array, a «1,2» list or "".
	 * @return int[]
	 */
	public static function ids( $value ): array {
		if ( is_string( $value ) ) {
			$text = trim( $value );
			if ( '' === $text ) {
				return array();
			}
			if ( preg_match( '/^a:\d+:\{/', $text ) ) {
				$value = unserialize( $text, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Reading ACF's own format; no objects.
			} else {
				$value = preg_split( '/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY );
			}
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $id ) {
			if ( ( is_int( $id ) || ( is_string( $id ) && ctype_digit( trim( $id ) ) ) ) && (int) $id > 0 && ! in_array( (int) $id, $out, true ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * The value to store: the array of ID strings, ACF's shape.
	 *
	 * @param callable|null $is_image fn( int $id ): bool — drops what is not an image.
	 * @return string[]
	 */
	public static function sanitize( $value, ?callable $is_image = null ): array {
		$ids = self::ids( $value );
		if ( $is_image ) {
			$ids = array_values( array_filter( $ids, static fn( $id ) => (bool) $is_image( $id ) ) );
		}
		return array_map( 'strval', $ids );
	}

	/** What REST shows: the list of integers, whatever is stored (an array, "" or ACF's text). @return int[] */
	public static function rest_value( $value ): array {
		return self::ids( $value );
	}
}
