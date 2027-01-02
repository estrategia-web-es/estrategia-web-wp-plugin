<?php
/**
 * RECOMMENDED: WooCommerce's privacy texts (checkout and registration) link
 * the policy by hand, or do not link it: they must use [privacy_policy].
 *
 * Real case (issue #92): a hand-written <a> to an address that did not exist
 * gave a 404 at checkout.
 *
 * Edge case: ANY <a> warns, even one that works today: it breaks when the
 * page moves. An empty text shows nothing and is not reported.
 *
 * Limits: only the current language's text is read, and the block checkout's
 * own terms text is not.
 */

defined( 'ABSPATH' ) || exit;

return array(
	'id'      => 'woo-privacy-text',
	'async'   => false,
	'title'   => static fn() => __( 'WooCommerce links the privacy policy with its marker', 'estrategiaweb-toolkit' ),
	'applies' => static fn() => class_exists( 'WooCommerce' ),
	'gather'  => static function (): array {
		$out = array();
		foreach ( array( 'checkout', 'registration' ) as $type ) {
			// WooCommerce's own default when the text was never saved.
			$out[ $type ] = function_exists( 'wc_get_privacy_policy_text' )
				? (string) wc_get_privacy_policy_text( $type )
				: (string) get_option( 'woocommerce_' . $type . '_privacy_policy_text', '[privacy_policy]' );
		}
		return $out;
	},
	'judge'   => static function ( array $d ): array {
		$labels = array(
			'checkout'     => __( 'Checkout privacy text', 'estrategiaweb-toolkit' ),
			'registration' => __( 'Registration privacy text', 'estrategiaweb-toolkit' ),
		);
		$items  = array();
		foreach ( $labels as $type => $label ) {
			$text = trim( (string) ( $d[ $type ] ?? '' ) );
			if ( preg_match( '/<a\b/i', $text ) ) {
				/* translators: %s: which WooCommerce text. */
				$items[] = sprintf( __( '%s: it has a hand-written link', 'estrategiaweb-toolkit' ), $label );
			} elseif ( '' !== $text && ! str_contains( $text, '[privacy_policy]' ) ) {
				/* translators: %s: which WooCommerce text. */
				$items[] = sprintf( __( '%s: it does not have [privacy_policy]', 'estrategiaweb-toolkit' ), $label );
			}
		}
		if ( ! $items ) {
			return array(
				'status'      => 'good',
				'label'       => __( 'WooCommerce links the privacy policy with its marker', 'estrategiaweb-toolkit' ),
				'description' => __( 'The privacy texts use [privacy_policy].', 'estrategiaweb-toolkit' ),
			);
		}
		return array(
			'status'      => 'recommended',
			'label'       => __( 'WooCommerce’s privacy text may link to the wrong place', 'estrategiaweb-toolkit' ),
			'description' => __( 'The marker [privacy_policy] always links to the page chosen in Settings › Privacy. A hand-written link breaks without anyone noticing.', 'estrategiaweb-toolkit' ),
			'items'       => $items,
			'actions'     => array(
				array(
					'path' => 'admin.php?page=wc-settings&tab=account',
					'text' => __( 'WooCommerce › Settings › Accounts & Privacy', 'estrategiaweb-toolkit' ),
				),
			),
		);
	},
);
