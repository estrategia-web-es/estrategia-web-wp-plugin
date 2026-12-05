<?php
/**
 * The look of the notification emails without configuring anything (2.27.0):
 * the site's logo centred on top, a thin band and the links in the theme's
 * main colour, and a footer with the site's name and address. David,
 * 05-12-2026: «basta algo por defecto como un recuadro, el logo centradito,
 * un pie, algo que podamos saber sin configurar muchas cosas»; templates per
 * form are for later.
 *
 * What it reads, in this order:
 * - The logo: the Site Logo block's option (site_logo), else the classic
 *   custom_logo theme mod. Neither, or a logo that cannot be converted (an
 *   SVG): the site's name in text, as before.
 * - The colour: accent() over the theme palette (theme.json).
 *
 * How to maintain:
 * - Who and when: whoever changes what the email template receives, here
 *   and in templates/email.php (its «Available variables») in the same commit.
 * - Edge case, by name: espanacoopera.com's logo exists only as WebP (the
 *   webp module converts uploads), and Outlook for Windows does not show
 *   WebP. So the email never links the attachment itself: logo_url() makes
 *   ONE PNG copy (uploads/estrategia-web-forms/email-logo-<id>-<mtime>.png,
 *   at most 480 px wide) and reuses it; a new logo has another id or mtime,
 *   so another file. Not the attachment URL either: the webp module may
 *   rewrite it to .webp. And the save turns off image_editor_output_format
 *   for itself: with the webp module on, «save as PNG» wrote a .webp (seen
 *   on espanacoopera.com, 05-12-2026: the PNG address gave 404).
 * - The trap: an email client loads the logo from the site. A site behind a
 *   password or on a local address sends emails with a broken image; the alt
 *   text is the site's name, so it still reads.
 */

namespace EstrategiaWeb\Forms;

defined( 'ABSPATH' ) || exit;

final class Email_Look {

	public const DEFAULT_ACCENT = '#1e1e1e';

	/** The widest the logo copy is made (twice the 240 px it is shown at). */
	public const LOGO_WIDTH = 480;

	/**
	 * The theme's main colour for the band and the links: the palette entry
	 * «primary», else «contrast», as long as it is a plain hex colour (a CSS
	 * variable or a gradient means nothing in an email). PURE (level 1).
	 *
	 * @param array<int, array{slug?: string, color?: string}> $palette theme.json's color.palette.
	 */
	public static function accent( array $palette ): string {
		foreach ( array( 'primary', 'contrast' ) as $slug ) {
			foreach ( $palette as $entry ) {
				$color = strtolower( trim( (string) ( $entry['color'] ?? '' ) ) );
				if ( $slug === ( $entry['slug'] ?? '' ) && preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color ) ) {
					return $color;
				}
			}
		}
		return self::DEFAULT_ACCENT;
	}

	/** The accent of this site. */
	public static function site_accent(): string {
		$palette = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) : array();
		return self::accent( is_array( $palette ) ? $palette : array() );
	}

	/** The PNG copy of the site's logo, or '' (the template then writes the name). */
	public static function logo_url(): string {
		$id = (int) get_option( 'site_logo' );
		if ( ! $id ) {
			$id = (int) get_theme_mod( 'custom_logo' );
		}
		$file = $id ? (string) get_attached_file( $id ) : '';
		if ( '' === $file || ! file_exists( $file ) ) {
			return '';
		}
		$uploads = wp_upload_dir( null, false );
		$name    = 'estrategia-web-forms/email-logo-' . $id . '-' . filemtime( $file ) . '.png';
		$path    = trailingslashit( $uploads['basedir'] ) . $name;
		$url     = trailingslashit( $uploads['baseurl'] ) . $name;
		if ( file_exists( $path ) ) {
			return $url;
		}
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return '';
		}
		$size = $editor->get_size();
		if ( ( $size['width'] ?? 0 ) > self::LOGO_WIDTH ) {
			$editor->resize( self::LOGO_WIDTH, null );
		}
		wp_mkdir_p( dirname( $path ) );
		// The webp module maps every saved PNG to WebP (image_editor_output_format): not this one.
		$as_is = static fn(): array => array();
		add_filter( 'image_editor_output_format', $as_is, PHP_INT_MAX );
		$saved = $editor->save( $path, 'image/png' );
		remove_filter( 'image_editor_output_format', $as_is, PHP_INT_MAX );
		return ! is_wp_error( $saved ) && 'image/png' === ( $saved['mime-type'] ?? '' ) ? $url : '';
	}
}
