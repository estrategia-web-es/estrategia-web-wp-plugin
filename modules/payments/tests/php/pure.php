<?php
/**
 * Called by modules/payments/tests/pure.test.mjs with the machine's PHP (no
 * WordPress). Runs includes/class-rules.php and writes the results as JSON;
 * the assertions are in the .mjs.
 *
 * How to maintain: a new case is a new key here and its assert there. A new
 * provider brings its own block (its parameters, its signature, its events),
 * built from a REAL answer of its test environment when there is one.
 */

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__, 2 ) . '/includes/class-rules.php';

use EstrategiaWeb\Payments\Rules;

$amount = static fn( string $choice, string $other = '', float $min = 1, float $max = 10000 ) => Rules::amount( $choice, $other, $min, $max );

// Stripe's signature, built here as Stripe builds it (t.payload with the whole whsec_ as the key).
$secret  = 'whsec_test_123';
$payload = '{"id":"evt_1","type":"checkout.session.completed"}';
$now     = 1790000000;
$sign    = static fn( string $body, int $t, string $key ) => 't=' . $t . ',v1=' . hash_hmac( 'sha256', $t . '.' . $body, $key );

$session = static fn( string $type, array $object, bool $live = false ) => array(
	'type'     => $type,
	'livemode' => $live,
	'data'     => array( 'object' => $object ),
);

$params = Rules::stripe_session(
	array(
		'token'    => str_repeat( 'a', 32 ),
		'amount'   => 500,
		'currency' => 'EUR',
		'concept'  => 'Aportación Ana Pérez',
		'form_id'  => 'aportacion',
		'site'     => 'espanacoopera.com',
	),
	'https://x.test/wp-json/estrategia-web/v1/payments/return?p=a&r=ok&session_id={CHECKOUT_SESSION_ID}',
	'https://x.test/wp-json/estrategia-web/v1/payments/return?p=a&r=cancel',
	'ana@x.test'
);
$no_email = Rules::stripe_session(
	array( 'token' => 't', 'amount' => 100, 'currency' => 'PEN', 'concept' => 'C', 'form_id' => 'f', 'site' => 's' ),
	'ok',
	'cancel',
	''
);

$states = array();
foreach ( Rules::STATES as $from ) {
	foreach ( Rules::STATES as $to ) {
		$states[ $from . '>' . $to ] = Rules::can_move( $from, $to );
	}
}

echo json_encode(
	array(
		'amount'  => array(
			'option'          => $amount( '5 €' ),
			'option_decimals' => $amount( '2,50 €' ),
			'option_wins'     => $amount( '10 €', '3' ),
			'other'           => $amount( 'Otra cantidad', '20' ),
			'other_decimals'  => $amount( 'Otra cantidad', '20,5' ),
			'other_euro'      => $amount( 'Otra cantidad', '20 €' ),
			'other_empty'     => $amount( 'Otra cantidad', '' ),
			'nothing'         => $amount( '', '' ),
			'other_text'      => $amount( 'Otra cantidad', 'veinte' ),
			'other_negative'  => $amount( 'Otra cantidad', '-5' ),
			'other_thousands' => $amount( 'Otra cantidad', '1.000' ),
			'zero'            => $amount( 'Otra cantidad', '0' ),
			'below'           => $amount( 'Otra cantidad', '0,50' ),
			'above'           => $amount( 'Otra cantidad', '10001' ),
			'at_max'          => $amount( 'Otra cantidad', '10000' ),
			'no_max'          => $amount( 'Otra cantidad', '99999', 1, 0 ),
		),
		'concept' => array(
			'both'     => Rules::concept( 'Aportación', '  Ana   Pérez ', 'Form' ),
			'no_name'  => Rules::concept( 'Aportación', '', 'Form' ),
			'none'     => Rules::concept( '', '', 'Aportación a la campaña' ),
			'one_line' => Rules::concept( 'A', "Ana\nBcc: x", 'F' ),
			'long'     => mb_strlen( Rules::concept( 'A', str_repeat( 'ñ', 300 ), 'F' ) ),
		),
		'states'  => $states,
		'format'  => array(
			'eur'      => Rules::format_amount( 500, 'EUR' ),
			'thousand' => Rules::format_amount( 1234567, 'EUR' ),
			'pen'      => Rules::format_amount( 2050, 'PEN' ),
		),
		'session' => array(
			'params'   => $params,
			'encoded'  => http_build_query( $params, '', '&' ),
			'no_email' => $no_email,
		),
		'signature' => array(
			'good'          => Rules::stripe_signature_ok( $payload, $sign( $payload, $now, $secret ), $secret, $now ),
			'second_v1'     => Rules::stripe_signature_ok( $payload, $sign( $payload, $now, 'whsec_old' ) . ',v1=' . hash_hmac( 'sha256', $now . '.' . $payload, $secret ), $secret, $now ),
			'other_secret'  => Rules::stripe_signature_ok( $payload, $sign( $payload, $now, 'whsec_other' ), $secret, $now ),
			'body_changed'  => Rules::stripe_signature_ok( str_replace( 'completed', 'expired', $payload ), $sign( $payload, $now, $secret ), $secret, $now ),
			'too_old'       => Rules::stripe_signature_ok( $payload, $sign( $payload, $now - 301, $secret ), $secret, $now ),
			'just_in_time'  => Rules::stripe_signature_ok( $payload, $sign( $payload, $now - 300, $secret ), $secret, $now ),
			'no_secret'     => Rules::stripe_signature_ok( $payload, $sign( $payload, $now, '' ), '', $now ),
			'no_header'     => Rules::stripe_signature_ok( $payload, '', $secret, $now ),
			'only_v0'       => Rules::stripe_signature_ok( $payload, 't=' . $now . ',v0=' . hash_hmac( 'sha256', $now . '.' . $payload, $secret ), $secret, $now ),
		),
		'event'   => array(
			'completed_paid'   => Rules::stripe_event( $session( 'checkout.session.completed', array( 'id' => 'cs_test_1', 'client_reference_id' => 'tok', 'payment_status' => 'paid', 'payment_intent' => 'pi_1' ) ) ),
			'completed_unpaid' => Rules::stripe_event( $session( 'checkout.session.completed', array( 'id' => 'cs_test_1', 'client_reference_id' => 'tok', 'payment_status' => 'unpaid' ) ) ),
			'async_ok'         => Rules::stripe_event( $session( 'checkout.session.async_payment_succeeded', array( 'id' => 'cs_live_1', 'client_reference_id' => 'tok', 'payment_intent' => 'pi_2' ), true ) ),
			'async_failed'     => Rules::stripe_event( $session( 'checkout.session.async_payment_failed', array( 'id' => 'cs_test_1', 'client_reference_id' => 'tok' ) ) ),
			'expired'          => Rules::stripe_event( $session( 'checkout.session.expired', array( 'id' => 'cs_test_1', 'metadata' => array( 'payment' => 'tok2' ) ) ) ),
			'other'            => Rules::stripe_event( $session( 'charge.refunded', array( 'id' => 'ch_1' ) ) ),
		),
		'read'    => array(
			'paid'    => Rules::stripe_session_outcome( array( 'id' => 'cs_test_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_9' ) ),
			'open'    => Rules::stripe_session_outcome( array( 'id' => 'cs_test_1', 'status' => 'open', 'payment_status' => 'unpaid' ) ),
			'expired' => Rules::stripe_session_outcome( array( 'id' => 'cs_test_1', 'status' => 'expired', 'payment_status' => 'unpaid' ) ),
		),
	),
	JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
