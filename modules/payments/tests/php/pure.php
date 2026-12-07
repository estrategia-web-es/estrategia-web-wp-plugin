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

// The flow's decisions (05-12-2026: they left the level 2 flow test, see tests/flow-playground.mjs).
$form    = array(
	'enabled'        => true,
	'provider'       => 'stripe',
	'amount_field'   => 'importe',
	'other_field'    => 'otra_cantidad',
	'concept_prefix' => 'Aportación',
	'concept_field'  => 'nombre',
	'currency'       => 'EUR',
	'min'            => 1,
	'max'            => 500,
);
$problem = static fn( array $values, bool $ready = true, array $change = array() ) => Rules::amount_problem( $change + $form, $values, $ready );
$origin  = array( 'title' => 'Aportación', 'form_id' => 'aportacion', 'lang' => 'es', 'submission_id' => 7, 'page_url' => 'https://x.test/aportar/' );
$flow    = array(
	'problem' => array(
		'fine'          => $problem( array( 'importe' => 'Otra cantidad', 'otra_cantidad' => '20,50' ) ),
		'other_empty'   => $problem( array( 'importe' => 'Otra cantidad', 'otra_cantidad' => '' ) ),
		'nothing'       => $problem( array( 'importe' => '', 'otra_cantidad' => '' ) ),
		'text'          => $problem( array( 'importe' => 'Otra cantidad', 'otra_cantidad' => 'veinte' ) ),
		'over'          => $problem( array( 'importe' => 'Otra cantidad', 'otra_cantidad' => '501' ) ),
		'under'         => $problem( array( 'importe' => 'Otra cantidad', 'otra_cantidad' => '0,50' ) ),
		'not_ready'     => $problem( array( 'importe' => '5 €' ), false ),
		'bad_currency'  => $problem( array( 'importe' => '5 €' ), true, array( 'currency' => 'JPY' ) ),
		'no_field'      => $problem( array( 'importe' => '5 €' ), true, array( 'amount_field' => '' ) ),
		'no_other'      => $problem( array( 'importe' => 'Otra cantidad' ), true, array( 'other_field' => '' ) ),
	),
	'row'     => array(
		'other'   => Rules::payment_row( $form, array( 'importe' => 'Otra cantidad', 'otra_cantidad' => '20,50', 'nombre' => ' Ana  Pérez ' ), $origin, 'live' ),
		'option'  => Rules::payment_row( $form, array( 'importe' => '5 €', 'otra_cantidad' => '400', 'nombre' => '' ), $origin, 'test' ),
		'fake'    => Rules::payment_row( array( 'provider' => 'fake' ) + $form, array( 'importe' => '5 €' ), $origin, 'live' ),
		'invalid' => Rules::payment_row( $form, array( 'importe' => 'Otra cantidad', 'otra_cantidad' => '501' ), $origin, 'live' ),
	),
	'landing' => array(
		'paid'            => Rules::landing( 'paid', 'ok' ),
		'paid_cancel'     => Rules::landing( 'paid', 'cancel' ),
		'pending_ok'      => Rules::landing( 'pending', 'ok' ),
		'cancelled'       => Rules::landing( 'cancelled', 'cancel' ),
		'unavailable'     => Rules::landing( 'pending', 'unavailable' ),
		'go_again_failed' => Rules::landing( 'failed', '' ),
	),
	'markers' => Rules::paid_markers( array( 'amount' => 2050, 'currency' => 'EUR', 'concept' => 'Aportación Ana Pérez', 'reference' => 'pi_1' ) ),
);

echo json_encode(
	array(
		'flow'    => $flow,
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
