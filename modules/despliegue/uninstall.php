<?php
defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is deleted (see /uninstall.php): removes the two roles,
 * the module's options and the database dumps with their folder. The dumps are
 * deleted without asking: they are technical copies of data that stays in the
 * database, and nothing would protect or list them once the plugin is gone.
 * The «.ant» folders of themes and plugins are left where they are.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$estrategia_web_dir = (string) get_option( 'estrategia_web_despliegue_dir', '' );
// Only a folder this module created (copias-<hex>), and only its own files.
if ( preg_match( '#/copias-[0-9a-f]{12,24}$#', $estrategia_web_dir ) && is_dir( $estrategia_web_dir ) ) {
	foreach ( array_merge( (array) glob( $estrategia_web_dir . '/copia-*' ), array( $estrategia_web_dir . '/index.php', $estrategia_web_dir . '/.htaccess' ) ) as $estrategia_web_file ) {
		if ( is_file( $estrategia_web_file ) ) {
			unlink( $estrategia_web_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}
	@rmdir( $estrategia_web_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rmdir_rmdir
}

foreach ( array( 'dir', 'copias', 'copia_en_curso', 'lock', 'registro' ) as $estrategia_web_option ) {
	delete_option( 'estrategia_web_despliegue_' . $estrategia_web_option );
}
remove_role( 'tafona-lectura' );
remove_role( 'tafona-despliegue' );
