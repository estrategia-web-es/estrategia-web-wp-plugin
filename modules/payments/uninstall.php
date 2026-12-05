<?php
defined( 'ABSPATH' ) || exit;

/**
 * When the plugin is DELETED (not deactivated). The gateway keys go ALWAYS:
 * a credential with no plugin to use it is only a risk. The payments table is
 * an accounting record and stays unless wp-config.php asks for it:
 *
 *     define( 'ESTRATEGIA_WEB_PAYMENTS_REMOVE_DATA', true );
 *
 * How to maintain: a new option or table of the module is deleted here, in
 * the same commit; a new secret goes in the «always» part.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'estrategia_web_payments' );

if ( defined( 'ESTRATEGIA_WEB_PAYMENTS_REMOVE_DATA' ) && true === ESTRATEGIA_WEB_PAYMENTS_REMOVE_DATA ) {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'estrategia_web_payments' ); // phpcs:ignore WordPress.DB
	delete_option( 'estrategia_web_payments_db_version' );
}
