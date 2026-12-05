<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The payments table: one row per payment the site asked for.
 *
 *   {prefix}estrategia_web_payments
 *     token          32 random characters: the payment's name outside (the «go» and «return»
 *                    addresses, Stripe's client_reference_id). Never the numeric id.
 *     provider, mode stripe | fake; test | live, fixed when the payment is created
 *     state          pending | paid | failed | cancelled (Rules::can_move)
 *     amount         integer cents; currency ISO 4217
 *     concept        the line the bank shows («Aportación Ana Pérez»)
 *     form_id, submission_id, page_url   the ORIGIN: which form and which submission asked for it
 *     reference      the provider's reference of the payment (Stripe: pi_…)
 *     log            JSON, what happened and when (created, sent to pay, each notice)
 *
 * A payment knows only about payments (David, 30-11-2026): it stores no form
 * data. The consent and the public name stay in the submission, where they
 * were collected. The concept does carry a name when the form says so: it is
 * what the bank shows, and it is kept with the payment because the payment is
 * an accounting record and outlives the submission (purged after 365 days).
 *
 * Created idempotently on every load (maybe_install on plugins_loaded), like
 * banners and redirects: enabling the module does not go through plugin
 * activation.
 *
 * How to maintain:
 * - A change of shape: schema below and DB_VERSION + 1, in the same commit.
 * - The state only changes through move(): one UPDATE … WHERE state IN (the
 *   states it may come from), so two notices at once (Stripe's webhook and the
 *   visitor coming back) cannot both win. The one that changed the row is the
 *   one that sends the «paid» notifications.
 * - The trap (shared with banners and redirects): dbDelta is fussy (two spaces
 *   after PRIMARY KEY, one column per line) and says nothing when it dislikes
 *   something; in Playground the database is SQLite.
 */
final class Store {

	public const DB_VERSION     = 1;
	public const DB_VERSION_OPT = 'estrategia_web_payments_db_version';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'estrategia_web_payments';
	}

	public static function maybe_install(): void {
		if ( (int) get_option( self::DB_VERSION_OPT, 0 ) >= self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
token char(32) NOT NULL,
provider varchar(20) NOT NULL,
mode varchar(4) NOT NULL,
state varchar(10) NOT NULL,
amount bigint(20) unsigned NOT NULL,
currency char(3) NOT NULL,
concept varchar(255) NOT NULL DEFAULT '',
form_id varchar(64) NOT NULL DEFAULT '',
submission_id bigint(20) unsigned NOT NULL DEFAULT 0,
page_url varchar(2048) NOT NULL DEFAULT '',
lang varchar(20) NOT NULL DEFAULT '',
reference varchar(255) NOT NULL DEFAULT '',
log longtext NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
paid_at datetime NULL,
PRIMARY KEY  (id),
UNIQUE KEY token (token),
KEY form_state (form_id,state),
KEY created_at (created_at)
) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_VERSION_OPT, self::DB_VERSION, true );
	}

	/**
	 * A new payment, pending.
	 *
	 * @param array{provider: string, mode: string, amount: int, currency: string, concept: string, form_id: string, submission_id: int, page_url: string, lang: string} $row
	 * @return array|null The stored row (with its token), or null if the insert failed.
	 */
	public static function create( array $row ): ?array {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$row = array(
			'token'         => strtolower( wp_generate_password( 32, false ) ),
			'state'         => 'pending',
			'log'           => (string) wp_json_encode( array( self::event( 'created' ) ) ),
			'created_at'    => $now,
			'updated_at'    => $now,
		) + $row;
		if ( ! $wpdb->insert( self::table(), $row ) ) { // phpcs:ignore WordPress.DB
			return null;
		}
		return self::by_token( $row['token'] );
	}

	public static function by_token( string $token ): ?array {
		if ( ! preg_match( '/^[a-z0-9]{32}$/', $token ) ) {
			return null;
		}
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE token = %s', $token ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Moves a payment to another state if Rules::can_move() allows it, in ONE
	 * UPDATE guarded by the states it may come from (see the header).
	 *
	 * @return bool True if THIS call changed the row.
	 */
	public static function move( array $payment, string $to, string $reference, string $why ): bool {
		$from_states = array_values( array_filter( Rules::STATES, static fn( string $s ): bool => Rules::can_move( $s, $to ) ) );
		if ( ! $from_states ) {
			return false;
		}
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$in   = implode( ',', array_fill( 0, count( $from_states ), '%s' ) );
		$set  = 'state = %s, updated_at = %s' . ( 'paid' === $to ? ', paid_at = %s' : '' ) . ( '' !== $reference ? ', reference = %s' : '' );
		$args = array_merge(
			array( $to, $now ),
			'paid' === $to ? array( $now ) : array(),
			'' !== $reference ? array( $reference ) : array(),
			array( (int) $payment['id'] ),
			$from_states
		);
		$changed = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET {$set} WHERE id = %d AND state IN ({$in})", $args ) ); // phpcs:ignore WordPress.DB
		self::log( (int) $payment['id'], $changed ? $to : 'ignored:' . $to, $why );
		return $changed > 0;
	}

	/** Appends an event to the payment's log. */
	public static function log( int $id, string $what, string $detail = '' ): void {
		global $wpdb;
		$current = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT log FROM ' . self::table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB
		$log     = json_decode( $current, true ) ?: array();
		$log[]   = self::event( $what, $detail );
		$wpdb->update( self::table(), array( 'log' => (string) wp_json_encode( array_slice( $log, -50 ) ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
	}

	private static function event( string $what, string $detail = '' ): array {
		return array_filter(
			array(
				'at'     => gmdate( 'c' ),
				'what'   => $what,
				'detail' => $detail,
			)
		);
	}

	/**
	 * Paid payments of a form: how much and how many. The campaign counter
	 * reads this (paid only: a request that never paid is not money).
	 *
	 * @return array{sum: int, count: int} sum in cents.
	 */
	public static function totals( string $form_id, string $mode = 'live' ): array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) AS s, COUNT(*) AS c FROM ' . self::table() . " WHERE form_id = %s AND state = 'paid' AND mode = %s", $form_id, $mode ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array(
			'sum'   => (int) ( $row['s'] ?? 0 ),
			'count' => (int) ( $row['c'] ?? 0 ),
		);
	}

	/**
	 * A page of payments, newest first, for the admin list.
	 *
	 * @return array{rows: array, total: int}
	 */
	public static function query( string $state = '', int $per_page = 50, int $page = 1 ): array {
		global $wpdb;
		$where = in_array( $state, Rules::STATES, true ) ? $wpdb->prepare( 'WHERE state = %s', $state ) : '';
		$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " {$where}" ); // phpcs:ignore WordPress.DB
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . " {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, max( 0, $page - 1 ) * $per_page ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array(
			'rows'  => array_map( array( self::class, 'decode' ), $rows ?: array() ),
			'total' => $total,
		);
	}

	public static function decode( array $row ): array {
		$row['id']            = (int) $row['id'];
		$row['amount']        = (int) $row['amount'];
		$row['submission_id'] = (int) $row['submission_id'];
		$row['log']           = json_decode( (string) $row['log'], true ) ?: array();
		return $row;
	}
}
