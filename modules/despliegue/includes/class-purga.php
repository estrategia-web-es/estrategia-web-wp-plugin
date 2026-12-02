<?php
namespace EstrategiaWeb\Despliegue;

defined( 'ABSPATH' ) || exit;

/**
 * Empties every cache the site has. Each adapter is written out with its own
 * function or action name (a name taken from a table is a dynamic hook name
 * for Plugin Check; same reason as modules/cache-purge).
 */
final class Purga {

	/**
	 * @return string[] what was emptied.
	 */
	public static function ejecutar(): array {
		$hecho = array();
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
			$hecho[] = 'siteground';
		}
		if ( defined( 'LSCWP_V' ) ) {
			do_action( 'litespeed_purge_all' );
			$hecho[] = 'litespeed-cache';
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$hecho[] = 'wp-rocket';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$hecho[] = 'w3-total-cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$hecho[] = 'wp-super-cache';
		}
		wp_cache_flush();
		$hecho[] = 'object-cache';
		self::opcache();
		return $hecho;
	}

	/**
	 * PHP's own cache: after a swap of folders it may keep serving the old
	 * files until its revalidation time passes. Safe in the middle of a
	 * request: what is already compiled stays in memory.
	 */
	public static function opcache(): void {
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}
