<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * A fake payment provider, to test the whole flow without a bank: its
 * «payment page» is a page of the site with four buttons —pay, fail,
 * cancel, and pay twice (the duplicate notice)— that do what the bank would.
 *
 * It exists ONLY where wp-config.php says so:
 *
 *     define( 'ESTRATEGIA_WEB_PAYMENTS_FAKE', true );
 *
 * Why it is needed (docs/payment-gateway.md in a client's repo): on
 * another site the bank's test environment failed and the flow was only ever
 * checked with a real charge. With this, the form, the states, the «paid»
 * notifications and the return messages are checked with no account at all.
 *
 * How to maintain:
 * - What it does must stay what a provider does: «pay» goes through
 *   Payments::confirm() like Stripe's notice, «cancel» through the same return
 *   address. A shortcut here (writing the state directly) would test a flow
 *   the real one does not have.
 * - The trap: it confirms whatever the person in front clicks. That is why
 *   it hangs from a constant and not from a setting: a setting can be switched
 *   on from the admin of a real site; wp-config.php cannot.
 */
final class Fake {

	public const PARAM = 'estrategia_web_fake_payment';

	public static function enabled(): bool {
		return defined( 'ESTRATEGIA_WEB_PAYMENTS_FAKE' ) && true === ESTRATEGIA_WEB_PAYMENTS_FAKE;
	}

	public static function boot(): void {
		if ( self::enabled() ) {
			add_action( 'template_redirect', array( self::class, 'page' ) );
		}
	}

	public static function url( string $token ): string {
		return add_query_arg( self::PARAM, $token, home_url( '/' ) );
	}

	/** The fake payment page, and what its buttons do. */
	public static function page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential, as on the bank's page.
		$token = isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		if ( '' === $token ) {
			return;
		}
		$payment = Store::by_token( $token );
		if ( ! $payment || 'fake' !== $payment['provider'] ) {
			wp_die( 'Unknown payment.', '', array( 'response' => 404 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$return = rest_url( Payments::NS . '/payments/return' );
		$back   = static fn( string $r ): string => add_query_arg( array( 'p' => $token, 'r' => $r ), $return );
		$ref    = 'fake_' . substr( $token, 0, 8 );
		switch ( $action ) {
			case 'pay':
				Payments::confirm( $payment, 'paid', $ref, 'fake: pay' );
				wp_safe_redirect( $back( 'ok' ) );
				exit;
			case 'twice':
				Payments::confirm( $payment, 'paid', $ref, 'fake: pay' );
				Payments::confirm( Store::by_token( $token ) ?? $payment, 'paid', $ref, 'fake: duplicate notice' );
				wp_safe_redirect( $back( 'ok' ) );
				exit;
			case 'fail':
				Payments::confirm( $payment, 'failed', '', 'fake: fail' );
				wp_safe_redirect( $back( 'cancel' ) );
				exit;
			case 'cancel':
				wp_safe_redirect( $back( 'cancel' ) );
				exit;
		}
		$button = static fn( string $do, string $label ): string => '<p><a class="button" href="' . esc_url( add_query_arg( 'do', $do, self::url( $token ) ) ) . '" data-do="' . esc_attr( $do ) . '">' . esc_html( $label ) . '</a></p>';
		$html = '<h1>Fake payment</h1><p>' . esc_html( $payment['concept'] ) . ': <strong>' . esc_html( Rules::format_amount( $payment['amount'], $payment['currency'] ) ) . '</strong></p>'
			. $button( 'pay', 'Pay' ) . $button( 'fail', 'Fail' ) . $button( 'cancel', 'Cancel' ) . $button( 'twice', 'Pay, and the notice arrives twice' );
		wp_die(
			wp_kses_post( $html ), // Already escaped piece by piece; kses again so it is escaped AT the output (WordPress.org rule).
			'Fake payment',
			array( 'response' => 200 )
		);
	}
}
