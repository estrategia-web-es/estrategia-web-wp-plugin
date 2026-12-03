<?php
/**
 * The «Checkboxes» field (2.22.0): one question, several options to check
 * («What are you interested in? □ Photography □ Video □ Album»).
 *
 * What is stored is ONE text: the checked options in the order of the LIST
 * (not the order they were clicked), joined by «, ». Why a text and not an
 * array: everything after the validation —the log, the markers,
 * {{all_fields}}, the CSV, the dossier— handles a field's value as a
 * string, and the File field already stores its names the same way. A
 * notification reads «Photography, Album» with nothing else to change.
 *
 * PURE (no WordPress): tests/pure.test.mjs runs it with the machine's PHP.
 *
 * How to maintain:
 * - Who and when: whoever touches the Checkboxes field. Validator calls
 *   pick() on the submission, Blocks calls checked() to paint the boxes
 *   again (a no-JS return with errors, a dossier opened by its link).
 * - Edge case: an option with a comma inside («Album, printed»). Splitting
 *   the stored text by «, » would cut it in two; checked() walks the
 *   OPTIONS and consumes the text instead, so it comes back checked.
 * - The trap: what arrives is compared EXACTLY with the options as
 *   Blocks::options() leaves them (trimmed and sanitized, and the browser
 *   sends that same value back). A value that is not one of them is
 *   «foreign»: the submission gets an error, it is not dropped in silence,
 *   because only a forged request or a form edited since the page was
 *   loaded can send it.
 */

namespace EstrategiaWeb\Forms;

defined( 'ABSPATH' ) || exit;

final class Choices {

	public const SEPARATOR = ', ';

	/**
	 * What a submission chose.
	 *
	 * @param string[] $options The field's options (Blocks::options()).
	 * @param mixed    $raw     What arrived in fields[<name>]: an array from fields[<name>][]; a lone
	 *                          string counts as one value (a request built by hand).
	 * @return array{value: string, foreign: bool} The chosen options, in the list's order, joined by
	 *                                             SEPARATOR; foreign = something else arrived too.
	 */
	public static function pick( array $options, $raw ): array {
		$sent    = is_array( $raw ) ? $raw : ( '' === $raw || null === $raw ? array() : array( $raw ) );
		$foreign = false;
		$chosen  = array();
		foreach ( $sent as $item ) {
			$item = is_scalar( $item ) ? trim( (string) $item ) : null;
			if ( '' === $item ) {
				continue;
			}
			if ( null === $item || ! in_array( $item, $options, true ) ) {
				$foreign = true;
				continue;
			}
			$chosen[ $item ] = true;
		}
		$value = array_values( array_filter( $options, static fn( $option ) => isset( $chosen[ $option ] ) ) );
		return array(
			'value'   => implode( self::SEPARATOR, $value ),
			'foreign' => $foreign,
		);
	}

	/**
	 * The options a stored value checks: the inverse of pick().
	 *
	 * @param string[] $options
	 * @return string[]
	 */
	public static function checked( array $options, string $value ): array {
		if ( '' === $value ) {
			return array();
		}
		// The whole text read as options; if it cannot be (an option was renamed or removed since,
		// in a dossier stored weeks ago), the pieces that still are options.
		return self::consume( array_values( $options ), 0, $value ) ?? array_values( array_intersect( $options, explode( self::SEPARATOR, $value ) ) );
	}

	/**
	 * Tries each option from $from on as the start of $rest. It backtracks, so
	 * «A» and «A, B» as two options still read «A, B» right. A handful of
	 * options per field: the cost does not matter.
	 *
	 * @param string[] $options
	 * @return string[]|null
	 */
	private static function consume( array $options, int $from, string $rest ): ?array {
		$count = count( $options );
		for ( $i = $from; $i < $count; $i++ ) {
			$option = $options[ $i ];
			if ( $rest === $option ) {
				return array( $option );
			}
			if ( str_starts_with( $rest, $option . self::SEPARATOR ) ) {
				$tail = self::consume( $options, $i + 1, substr( $rest, strlen( $option . self::SEPARATOR ) ) );
				if ( null !== $tail ) {
					return array_merge( array( $option ), $tail );
				}
			}
		}
		return null;
	}
}
