<?php
namespace EstrategiaWeb\Site;

defined( 'ABSPATH' ) || exit;

/**
 * The site's DATA RECIPIENT REGISTRY: which third parties the site sends data
 * to, what for, where they are and where the data comes from. It feeds
 * «Estrategia Web › Settings › Data recipients»
 * (admin/class-recipients-page.php) and the Site Health check
 * «recipients-undeclared». It states technical facts only: it writes no legal
 * text and fixes nothing.
 *
 * Three sources, and no manual form:
 * 1. DECLARED: the filter estrategia_web_data_recipients. Each module that
 *    sends data out adds its item in its own module.php, only when it is
 *    really configured; site code does the same. An item:
 *      array( 'id' => 'stripe', 'name' => 'Stripe', 'purpose' => '…',
 *             'location' => 'Ireland, United States', 'data' => 'payment form',
 *             'domains' => array( 'stripe.com' ) )
 *    «location» may be empty; «domains» is empty for a server-side recipient.
 * 2. WORDPRESS: the plugins that call wp_add_privacy_policy_content(). Only
 *    their NAMES are listed: their texts are never copied, stored or printed.
 * 3. MEASURED: the third-party HOST NAMES the visitor's browser connected to,
 *    sent by the cookie detector (blocks/consent/view.js,
 *    class-cookie-rest.php). Stored in estrategia_web_recipients_seen (no
 *    autoload): host => first_seen, last_seen. Nothing about the visitor.
 *
 * LIMITS of what is measured:
 * - The detector only runs where it already ran: the notice asks about some
 *   category, the detector is on and an anonymous visitor accepted something.
 * - The browser cannot see server-to-server calls (a script URL called from
 *   PHP, a calendar, the Mailchimp API) nor a full-page redirect to a gateway.
 *   Those must be declared through the filter.
 * - WordPress privacy texts name no domains, so they never clear the «not
 *   declared» mark.
 *
 * How to maintain:
 * - Who and when: whoever adds a module or a service that sends data out adds
 *   its filter, with the domains the browser connects to.
 * - A domain covers itself and its subdomains (covers()): «google.com» covers
 *   www.google.com and NOT notgoogle.com.
 * - core_declared() reads the private list of WP_Privacy_Policy_Content on
 *   purpose: its public get_suggested_policy_text() WRITES the privacy page's
 *   cache (post meta) and would silence WordPress's «suggested text changed»
 *   notice. If core renames the property, the list is just empty.
 * - The trap: the report is public, so a host can be made up. MAX_HOSTS caps
 *   the list, every host is escaped where printed, and the screen deletes.
 * - Tests: modules/consent/tests/recipients-pure.test.mjs (level 1) and
 *   cookies.test.mjs (level 2).
 */
final class Recipient_Registry {

	public const FILTER = 'estrategia_web_data_recipients';

	/** Measured hosts: host => first_seen, last_seen. */
	public const OPTION = 'estrategia_web_recipients_seen';

	/** Maximum measured hosts (the report is public). */
	public const MAX_HOSTS = 200;

	/** The declared recipients, by id. @return array<string, array> */
	public static function declared(): array {
		return self::clean_declared( (array) apply_filters( self::FILTER, array() ) );
	}

	/** Drops items without id or name and merges repeated ids. Pure but for strip_tags. */
	public static function clean_declared( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$row = array();
			foreach ( array( 'id', 'name', 'purpose', 'location', 'data' ) as $field ) {
				$row[ $field ] = is_scalar( $item[ $field ] ?? null ) ? trim( strip_tags( (string) $item[ $field ] ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class.
			}
			$row['id'] = (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $row['id'] ) );
			if ( '' === $row['id'] || '' === $row['name'] ) {
				continue;
			}
			$domains        = array_filter( array_map( array( self::class, 'clean_host' ), (array) ( $item['domains'] ?? array() ) ), 'strlen' );
			$row['domains'] = array_values( array_unique( $domains ) );
			$id             = $row['id'];
			if ( isset( $out[ $id ] ) ) {
				foreach ( array( 'purpose', 'location', 'data' ) as $field ) {
					if ( '' === $out[ $id ][ $field ] ) {
						$out[ $id ][ $field ] = $row[ $field ];
					}
				}
				$out[ $id ]['domains'] = array_values( array_unique( array_merge( $out[ $id ]['domains'], $row['domains'] ) ) );
				continue;
			}
			$out[ $id ] = $row;
		}
		return $out;
	}

	/** A DNS name with a dot, in lower case; '' for anything else (URL, path, port, IP, localhost). */
	public static function clean_host( mixed $host ): string {
		if ( ! is_string( $host ) ) {
			return '';
		}
		$host = strtolower( rtrim( trim( $host ), '.' ) );
		// The last label starts with a letter: that rejects IPv4 literals.
		$ok = strlen( $host ) <= 253 && preg_match( '/^(?:[a-z0-9_](?:[a-z0-9_\-]{0,61}[a-z0-9_])?\.)+[a-z](?:[a-z0-9\-]{0,61}[a-z0-9])?$/D', $host );
		return $ok ? $host : '';
	}

	/** Whether the host is the site's: «www.» ignored, subdomains are own (the rule of External_Links::is_external). */
	public static function is_own( string $host, string $home_host ): bool {
		$bare = static fn( string $h ): string => (string) preg_replace( '/^www\./', '', strtolower( rtrim( $h, '.' ) ) );
		$host = $bare( $host );
		$home = $bare( $home_host );
		return '' !== $home && ( $host === $home || str_ends_with( $host, '.' . $home ) );
	}

	/** Whether a declared domain covers a host: equal, or a subdomain of it. */
	public static function covers( string $domain, string $host ): bool {
		return '' !== $domain && ( $host === $domain || str_ends_with( $host, '.' . $domain ) );
	}

	/**
	 * Declared next to measured.
	 *
	 * @param array<string, array> $declared From declared().
	 * @param array<string, array> $seen     From seen().
	 * @return array{entries: array<string, array>, undeclared: array<string, array>} Each entry gets «measured» (host => dates).
	 */
	public static function compare( array $declared, array $seen ): array {
		$undeclared = $seen;
		foreach ( $declared as $id => $entry ) {
			$declared[ $id ]['measured'] = array();
			foreach ( $seen as $host => $dates ) {
				foreach ( $entry['domains'] as $domain ) {
					if ( self::covers( $domain, (string) $host ) ) {
						$declared[ $id ]['measured'][ $host ] = $dates;
						unset( $undeclared[ $host ] );
						break;
					}
				}
			}
		}
		return array(
			'entries'    => $declared,
			'undeclared' => $undeclared,
		);
	}

	/** The list with one more report in it: own and invalid hosts dropped, capped. Pure. */
	public static function merge_seen( array $seen, array $hosts, string $home_host, int $now ): array {
		foreach ( $hosts as $raw ) {
			$host = self::clean_host( $raw );
			if ( '' === $host || self::is_own( $host, $home_host ) ) {
				continue;
			}
			if ( isset( $seen[ $host ] ) ) {
				$seen[ $host ]['last_seen'] = $now;
			} elseif ( count( $seen ) < self::MAX_HOSTS ) {
				$seen[ $host ] = array(
					'first_seen' => $now,
					'last_seen'  => $now,
				);
			}
		}
		return $seen;
	}

	/** @return array<string, array{first_seen: int, last_seen: int}> */
	public static function seen(): array {
		$seen = get_option( self::OPTION, array() );
		return is_array( $seen ) ? $seen : array();
	}

	public static function record_seen( array $hosts ): void {
		$seen = self::seen();
		$next = self::merge_seen( $seen, $hosts, (string) wp_parse_url( home_url(), PHP_URL_HOST ), time() );
		if ( $next !== $seen ) {
			update_option( self::OPTION, $next, false );
		}
	}

	public static function delete( string $host ): bool {
		$seen = self::seen();
		if ( ! isset( $seen[ $host ] ) ) {
			return false;
		}
		unset( $seen[ $host ] );
		update_option( self::OPTION, $seen, false );
		return true;
	}

	/** Measured hosts no declared recipient covers. @return array<string, array> */
	public static function undeclared(): array {
		return self::compare( self::declared(), self::seen() )['undeclared'];
	}

	/** Names of the plugins that gave WordPress a privacy text (see the header). @return string[] */
	public static function core_declared(): array {
		if ( ! class_exists( 'WP_Privacy_Policy_Content' ) || ! property_exists( 'WP_Privacy_Policy_Content', 'policy_content' ) ) {
			return array();
		}
		$property = new \ReflectionProperty( 'WP_Privacy_Policy_Content', 'policy_content' );
		$property->setAccessible( true ); // Needed on PHP 8.0.
		$names = array();
		foreach ( (array) $property->getValue() as $entry ) {
			$names[] = trim( (string) ( $entry['plugin_name'] ?? '' ) );
		}
		return array_values( array_unique( array_filter( $names, 'strlen' ) ) );
	}
}
