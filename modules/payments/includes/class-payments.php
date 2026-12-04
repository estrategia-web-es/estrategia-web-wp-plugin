<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

use EstrategiaWeb\Forms\Definitions;
use EstrategiaWeb\Forms\Markers;
use EstrategiaWeb\Forms\Notifier;
use EstrategiaWeb\Forms\Rest as Forms_Rest;
use EstrategiaWeb\Forms\Submissions;

/**
 * The flow of a payment, from the form to «paid».
 *
 *   1. forms validates the submission and asks «estrategia_web_forms_errors»:
 *      errors() recomputes the amount from the definition and the values and
 *      refuses it under its field (missing, not a number, out of limits).
 *   2. forms stores the submission, sends its «created» notifications and asks
 *      «estrategia_web_forms_redirect»: redirect() creates the payment
 *      (pending) and answers its «go» address, on this site.
 *   3. GET  …/payments/go?p=<token>      creates the provider's session and sends the
 *      visitor to the provider's page (Stripe Checkout).
 *   4. GET  …/payments/return?p=<token>&r=ok|cancel   the visitor comes back. With
 *      «ok», the session is READ FROM STRIPE with the secret key (never believed
 *      from the address) and, if paid, confirmed. Then back to the page with
 *      forms' own result message (Forms_Rest::respond), and with what they
 *      typed if they have to try again.
 *   5. POST …/payments/stripe            Stripe's signed notice (the webhook):
 *      the one that confirms when the visitor never comes back.
 *   6. confirm(): Store::move() to paid, and only the call that moved it fires
 *      «estrategia_web_payment_paid» and sends the form's «paid» notifications
 *      (Notifier::send_event), with {{payment_amount}}, {{payment_concept}} and
 *      {{payment_reference}}.
 *
 * Steps 4 and 5 may arrive in either order, or both at once: Store::move()
 * makes only one of them win (its header).
 *
 * How to maintain:
 * - Who and when: whoever adds a provider adds it to providers(), to ready(),
 *   to go() and its notice route, in the same commit as its pure part in Rules.
 * - Criterion: the browser NEVER confirms a payment. «r=ok» only makes the
 *   server ask Stripe; «r=cancel» may mark it cancelled, which the bank can
 *   still overturn to paid (Rules::can_move).
 * - Edge case, by name: a visitor who leaves Stripe's page with «back» and
 *   sends the form again makes a SECOND submission and a second payment; the
 *   first stays pending until Stripe expires its session (24 h) and says so
 *   (checkout.session.expired → cancelled). Counting only «paid» is what keeps
 *   the campaign's figures right.
 * - The trap: the «go» address goes through forms' respond(), which appends
 *   ?af_result and #af-<form>-status; that is why the provider's address is
 *   never the target itself (wp_validate_redirect would refuse an outside
 *   host, and the fragment would break Stripe's) but reached from go().
 */
final class Payments {

	public const NS = 'estrategia-web/v1';

	public static function boot(): void {
		add_filter( 'estrategia_web_forms_errors', array( self::class, 'errors' ), 10, 3 );
		add_filter( 'estrategia_web_forms_redirect', array( self::class, 'redirect' ), 10, 5 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_data' ) );
	}

	/**
	 * The providers a form may choose. «fake» exists only where wp-config.php
	 * defines ESTRATEGIA_WEB_PAYMENTS_FAKE (the test WordPress, a local copy):
	 * it confirms whatever the person in front clicks, so a real site must
	 * never offer it.
	 *
	 * @return array<string, string> id → name.
	 */
	public static function providers(): array {
		$list = array( 'stripe' => 'Stripe' );
		if ( Fake::enabled() ) {
			$list['fake'] = __( 'Fake (tests only)', 'estrategiaweb-toolkit' );
		}
		return $list;
	}

	/** Whether a provider can take a payment now in the current mode. */
	public static function ready( string $provider ): bool {
		if ( 'stripe' === $provider ) {
			return '' !== Settings::stripe_secret( Settings::mode() );
		}
		return 'fake' === $provider && Fake::enabled();
	}

	/** The form's payment settings, or null if it does not charge. */
	public static function settings_of( array $definition ): ?array {
		$p = (array) ( $definition['payment'] ?? array() );
		return ! empty( $p['enabled'] ) ? $p : null;
	}

	/**
	 * The amount from the values, by the form's settings.
	 *
	 * @return array{cents: int|null, error: string|null}
	 */
	public static function amount_of( array $p, array $values ): array {
		return Rules::amount(
			(string) ( $values[ $p['amount_field'] ?? '' ] ?? '' ),
			(string) ( $values[ $p['other_field'] ?? '' ] ?? '' ),
			(float) ( $p['min'] ?? 1 ),
			(float) ( $p['max'] ?? 0 )
		);
	}

	/**
	 * On «estrategia_web_forms_errors»: the amount, checked before anything is stored.
	 *
	 * @param array<string, string> $errors
	 */
	public static function errors( array $errors, array $definition, array $values ): array {
		$p = self::settings_of( $definition );
		if ( ! $p ) {
			return $errors;
		}
		$amount_field = (string) ( $p['amount_field'] ?? '' );
		$other_field  = '' !== (string) ( $p['other_field'] ?? '' ) ? (string) $p['other_field'] : $amount_field;
		if ( '' === $amount_field || ! self::ready( (string) $p['provider'] ) || ! in_array( (string) $p['currency'], Rules::CURRENCIES, true ) ) {
			$errors[ '' !== $amount_field ? $amount_field : '_form' ] = __( 'Payments are not available right now. Please try again later.', 'estrategiaweb-toolkit' );
			return $errors;
		}
		$amount = self::amount_of( $p, $values );
		switch ( $amount['error'] ) {
			case 'missing':
				$chose_other = null === Rules::number( (string) ( $values[ $amount_field ] ?? '' ) ) && '' !== (string) ( $values[ $amount_field ] ?? '' );
				$errors[ $chose_other ? $other_field : $amount_field ] = $chose_other ? __( 'Write the amount.', 'estrategiaweb-toolkit' ) : __( 'Choose an amount.', 'estrategiaweb-toolkit' );
				break;
			case 'invalid':
				$errors[ $other_field ] = __( 'Write the amount as a number, for example 20.', 'estrategiaweb-toolkit' );
				break;
			case 'below':
				/* translators: %s: the minimum amount, such as «1,00 €». */
				$errors[ $other_field ] = sprintf( __( 'The minimum is %s.', 'estrategiaweb-toolkit' ), Rules::format_amount( (int) round( (float) $p['min'] * 100 ), (string) $p['currency'] ) );
				break;
			case 'above':
				/* translators: %s: the maximum amount, such as «10.000,00 €». */
				$errors[ $other_field ] = sprintf( __( 'The maximum is %s.', 'estrategiaweb-toolkit' ), Rules::format_amount( (int) round( (float) $p['max'] * 100 ), (string) $p['currency'] ) );
				break;
		}
		return $errors;
	}

	/**
	 * On «estrategia_web_forms_redirect»: the payment is created and the
	 * visitor goes to pay. The amount is recomputed here, never carried over.
	 */
	public static function redirect( string $target, int $submission_id, array $definition, array $values, string $page_url ): string {
		$p = self::settings_of( $definition );
		if ( ! $p ) {
			return $target;
		}
		$amount = self::amount_of( $p, $values );
		if ( null === $amount['cents'] ) {
			return $target; // errors() already refused it; unreachable unless a filter changed the values.
		}
		$payment = Store::create(
			array(
				'provider'      => (string) $p['provider'],
				'mode'          => 'fake' === $p['provider'] ? 'test' : Settings::mode(),
				'amount'        => (int) $amount['cents'],
				'currency'      => (string) $p['currency'],
				'concept'       => Rules::concept( (string) $p['concept_prefix'], (string) ( $values[ $p['concept_field'] ?? '' ] ?? '' ), (string) $definition['title'] ),
				'form_id'       => (string) $definition['form_id'],
				'submission_id' => $submission_id,
				'page_url'      => $page_url,
				'lang'          => (string) $definition['lang'],
			)
		);
		return $payment ? add_query_arg( 'p', $payment['token'], rest_url( self::NS . '/payments/go' ) ) : $target;
	}

	public static function routes(): void {
		// Public on purpose, like forms' /submit: what protects them is the token (32 random
		// characters, unguessable) and that none of them believes the browser about money.
		foreach ( array( 'go' => 'go', 'return' => 'back' ) as $route => $callback ) {
			register_rest_route(
				self::NS,
				'/payments/' . $route,
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, $callback ),
					'permission_callback' => '__return_true',
				)
			);
		}
		register_rest_route(
			self::NS,
			'/payments/stripe',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'stripe_notice' ),
				'permission_callback' => '__return_true', // Stripe's signature is checked inside (Rules::stripe_signature_ok).
			)
		);
	}

	/** GET …/payments/go: to the provider's page. */
	public static function go( \WP_REST_Request $request ): \WP_REST_Response {
		$payment = Store::by_token( (string) $request->get_param( 'p' ) );
		if ( ! $payment ) {
			return new \WP_REST_Response( array( 'ok' => false ), 404 );
		}
		if ( 'pending' !== $payment['state'] ) {
			return self::back_to_form( $payment, '' );
		}
		$return = rest_url( self::NS . '/payments/return' );
		$ok     = add_query_arg( array( 'p' => $payment['token'], 'r' => 'ok' ), $return );
		$cancel = add_query_arg( array( 'p' => $payment['token'], 'r' => 'cancel' ), $return );

		if ( 'fake' === $payment['provider'] && Fake::enabled() ) {
			Store::log( $payment['id'], 'sent', 'fake' );
			return self::to( Fake::url( $payment['token'] ) );
		}
		if ( 'stripe' === $payment['provider'] ) {
			// {CHECKOUT_SESSION_ID} is replaced by Stripe; written as is, not through add_query_arg.
			$session = Stripe::start( $payment, $ok . '&session_id={CHECKOUT_SESSION_ID}', $cancel, self::email_of( $payment ) );
			if ( ! is_wp_error( $session ) ) {
				Store::log( $payment['id'], 'sent', $session['id'] );
				return self::to( $session['url'] );
			}
			Store::log( $payment['id'], 'error', $session->get_error_message() );
		}
		return self::back_to_form( $payment, 'unavailable' );
	}

	/** GET …/payments/return: the visitor comes back from the provider. */
	public static function back( \WP_REST_Request $request ): \WP_REST_Response {
		$payment = Store::by_token( (string) $request->get_param( 'p' ) );
		if ( ! $payment ) {
			return new \WP_REST_Response( array( 'ok' => false ), 404 );
		}
		$way = 'cancel' === $request->get_param( 'r' ) ? 'cancel' : 'ok';
		if ( 'cancel' === $way ) {
			Store::move( $payment, 'cancelled', '', 'visitor came back with «cancel»' );
		} elseif ( 'pending' === $payment['state'] && 'stripe' === $payment['provider'] ) {
			$session = Stripe::session( (string) $request->get_param( 'session_id' ), (string) $payment['mode'] );
			if ( is_wp_error( $session ) ) {
				Store::log( $payment['id'], 'error', 'return: ' . $session->get_error_message() );
			} elseif ( ( $session['client_reference_id'] ?? '' ) === $payment['token'] ) {
				$read = Rules::stripe_session_outcome( $session );
				if ( 'paid' === $read['outcome'] ) {
					self::confirm( $payment, 'paid', $read['reference'], 'return: session read from Stripe' );
				}
			} else {
				Store::log( $payment['id'], 'error', 'return: the session belongs to another payment' );
			}
		}
		return self::back_to_form( Store::by_token( $payment['token'] ) ?? $payment, $way );
	}

	/** POST …/payments/stripe: Stripe's webhook. */
	public static function stripe_notice( \WP_REST_Request $request ): \WP_REST_Response {
		$body  = (string) $request->get_body();
		$event = json_decode( $body, true );
		if ( ! is_array( $event ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$mode = ! empty( $event['livemode'] ) ? 'live' : 'test';
		if ( ! Rules::stripe_signature_ok( $body, (string) $request->get_header( 'stripe_signature' ), Settings::stripe_webhook( $mode ), time() ) ) {
			return new \WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$read    = Rules::stripe_event( $event );
		$payment = '' !== $read['token'] ? Store::by_token( $read['token'] ) : null;
		// 200 for every signed event, ours or not: anything else makes Stripe retry for three days.
		if ( $payment && 'stripe' === $payment['provider'] && $payment['mode'] === $mode && null !== $read['outcome'] ) {
			self::confirm( $payment, $read['outcome'], $read['reference'], 'webhook ' . (string) $event['type'] );
		}
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Moves the payment and, if THIS call made it paid, tells the rest:
	 * the action (the child theme's thank-you list and counter) and the form's
	 * «paid» notifications.
	 */
	public static function confirm( array $payment, string $to, string $reference, string $why ): bool {
		if ( ! Store::move( $payment, $to, $reference, $why ) || 'paid' !== $to ) {
			return false;
		}
		$paid = Store::by_token( $payment['token'] ) ?? $payment;
		/**
		 * A payment has just been confirmed. Fired ONCE per payment.
		 *
		 * @param array $paid The payment row: token, amount (cents), currency, concept,
		 *                    form_id, submission_id (the ORIGIN: read what was consented there), reference…
		 */
		do_action( 'estrategia_web_payment_paid', $paid );
		Notifier::send_event(
			(int) $paid['submission_id'],
			'paid',
			array(
				Markers::PAYMENT_AMOUNT    => Rules::format_amount( (int) $paid['amount'], (string) $paid['currency'] ),
				Markers::PAYMENT_CONCEPT   => (string) $paid['concept'],
				Markers::PAYMENT_REFERENCE => (string) $paid['reference'],
			)
		);
		return true;
	}

	/**
	 * Back to the form's page with forms' own result message: thanks when it
	 * is paid, «we are confirming it» when Stripe has not said yet, and when it
	 * was not paid, what they typed so they can try again without retyping.
	 *
	 * @param string $way ok | cancel | unavailable | '' (the go address used again after the end).
	 */
	private static function back_to_form( array $payment, string $way ): \WP_REST_Response {
		$state = (string) $payment['state'];
		if ( 'paid' === $state ) {
			return Forms_Rest::respond( false, (string) $payment['page_url'], (string) $payment['form_id'], 200, 'ok', __( 'Thank you! Your payment has been received.', 'estrategiaweb-toolkit' ) );
		}
		if ( 'ok' === $way && 'pending' === $state ) {
			return Forms_Rest::respond( false, (string) $payment['page_url'], (string) $payment['form_id'], 200, 'ok', __( 'Thank you. We are confirming your payment with the bank; it only takes a moment.', 'estrategiaweb-toolkit' ) );
		}
		$message = 'unavailable' === $way
			? __( 'The payment page could not be opened and nothing has been charged. Please try again in a few minutes.', 'estrategiaweb-toolkit' )
			: __( 'The payment was not completed and nothing has been charged. You can try again.', 'estrategiaweb-toolkit' );
		return Forms_Rest::respond( false, (string) $payment['page_url'], (string) $payment['form_id'], 200, 'payment_' . ( '' !== $way ? $way : $state ), $message, array(), self::values_of( $payment ) );
	}

	/** What the visitor typed, from the payment's submission (to fill the form again). */
	private static function values_of( array $payment ): array {
		$row = Submissions::get( (int) $payment['submission_id'] );
		$out = array();
		foreach ( $row ? (array) $row['data'] : array() as $item ) {
			if ( 'file' !== ( $item['type'] ?? '' ) ) {
				$out[ (string) $item['name'] ] = (string) ( $item['value'] ?? '' );
			}
		}
		return $out;
	}

	/** The address to fill in on the payment page: the form's email field, if it has a valid one. */
	private static function email_of( array $payment ): string {
		$row        = Submissions::get( (int) $payment['submission_id'] );
		$definition = $row ? Definitions::load( (string) $row['definition_hash'] ) : null;
		$field      = (string) ( $definition['payment']['email_field'] ?? '' );
		if ( '' === $field ) {
			return '';
		}
		$email = (string) ( self::values_of( $payment )[ $field ] ?? '' );
		return is_email( $email ) ? $email : '';
	}

	/** A 302 to an outside address (the provider's page). */
	private static function to( string $url ): \WP_REST_Response {
		$response = new \WP_REST_Response( null, 302 );
		$response->header( 'Location', $url );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** In the block editor: the providers, for the form's «Payment» panel (forms/assets/editor.js). */
	public static function editor_data(): void {
		$providers = array();
		foreach ( self::providers() as $value => $label ) {
			$providers[] = array( 'value' => $value, 'label' => $label );
		}
		wp_add_inline_script( 'estrategia-web-forms-editor', 'window.estrategiaWebPayments = ' . wp_json_encode( array( 'providers' => $providers ) ) . ';', 'before' );
	}
}
