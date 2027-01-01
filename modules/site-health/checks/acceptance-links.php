<?php
/**
 * RECOMMENDED: a mandatory acceptance checkbox does not link to a published
 * page: the visitor accepts something they cannot read.
 *
 * What is looked at:
 * - the checkbox blocks of our forms (consent or required) in published
 *   content, at most 200 posts. A consent box links as
 *   Forms\Blocks::consent_label_html() does: {text} to privacyUrl or the
 *   privacy page, {text|url} to that url. A required box that is not a
 *   consent has no link: its braces are stripped;
 * - WooCommerce's terms page, when one is chosen;
 * - the filter estrategia_web_acceptance_checkboxes (items «label» and
 *   «urls»), for custom plugins, whose checkboxes cannot be discovered.
 * Links to another domain are accepted without fetching them.
 *
 * Real case (issue #92): «I accept the booking conditions», with no page.
 *
 * Edge case: one dead link among several is enough to warn.
 */

defined( 'ABSPATH' ) || exit;

use EstrategiaWeb\SiteHealth\Probe;

return array(
	'id'     => 'acceptance-links',
	'async'  => false,
	'title'  => static fn() => __( 'Acceptance checkboxes link to a published page', 'estrategiaweb-toolkit' ),
	'gather' => static function (): array {
		global $wpdb;
		$privacy     = (int) get_option( 'wp_page_for_privacy_policy' );
		$privacy_url = $privacy && 'publish' === get_post_status( $privacy ) ? (string) get_permalink( $privacy ) : '';

		// Whether a link leads somewhere: another domain, or a published page of ours.
		$works = static function ( string $url ) use ( $privacy_url ): bool {
			$url = trim( $url );
			if ( '' === $url || '#' === $url[0] ) {
				return false;
			}
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) {
				return false;
			}
			$bare = static fn( string $h ): string => (string) preg_replace( '/^www\./', '', strtolower( $h ) );
			if ( ! empty( $parts['host'] ) && $bare( $parts['host'] ) !== $bare( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return true;
			}
			if ( empty( $parts['host'] ) ) {
				$url = home_url( '/' . ltrim( $url, '/' ) );
			}
			$id = url_to_postid( $url );
			$id = $id ? $id : attachment_url_to_postid( $url );
			if ( $id ) {
				return 'attachment' === get_post_type( $id ) || 'publish' === get_post_status( $id );
			}
			return untrailingslashit( $url ) === untrailingslashit( home_url() )
				|| ( '' !== $privacy_url && untrailingslashit( $url ) === untrailingslashit( $privacy_url ) );
		};
		$box   = static fn( string $label, string $where, array $urls ): array => array(
			'label' => wp_strip_all_tags( $label ),
			'where' => $where,
			'links' => array_map( static fn( $u ) => array( 'url' => (string) $u, 'ok' => $works( (string) $u ) ), array_values( $urls ) ),
		);
		$boxes = array();

		if ( Probe::module_on( 'forms' ) ) {
			$ids  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a LIKE over post_content has no API; capped.
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post','wp_block','eweb_form') AND post_content LIKE %s ORDER BY ID ASC LIMIT 200",
					'%' . $wpdb->esc_like( '<!-- wp:estrategia-web-forms/checkbox ' ) . '%'
				)
			);
			$walk = static function ( array $blocks, string $where ) use ( &$walk, &$boxes, $box, $privacy_url ): void {
				foreach ( $blocks as $block ) {
					$a = (array) ( $block['attrs'] ?? array() );
					if ( 'estrategia-web-forms/checkbox' === ( $block['blockName'] ?? '' ) && ( ! empty( $a['consent'] ) || ! empty( $a['required'] ) ) ) {
						$label = trim( (string) ( $a['label'] ?? '' ) );
						if ( '' === $label && ! empty( $a['consent'] ) ) {
							$label = __( 'I have read and accept the {privacy policy}.', 'estrategiaweb-toolkit' );
						}
						$urls = array();
						if ( ! empty( $a['consent'] ) && preg_match_all( '/\{[^}|]+(?:\|([^}]*))?\}/', $label, $m, PREG_SET_ORDER ) ) {
							$own = trim( (string) ( $a['privacyUrl'] ?? '' ) );
							foreach ( $m as $link ) {
								$urls[] = isset( $link[1] ) ? html_entity_decode( trim( $link[1] ) ) : ( '' !== $own ? $own : $privacy_url );
							}
						}
						$boxes[] = $box( (string) preg_replace( '/\{([^}|]+)(?:\|[^}]*)?\}/', '$1', $label ), $where, $urls );
					}
					$walk( (array) ( $block['innerBlocks'] ?? array() ), $where );
				}
			};
			foreach ( $ids as $id ) {
				$post = get_post( (int) $id );
				if ( $post ) {
					$walk( parse_blocks( $post->post_content ), sprintf( '%s (#%d)', $post->post_title, $post->ID ) );
				}
			}
		}

		$terms = class_exists( 'WooCommerce' ) ? (int) get_option( 'woocommerce_terms_page_id' ) : 0;
		if ( $terms > 0 ) {
			$url     = (string) get_permalink( $terms );
			$boxes[] = array(
				'label' => __( 'Terms and conditions', 'estrategiaweb-toolkit' ),
				'where' => 'WooCommerce',
				'links' => array( array( 'url' => $url, 'ok' => 'publish' === get_post_status( $terms ) ) ),
			);
		}

		foreach ( (array) apply_filters( 'estrategia_web_acceptance_checkboxes', array() ) as $item ) {
			if ( is_array( $item ) ) {
				$boxes[] = $box( (string) ( $item['label'] ?? '' ), __( 'declared by code', 'estrategiaweb-toolkit' ), (array) ( $item['urls'] ?? array() ) );
			}
		}
		return array( 'boxes' => $boxes );
	},
	'judge'  => static function ( array $d ): array {
		$items = array();
		foreach ( (array) ( $d['boxes'] ?? array() ) as $box ) {
			$name = (string) ( $box['label'] ?? '' );
			$at   = (string) ( $box['where'] ?? '' );
			if ( empty( $box['links'] ) ) {
				/* translators: 1: checkbox label, 2: where it is. */
				$items[] = sprintf( __( '«%1$s» in %2$s: no link', 'estrategiaweb-toolkit' ), $name, $at );
				continue;
			}
			foreach ( (array) $box['links'] as $link ) {
				if ( empty( $link['ok'] ) ) {
					/* translators: 1: checkbox label, 2: where it is, 3: the link's address. */
					$items[] = sprintf( __( '«%1$s» in %2$s: its link does not lead to a published page (%3$s)', 'estrategiaweb-toolkit' ), $name, $at, '' !== (string) ( $link['url'] ?? '' ) ? (string) $link['url'] : '—' );
				}
			}
		}
		if ( ! $items ) {
			return array(
				'status'      => 'good',
				'label'       => __( 'Acceptance checkboxes link to a published page', 'estrategiaweb-toolkit' ),
				'description' => __( 'Every mandatory acceptance checkbox found has a link that works.', 'estrategiaweb-toolkit' ),
			);
		}
		return array(
			'status'      => 'recommended',
			'label'       => __( 'Some acceptance checkboxes link to nothing', 'estrategiaweb-toolkit' ),
			'description' => __( 'A visitor who must accept something has to be able to read it: the checkbox needs a link to a published page.', 'estrategiaweb-toolkit' ),
			'items'       => $items,
		);
	},
);
