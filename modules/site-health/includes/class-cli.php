<?php
namespace EstrategiaWeb\SiteHealth;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI: the privacy checks, to run them over every site at once.
 *
 *   wp estrategia-web privacy check [--format=table|json]
 *
 * Exit code: 0 = all good, 2 = at least one warning or critical. 1 stays for
 * WP-CLI's own errors, so «there are warnings» is not confused with «it did
 * not run».
 *
 * How to maintain: a new privacy check goes in CHECKS. A check whose
 * «applies» says no (no WooCommerce, consent off) is not listed.
 */
final class Cli {

	public const CHECKS = array( 'privacy-page', 'woo-privacy-text', 'acceptance-links', 'recipients-undeclared' );

	/** 0 when every status is «good», 2 otherwise. */
	public static function exit_code( array $statuses ): int {
		foreach ( $statuses as $status ) {
			if ( 'good' !== $status ) {
				return 2;
			}
		}
		return 0;
	}

	/**
	 * Runs the privacy checks.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default) or json.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 */
	public function check( $args, $assoc_args ): void {
		$checks = Registry::checks();
		$rows   = array();
		foreach ( self::CHECKS as $id ) {
			$check = $checks[ $id ] ?? null;
			if ( ! $check || ( isset( $check['applies'] ) && ! ( $check['applies'] )() ) ) {
				continue;
			}
			$result = Registry::result( $check );
			preg_match_all( '#<li>(.*?)</li>#s', $result['description'], $m );
			$rows[] = array(
				'check'  => $id,
				'status' => $result['status'],
				'label'  => $result['label'],
				'items'  => implode( '; ', array_map( static fn( $i ) => html_entity_decode( $i, ENT_QUOTES, 'UTF-8' ), $m[1] ) ),
			);
		}
		\WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'check', 'status', 'label', 'items' ) );
		\WP_CLI::halt( self::exit_code( array_column( $rows, 'status' ) ) );
	}
}
