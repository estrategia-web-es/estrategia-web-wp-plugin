<?php
/**
 * CRITICAL: WordPress's privacy policy page (Settings › Privacy) is not set,
 * does not exist or is not published, so get_privacy_policy_url() is empty
 * and every link WordPress and its plugins build to the policy is missing.
 *
 * Real case (issue #92): the setting pointed to the untouched «Privacy
 * Policy» draft WordPress creates on installing.
 *
 * Edge case: a site with a published privacy page that was never chosen in
 * Settings › Privacy fails too, on purpose: plugins read the setting.
 */

defined( 'ABSPATH' ) || exit;

return array(
	'id'     => 'privacy-page',
	'async'  => false,
	'title'  => static fn() => __( 'WordPress knows the privacy policy page', 'estrategiaweb-toolkit' ),
	'gather' => static function (): array {
		$id = (int) get_option( 'wp_page_for_privacy_policy' );
		return array(
			'id'     => $id,
			'status' => $id ? (string) get_post_status( $id ) : '',
			'url'    => (string) get_privacy_policy_url(),
		);
	},
	'judge'  => static function ( array $d ): array {
		$problem = '';
		if ( empty( $d['id'] ) ) {
			$problem = __( 'No page is chosen in Settings › Privacy', 'estrategiaweb-toolkit' );
		} elseif ( '' === (string) ( $d['status'] ?? '' ) ) {
			$problem = __( 'The chosen page does not exist', 'estrategiaweb-toolkit' );
		} elseif ( 'publish' !== $d['status'] ) {
			$problem = __( 'The chosen page is not published', 'estrategiaweb-toolkit' );
		} elseif ( '' === (string) ( $d['url'] ?? '' ) ) {
			$problem = __( 'WordPress gives no address for the privacy policy', 'estrategiaweb-toolkit' );
		}
		if ( '' === $problem ) {
			return array(
				'status'      => 'good',
				'label'       => __( 'WordPress knows the privacy policy page', 'estrategiaweb-toolkit' ),
				'description' => __( 'The page chosen in Settings › Privacy is published.', 'estrategiaweb-toolkit' ),
			);
		}
		return array(
			'status'      => 'critical',
			'label'       => __( 'The privacy policy page is not available', 'estrategiaweb-toolkit' ),
			'description' => __( 'WordPress, WooCommerce and the forms link to the page chosen in Settings › Privacy. Without a published one, those links disappear.', 'estrategiaweb-toolkit' ),
			'items'       => array( $problem ),
			'actions'     => array(
				array(
					'path' => 'options-privacy.php',
					'text' => __( 'Settings › Privacy', 'estrategiaweb-toolkit' ),
				),
			),
		);
	},
);
