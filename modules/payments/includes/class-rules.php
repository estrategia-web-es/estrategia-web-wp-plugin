<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The PURE part of the payments module: it calls no WordPress, so it is
 * tested at level 1 with the machine's PHP (tests/pure.test.mjs).
 *
 *   amount()        what the visitor chose → integer cents, or the reason it is refused
 *   concept()       prefix + the concept field → the line the bank shows
 *   can_move()      the state machine: pending → paid | failed | cancelled; paid is final
 *   format_amount() cents → «5,00 €», for the notifications
 *   stripe_*()      the Checkout session's parameters, the webhook's signature, what an event means
 *   amount_problem() which error, under which field; payment_row() the row a submission creates;
 *   landing()       the message back on the form's page; paid_markers() the «paid» notification's values
 *
 * WHY THE FLOW'S DECISIONS ARE HERE TOO (05-12-2026): the expensive-test
 * budget (tests/test-budget.test.mjs, «OVER THE BUDGET…») is not raised.
 * Payments.php only asks WordPress, calls these and writes; what only exists
 * with WordPress (the filters, the redirects, the guarded UPDATE, the admin
 * list) is checked by the workbench tests/flow-playground.mjs, by hand,
 * before a pull request.
 *
 * How to maintain:
 * - Who and when: whoever adds a provider adds its pure part here (its
 *   parameters, its signature, its events) with its cases in tests/php/pure.php,
 *   in the same commit; the HTTP stays in its own class.
 * - Criterion: the server decides the amount and the state. Nothing the
 *   browser sends (an amount, a «paid» on the way back) is believed: the
 *   amount is recomputed here from the definition and the values, and a
 *   payment becomes paid only from the provider (its signed notice, or the
 *   session read with the secret key).
 * - Edge case, by name: «Otra cantidad» chosen and the other field EMPTY is
 *   «missing», not 0 €; «Otra cantidad» chosen and «20» typed is 2000 cents.
 *   An option that carries its own number («5 €») wins over the other field
 *   even if the visitor typed something there before changing their mind.
 * - The trap: Stripe's amounts are in the currency's SMALLEST unit, and not
 *   every currency has cents (JPY has none). CURRENCIES only lists currencies
 *   with two decimals; one without them is refused, never charged ×100.
 */
final class Rules {

	/** Currencies with two decimals that a form may charge in (ISO 4217). PEN: the Peruvian sol (presupuesto de España Coopera). */
	public const CURRENCIES = array( 'EUR', 'USD', 'GBP', 'PEN' );

	public const STATES = array( 'pending', 'paid', 'failed', 'cancelled' );

	/** How old a Stripe webhook signature may be, in seconds (Stripe's own default tolerance). */
	public const STRIPE_TOLERANCE = 300;

	/**
	 * The amount in cents from what the visitor chose.
	 *
	 * @param string $choice The amount field's value: «5 €», «10», «Otra cantidad»…
	 * @param string $other  The «other amount» field's value, read only if $choice has no number.
	 * @return array{cents: int|null, error: string|null} error: missing | invalid | below | above.
	 */
	public static function amount( string $choice, string $other, float $min, float $max ): array {
		$number = self::number( $choice );
		if ( null === $number ) {
			if ( '' === trim( $other ) ) {
				return array( 'cents' => null, 'error' => 'missing' );
			}
			$number = self::number( $other );
			if ( null === $number || ! preg_match( '/^\s*\d+(?:[.,]\d{1,2})?\s*(?:€|eur|euros?)?\s*$/iu', $other ) ) {
				return array( 'cents' => null, 'error' => 'invalid' );
			}
		}
		$cents = (int) round( $number * 100 );
		if ( $cents <= 0 ) {
			return array( 'cents' => null, 'error' => 'invalid' );
		}
		if ( $cents < (int) round( $min * 100 ) ) {
			return array( 'cents' => null, 'error' => 'below' );
		}
		if ( $max > 0 && $cents > (int) round( $max * 100 ) ) {
			return array( 'cents' => null, 'error' => 'above' );
		}
		return array( 'cents' => $cents, 'error' => null );
	}

	/** The first number in a text: «5 €» → 5, «2,50» → 2.5, «Otra cantidad» → null. No thousands separators. */
	public static function number( string $text ): ?float {
		if ( ! preg_match( '/\d+(?:[.,]\d{1,2})?/', $text, $m ) ) {
			return null;
		}
		return (float) str_replace( ',', '.', $m[0] );
	}

	/** «Aportación» + «Ana Pérez» → «Aportación Ana Pérez». One line, at most 200 characters; never empty. */
	public static function concept( string $prefix, string $value, string $fallback ): string {
		$line = trim( (string) preg_replace( '/\s+/u', ' ', trim( $prefix ) . ' ' . trim( $value ) ) );
		if ( '' === $line ) {
			$line = trim( $fallback );
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 200 ) : substr( $line, 0, 200 );
	}

	/**
	 * Whether a payment may go from one state to another. PAID IS FINAL: a
	 * late «failed» or «expired» must never undo a payment the bank confirmed
	 * (the weak spot read in Lolo Pamanes's gateway, docs/payment-gateway.md in
	 * España Coopera). The other way round is allowed: a payment marked failed
	 * or cancelled that the bank later confirms becomes paid, because the
	 * money arrived.
	 */
	public static function can_move( string $from, string $to ): bool {
		if ( ! in_array( $from, self::STATES, true ) || ! in_array( $to, self::STATES, true ) || $from === $to ) {
			return false;
		}
		if ( 'paid' === $from ) {
			return false;
		}
		if ( 'paid' === $to ) {
			return true;
		}
		return 'pending' === $from;
	}

	/** 500, EUR → «5,00 €»; 500, USD → «5.00 USD». For the notifications, not for the bank. */
	public static function format_amount( int $cents, string $currency ): string {
		$value = number_format( $cents / 100, 2, ',', '.' );
		return 'EUR' === $currency ? $value . ' €' : $value . ' ' . $currency;
	}

	/**
	 * The parameters of a Stripe Checkout session (POST /v1/checkout/sessions),
	 * as a nested array: http_build_query() turns it into Stripe's
	 * «line_items[0][price_data][currency]» form encoding.
	 *
	 * @param array{token: string, amount: int, currency: string, concept: string, form_id: string, site: string} $payment
	 * @param string $email An address to fill in on the payment page (the receipt goes there), or ''.
	 */
	public static function stripe_session( array $payment, string $success_url, string $cancel_url, string $email ): array {
		$params = array(
			'mode'                => 'payment',
			'client_reference_id' => $payment['token'],
			'success_url'         => $success_url,
			'cancel_url'          => $cancel_url,
			'line_items'          => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => strtolower( $payment['currency'] ),
						'unit_amount'  => $payment['amount'],
						'product_data' => array( 'name' => $payment['concept'] ),
					),
				),
			),
			'payment_intent_data' => array(
				'description' => $payment['concept'],
				'metadata'    => array( 'payment' => $payment['token'] ),
			),
			'metadata'            => array(
				'payment' => $payment['token'],
				'form'    => $payment['form_id'],
				'site'    => $payment['site'],
			),
			'locale'              => 'auto',
		);
		if ( '' !== $email ) {
			$params['customer_email']                       = $email;
			$params['payment_intent_data']['receipt_email'] = $email;
		}
		return $params;
	}

	/**
	 * Whether a Stripe webhook really comes from Stripe: the «Stripe-Signature»
	 * header is «t=<time>,v1=<hmac>[,v1=…]», the HMAC-SHA256 of «<time>.<raw
	 * body>» with the endpoint's secret (whsec_…, used whole as the key). Any
	 * v1 may match (Stripe sends two while a secret is being rolled), and the
	 * time must be within the tolerance, against replays.
	 */
	public static function stripe_signature_ok( string $payload, string $header, string $secret, int $now, int $tolerance = self::STRIPE_TOLERANCE ): bool {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$time       = null;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] && ctype_digit( $pair[1] ) ) {
				$time = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}
		if ( null === $time || ! $signatures || abs( $now - $time ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What a Stripe event means for a payment of ours.
	 *
	 * @return array{token: string, outcome: string|null, reference: string, live: bool}
	 *         outcome: paid | failed | cancelled, or null for an event that changes nothing
	 *         (a session completed but still unpaid waits for its async_payment_* event).
	 */
	public static function stripe_event( array $event ): array {
		$object  = (array) ( $event['data']['object'] ?? array() );
		$token   = (string) ( $object['client_reference_id'] ?? $object['metadata']['payment'] ?? '' );
		$outcome = null;
		switch ( (string) ( $event['type'] ?? '' ) ) {
			case 'checkout.session.completed':
				$outcome = 'paid' === ( $object['payment_status'] ?? '' ) ? 'paid' : null;
				break;
			case 'checkout.session.async_payment_succeeded':
				$outcome = 'paid';
				break;
			case 'checkout.session.async_payment_failed':
				$outcome = 'failed';
				break;
			case 'checkout.session.expired':
				$outcome = 'cancelled';
				break;
		}
		return array(
			'token'     => $token,
			'outcome'   => $outcome,
			'reference' => (string) ( $object['payment_intent'] ?? $object['id'] ?? '' ),
			'live'      => ! empty( $event['livemode'] ),
		);
	}

	/**
	 * What a Checkout session read with the secret key says (on the way back
	 * from the payment page): paid, or nothing yet.
	 *
	 * @return array{outcome: string|null, reference: string}
	 */
	public static function stripe_session_outcome( array $session ): array {
		return array(
			'outcome'   => 'paid' === ( $session['payment_status'] ?? '' ) ? 'paid' : ( 'expired' === ( $session['status'] ?? '' ) ? 'cancelled' : null ),
			'reference' => (string) ( $session['payment_intent'] ?? $session['id'] ?? '' ),
		);
	}

	/**
	 * What is wrong with the amount of a submission, and UNDER WHICH FIELD it
	 * is said; null if nothing. Payments::errors() only puts the words to the code.
	 *
	 * @param array $p     The form's payment settings (Definitions::payment_settings()).
	 * @param bool  $ready Whether its provider can take a payment now (Payments::ready()).
	 * @return array{field: string, code: string, limit: int}|null code: unavailable | choose | write | invalid | below | above;
	 *                                                              limit: the minimum or maximum in cents, for below and above.
	 */
	public static function amount_problem( array $p, array $values, bool $ready ): ?array {
		$amount_field = (string) ( $p['amount_field'] ?? '' );
		$other_field  = '' !== (string) ( $p['other_field'] ?? '' ) ? (string) $p['other_field'] : $amount_field;
		if ( '' === $amount_field || ! $ready || ! in_array( (string) ( $p['currency'] ?? '' ), self::CURRENCIES, true ) ) {
			return array( 'field' => '' !== $amount_field ? $amount_field : '_form', 'code' => 'unavailable', 'limit' => 0 );
		}
		$choice = (string) ( $values[ $amount_field ] ?? '' );
		$amount = self::amount( $choice, (string) ( $values[ $p['other_field'] ?? '' ] ?? '' ), (float) ( $p['min'] ?? 1 ), (float) ( $p['max'] ?? 0 ) );
		switch ( $amount['error'] ) {
			case null:
				return null;
			case 'missing':
				// An option without a number («Otra cantidad») was chosen: what is missing is the other field.
				return null === self::number( $choice ) && '' !== $choice
					? array( 'field' => $other_field, 'code' => 'write', 'limit' => 0 )
					: array( 'field' => $amount_field, 'code' => 'choose', 'limit' => 0 );
			case 'below':
				return array( 'field' => $other_field, 'code' => 'below', 'limit' => (int) round( (float) $p['min'] * 100 ) );
			case 'above':
				return array( 'field' => $other_field, 'code' => 'above', 'limit' => (int) round( (float) $p['max'] * 100 ) );
			default:
				return array( 'field' => $other_field, 'code' => 'invalid', 'limit' => 0 );
		}
	}

	/**
	 * The row of a new payment, the amount recomputed from the values (never
	 * carried over from the check before); null if the amount is not valid.
	 *
	 * @param array  $origin title, form_id, lang (of the definition), submission_id, page_url.
	 * @param string $mode   The site's mode (test | live). The fake provider is always «test».
	 */
	public static function payment_row( array $p, array $values, array $origin, string $mode ): ?array {
		$amount = self::amount(
			(string) ( $values[ $p['amount_field'] ?? '' ] ?? '' ),
			(string) ( $values[ $p['other_field'] ?? '' ] ?? '' ),
			(float) ( $p['min'] ?? 1 ),
			(float) ( $p['max'] ?? 0 )
		);
		if ( null === $amount['cents'] ) {
			return null;
		}
		return array(
			'provider'      => (string) $p['provider'],
			'mode'          => 'fake' === $p['provider'] ? 'test' : $mode,
			'amount'        => (int) $amount['cents'],
			'currency'      => (string) $p['currency'],
			'concept'       => self::concept( (string) ( $p['concept_prefix'] ?? '' ), (string) ( $values[ $p['concept_field'] ?? '' ] ?? '' ), (string) ( $origin['title'] ?? '' ) ),
			'form_id'       => (string) ( $origin['form_id'] ?? '' ),
			'submission_id' => (int) ( $origin['submission_id'] ?? 0 ),
			'page_url'      => (string) ( $origin['page_url'] ?? '' ),
			'lang'          => (string) ( $origin['lang'] ?? '' ),
		);
	}

	/**
	 * Where the visitor lands back on the form's page: forms' result code,
	 * which message, and whether what they typed is filled in again (only when
	 * it was not paid, so they can try again without retyping).
	 *
	 * @param string $way ok | cancel | unavailable | '' (the «go» address used again after the end).
	 * @return array{result: string, message: string, refill: bool} message: paid | confirming | unavailable | not_completed.
	 */
	public static function landing( string $state, string $way ): array {
		if ( 'paid' === $state ) {
			return array( 'result' => 'ok', 'message' => 'paid', 'refill' => false );
		}
		if ( 'ok' === $way && 'pending' === $state ) {
			return array( 'result' => 'ok', 'message' => 'confirming', 'refill' => false );
		}
		return array(
			'result'  => 'payment_' . ( '' !== $way ? $way : $state ),
			'message' => 'unavailable' === $way ? 'unavailable' : 'not_completed',
			'refill'  => true,
		);
	}

	/** The values of the payment markers in the «paid» notifications (forms' Markers::PAYMENT_*). */
	public static function paid_markers( array $payment ): array {
		return array(
			'payment_amount'    => self::format_amount( (int) $payment['amount'], (string) $payment['currency'] ),
			'payment_concept'   => (string) $payment['concept'],
			'payment_reference' => (string) $payment['reference'],
		);
	}
}
