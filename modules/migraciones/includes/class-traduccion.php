<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * THE TRANSLATIONS OF A SEED (<seed>/<language>/), the same rule as the
 * sites' idiomas.mjs, ported to PHP without changing it:
 *
 * A translated page is NOT another markup file: it is the markup of the main
 * language (paginas/<slug>.html) with its texts swapped by the pairs of
 * <language>/paginas/<slug>.json:
 *
 *     "textos": [ [ "<text as written in the .html>", "<translation>" ], … ],
 *     "iguales": [ "<text that is the same in both languages>" ]
 *
 * So the translation inherits everything that is not text (blocks, classes,
 * photos, {{pagina:…}} links, which in the translation lead to the translated
 * page) and, above all, it goes OUT OF DATE LOUDLY: if someone changes a text
 * of the main language, its pair stops matching and the load stops saying
 * which (traducir()).
 *
 * What a text is (segmentos()): what a person reads, whole — the inside of a
 * p, h1-h6, li, figcaption, td, th, dt, dd, cite and a button's link, WITH
 * its inner tags; the alt, title, aria-label and placeholder attributes; in
 * the blocks' JSON, label, placeholder, text, subject, body, alt, title and
 * caption, and each line of «options». A pair only matches a WHOLE text:
 * before it «>», «"» or a written «\n»; after it «<», «"» or «\n».
 *
 * How to maintain: this file and idiomas.mjs of the sites say the same; while
 * a site still loads with cargar.mjs, a change here is a change there. The
 * trap: the pair is copied from the .html as is, with its entities and tags
 * (&nbsp;, <br>, <strong>), and inside a block's JSON line breaks are a
 * written «\n» («\\n» in the pair's .json). A pair that «does not match» is
 * almost always that. Test: tests/sembrar.test.mjs (level 1).
 */
final class Traduccion {

	const TEXT_TAGS = 'p|h[1-6]|li|figcaption|td|th|dt|dd|cite';
	const JSON_KEYS = 'label|placeholder|text|subject|body|alt|title|caption';
	const ATTRS     = 'alt|title|aria-label|placeholder';

	private static function has_words( string $s ): bool {
		return (bool) preg_match( '/\p{L}/u', (string) preg_replace( '/<[^>]*>|\[[^\]]*\]|\{\{[^}]*\}\}/', '', $s ) );
	}

	/** Like JavaScript's trim(): also the no-break space and the BOM. */
	private static function trim( string $s ): string {
		return (string) preg_replace( '/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u', '', $s );
	}

	/** Block comments and the rest, in order: [ is_comment, text ]. */
	private static function parts( string $markup ): array {
		$out  = array();
		$last = 0;
		if ( preg_match_all( '/<!--[\s\S]*?-->/', $markup, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as list( $text, $at ) ) {
				$out[] = array( false, substr( $markup, $last, $at - $last ) );
				$out[] = array( true, $text );
				$last  = $at + strlen( $text );
			}
		}
		$out[] = array( false, substr( $markup, $last ) );
		return $out;
	}

	/** The texts a person reads in a piece of block markup, raw, in order, without repeats. */
	public static function segmentos( string $markup ): array {
		$found = array();
		$add   = static function ( string $s ) use ( &$found ) {
			$t = self::trim( $s );
			if ( '' !== $t && self::has_words( $t ) && ! in_array( $t, $found, true ) ) {
				$found[] = $t;
			}
		};
		foreach ( self::parts( $markup ) as list( $is_comment, $text ) ) {
			if ( $is_comment ) {
				if ( preg_match( '/^<!-- semilla: titulo="([^"]+)" -->$/', $text, $h ) ) {
					$add( $h[1] );
				}
				if ( preg_match_all( '/"(' . self::JSON_KEYS . ')":"((?:[^"\\\\]|\\\\.)*)"/', $text, $mm, PREG_SET_ORDER ) ) {
					foreach ( $mm as $m ) {
						$add( $m[2] );
					}
				}
				if ( preg_match_all( '/"options":"((?:[^"\\\\]|\\\\.)*)"/', $text, $mm, PREG_SET_ORDER ) ) {
					foreach ( $mm as $m ) {
						foreach ( explode( '\\n', $m[1] ) as $line ) {
							$add( $line );
						}
					}
				}
				continue;
			}
			if ( preg_match_all( '/\s(?:' . self::ATTRS . ')="([^"]*)"/', $text, $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $m ) {
					$add( $m[1] );
				}
			}
			if ( preg_match_all( '/<(' . self::TEXT_TAGS . ')\b[^>]*>([\s\S]*?)<\/\1>/', $text, $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $m ) {
					// A li with a list inside: its text is what comes before the list.
					$add( preg_split( '/<(?:ul|ol)\b/', $m[2] )[0] );
				}
			}
			if ( preg_match_all( '/<a class="wp-block-button__link[^"]*"[^>]*>([\s\S]*?)<\/a>/', $text, $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $m ) {
					$add( $m[1] );
				}
			}
		}
		return $found;
	}

	/** Replaces every WHOLE occurrence of $from by $to. Returns [ text, count ]. */
	private static function replace_whole( string $text, string $from, string $to ): array {
		$out   = '';
		$count = 0;
		$i     = 0;
		$len   = strlen( $from );
		for ( $at = strpos( $text, $from ); false !== $at; $at = strpos( $text, $from, $at + 1 ) ) {
			$before    = substr( $text, max( 0, $at - 2 ), $at - max( 0, $at - 2 ) );
			$after     = (string) substr( $text, $at + $len, 2 );
			$ok_before = in_array( substr( $before, -1 ), array( '>', '"' ), true ) || '\\n' === $before;
			$ok_after  = in_array( substr( $after, 0, 1 ), array( '<', '"' ), true ) || '\\n' === $after;
			if ( $ok_before && $ok_after && $at >= $i ) {
				$out  .= substr( $text, $i, $at - $i ) . $to;
				$i     = $at + $len;
				$count++;
			}
			if ( $at + 1 > strlen( $text ) ) {
				break;
			}
		}
		return array( $out . substr( $text, $i ), $count );
	}

	/**
	 * Translates markup with a table of pairs. Throws, saying which, if a pair
	 * matches nothing (the original changed) or an original text is left
	 * untranslated and is not declared in «iguales».
	 */
	public static function traducir( string $markup, array $tabla, string $where ): string {
		$pares = array_values( (array) ( $tabla['textos'] ?? array() ) );
		usort( $pares, static fn( $a, $b ) => strlen( (string) $b[0] ) <=> strlen( (string) $a[0] ) );
		$sin_casar = array();
		$html      = $markup;
		foreach ( $pares as $par ) {
			list( $html, $count ) = self::replace_whole( $html, (string) $par[0], (string) $par[1] );
			if ( ! $count ) {
				$sin_casar[] = (string) $par[0];
			}
		}
		$iguales  = (array) ( $tabla['iguales'] ?? array() );
		$original = self::segmentos( $markup );
		$restos   = array_values( array_filter( self::segmentos( $html ), static fn( $s ) => in_array( $s, $original, true ) && ! in_array( $s, $iguales, true ) ) );
		$problems = array();
		$cut      = static fn( $s ) => mb_substr( $s, 0, 90 );
		if ( $sin_casar ) {
			$problems[] = count( $sin_casar ) . " par(es) que ya no casan con el original:\n    · " . implode( "\n    · ", array_map( $cut, $sin_casar ) );
		}
		if ( $restos ) {
			$problems[] = count( $restos ) . " texto(s) sin traducir (ni en «textos» ni en «iguales»):\n    · " . implode( "\n    · ", array_map( $cut, $restos ) );
		}
		if ( $problems ) {
			throw new \RuntimeException( esc_html( $where . ': ' . implode( "\n  ", $problems ) ) );
		}
		return $html;
	}
}
