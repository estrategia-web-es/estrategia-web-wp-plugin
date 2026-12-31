<?php
/**
 * RECOMMENDED: another consent manager is active while the consent module
 * has categories to ask about. Only registered when that module is on.
 *
 * Criterion: two consent managers at once can leave our notice on screen
 * doing nothing, with no error anywhere (class-consent.php, «Known
 * limitation»: which managers are known, and how to add one).
 *
 * Edge case, by name: without categories our notice is not printed, so
 * another manager is the only one there is: good, a warning would be noise.
 * The same when the theme brings its own notice and ours does not boot.
 *
 * Real case: CookieYes 3.6.1, found while rehearsing a client site's move to
 * the consent module (31/12/2026).
 *
 * The trap: only known plugins are seen. A banner pasted by hand, or printed
 * by a tag manager, does not show here.
 */

defined( 'ABSPATH' ) || exit;

use EstrategiaWeb\SiteHealth\Probe;

return array(
	'id'      => 'consent-managers',
	'async'   => false,
	'title'   => static fn() => __( 'Only one cookie notice is active', 'estrategiaweb-toolkit' ),
	'applies' => static fn() => Probe::module_on( 'consent' ),
	'gather'  => static function (): array {
		// The consent module's class lives in the Site namespace (it came from that plugin).
		if ( ! class_exists( \EstrategiaWeb\Site\Consent::class ) ) {
			return array(
				'others' => array(),
				'asks'   => false,
			);
		}
		return array(
			'others' => \EstrategiaWeb\Site\Consent::other_managers( Probe::active_plugins() ),
			'asks'   => \EstrategiaWeb\Site\Consent::active() && (bool) \EstrategiaWeb\Site\Consent::categories(),
		);
	},
	'judge'   => static function ( array $d ): array {
		$others = array_map( 'strval', (array) ( $d['others'] ?? array() ) );
		if ( ! $others || empty( $d['asks'] ) ) {
			return array(
				'status'      => 'good',
				'label'       => __( 'Only one cookie notice is active', 'estrategiaweb-toolkit' ),
				'description' => __( 'No other consent manager competes with the cookie notice of this plugin.', 'estrategiaweb-toolkit' ),
			);
		}
		return array(
			'status'      => 'recommended',
			'label'       => __( 'Two consent managers are active', 'estrategiaweb-toolkit' ),
			'description' => __( 'The cookie notice of this plugin may not work while another consent manager is active: it can show and record nothing, without any error. Keep only one.', 'estrategiaweb-toolkit' ),
			'items'       => $others,
			'actions'     => array(
				array(
					'path' => 'plugins.php',
					'text' => __( 'Plugins', 'estrategiaweb-toolkit' ),
				),
			),
		);
	},
);
