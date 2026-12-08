<?php
namespace EstrategiaWeb\Migraciones;

defined( 'ABSPATH' ) || exit;

/**
 * The seed folder, read-only: JSON (BOM stripped), HTML files, the photos of
 * media/, the language folders. No WordPress here: what to do with it is
 * Sembrador's. The what, why and how to maintain: modules/migraciones/module.php.
 */
final class Semilla {

	/** The extensions of media/ that are uploaded (the rest of media/, like alt.json, is not). */
	const MIME = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'svg'  => 'image/svg+xml',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
		'pdf'  => 'application/pdf',
	);

	/** @var string */
	private $dir;

	public function __construct( string $dir ) {
		$real = realpath( $dir );
		if ( ! $real || ! is_dir( $real ) ) {
			throw new \RuntimeException( esc_html( "No existe la carpeta de la semilla: {$dir}" ) );
		}
		$this->dir = rtrim( str_replace( '\\', '/', $real ), '/' );
		if ( ! is_file( $this->dir . '/empresa.json' ) || ! is_file( $this->dir . '/paginas.json' ) ) {
			throw new \RuntimeException( esc_html( "{$dir} no es una semilla: le faltan empresa.json o paginas.json" ) );
		}
	}

	public function dir(): string {
		return $this->dir;
	}

	public function path( string $rel ): string {
		return $this->dir . '/' . ltrim( $rel, '/' );
	}

	public function has( string $rel ): bool {
		return file_exists( $this->path( $rel ) );
	}

	/**
	 * A JSON file as an array. Missing: $default, or an error if $default is null.
	 */
	public function json( string $rel, ?array $default = null ): array {
		if ( ! $this->has( $rel ) ) {
			if ( null === $default ) {
				throw new \RuntimeException( esc_html( "Falta {$rel} en la semilla" ) );
			}
			return $default;
		}
		$data = json_decode( self::strip_bom( (string) file_get_contents( $this->path( $rel ) ) ), true );
		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( esc_html( "{$rel}: no es JSON válido (" . json_last_error_msg() . ')' ) );
		}
		return $data;
	}

	public function text( string $rel ): string {
		if ( ! $this->has( $rel ) ) {
			throw new \RuntimeException( esc_html( "Falta {$rel} en la semilla" ) );
		}
		return self::strip_bom( (string) file_get_contents( $this->path( $rel ) ) );
	}

	/** Names (with extension) of the files of a folder that end in $ext, sorted. */
	public function files( string $rel, string $ext ): array {
		$dir = $this->path( $rel );
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) scandir( $dir ) as $f ) {
			if ( is_string( $f ) && substr( $f, -strlen( $ext ) ) === $ext && is_file( "{$dir}/{$f}" ) ) {
				$out[] = $f;
			}
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	/** The photos of media/, relative («fotos/x.jpg») and sorted. */
	public function media_files(): array {
		$base = $this->path( 'media' );
		if ( ! is_dir( $base ) ) {
			return array();
		}
		$out = array();
		$it  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$ext = strtolower( pathinfo( $file->getFilename(), PATHINFO_EXTENSION ) );
			if ( isset( self::MIME[ $ext ] ) ) {
				$out[] = ltrim( substr( str_replace( '\\', '/', $file->getPathname() ), strlen( $base ) ), '/' );
			}
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * The other languages of the seed: folders named as a language code («ca»,
	 * «en», «pt-br») that have their own paginas.json.
	 */
	public function languages(): array {
		$out = array();
		foreach ( (array) scandir( $this->dir ) as $f ) {
			if ( is_string( $f ) && preg_match( '/^[a-z]{2}(-[a-z]{2})?$/', $f ) && is_file( "{$this->dir}/{$f}/paginas.json" ) ) {
				$out[] = $f;
			}
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	/** The «<!-- semilla: titulo="…" -->» first line of a block file, and the markup without it. */
	public static function header( string $raw, string $fallback ): array {
		$title = preg_match( '/^<!-- semilla: titulo="([^"]+)" -->\n?/', $raw, $m ) ? $m[1] : $fallback;
		return array( $title, preg_replace( '/^<!-- semilla:[^>]*-->\n?/', '', $raw ) );
	}

	public static function strip_bom( string $text ): string {
		return 0 === strpos( $text, "\xEF\xBB\xBF" ) ? substr( $text, 3 ) : $text;
	}

	/**
	 * media/<folder>/<name>.<ext> → «folder-name-ext»: the key with which a
	 * load recognises what it already uploaded. The extension goes inside
	 * (a client site, 03-10-2026: the favicon in .png and .svg asked for the same
	 * slug, WordPress gave «-2» to the second and the next load uploaded it
	 * again). Same result as mediaSlug() of the sites' cargar.mjs, so a site
	 * seeded with it is recognised.
	 */
	public static function media_slug( string $rel ): string {
		return self::slugify( preg_replace( '/[\\\\\/]/', '-', preg_replace( '/\.([a-z0-9]+)$/i', '-$1', $rel ) ) );
	}

	/** Like slugify() of cargar.mjs: accents off, lower case, anything else «-». */
	public static function slugify( string $text ): string {
		if ( class_exists( '\Normalizer' ) ) {
			$text = preg_replace( '/\p{Mn}+/u', '', (string) \Normalizer::normalize( $text, \Normalizer::FORM_D ) );
		} elseif ( function_exists( 'remove_accents' ) ) {
			$text = remove_accents( $text );
		}
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $text ) ), '-' );
	}
}
