<?php
/**
 * RECOMMENDED: the browser connects to domains no declared data recipient
 * covers (the consent module's Recipient_Registry), or nothing can be
 * measured.
 *
 * Real case (issue #92): every booking went to a Google calendar and an Apps
 * Script that no legal page named. Note that this check would NOT see that
 * one if the server made the call: server-side recipients are declared in
 * code.
 *
 * Edge case: «nothing measurable» (no category asked, or the detector off)
 * warns too: an empty list would read as «all good».
 */

defined( 'ABSPATH' ) || exit;

use EstrategiaWeb\SiteHealth\Probe;

return array(
	'id'      => 'recipients-undeclared',
	'async'   => false,
	'title'   => static fn() => __( 'Measured third-party domains are declared', 'estrategiaweb-toolkit' ),
	'applies' => static fn() => Probe::module_on( 'consent' ),
	'gather'  => static function (): array {
		return array(
			'hosts'      => array_map( 'strval', array_keys( \EstrategiaWeb\Site\Recipient_Registry::undeclared() ) ),
			'measurable' => \EstrategiaWeb\Site\Consent::active()
				&& \EstrategiaWeb\Site\Consent::categories()
				&& \EstrategiaWeb\Site\Cookie_Registry::settings()['detector'],
		);
	},
	'judge'   => static function ( array $d ): array {
		$hosts   = array_map( 'strval', (array) ( $d['hosts'] ?? array() ) );
		$actions = array(
			array(
				'path' => 'admin.php?page=estrategia-web-settings&tab=recipients',
				'text' => __( 'Estrategia Web › Settings › Data recipients', 'estrategiaweb-toolkit' ),
			),
		);
		if ( $hosts ) {
			return array(
				'status'      => 'recommended',
				'label'       => __( 'The site connects to domains nobody declared', 'estrategiaweb-toolkit' ),
				'description' => __( 'Visitors’ browsers connected to these third-party domains and no declared data recipient covers them:', 'estrategiaweb-toolkit' ),
				'items'       => $hosts,
				'actions'     => $actions,
			);
		}
		if ( empty( $d['measurable'] ) ) {
			return array(
				'status'      => 'recommended',
				'label'       => __( 'Third-party domains cannot be measured', 'estrategiaweb-toolkit' ),
				'description' => __( 'The cookie notice asks about no category, or the detector is off, so no browser reports anything.', 'estrategiaweb-toolkit' ),
				'actions'     => $actions,
			);
		}
		return array(
			'status'      => 'good',
			'label'       => __( 'Measured third-party domains are declared', 'estrategiaweb-toolkit' ),
			'description' => __( 'Every domain measured in visitors’ browsers belongs to a declared recipient. Calls made by the server are not measured.', 'estrategiaweb-toolkit' ),
		);
	},
);
