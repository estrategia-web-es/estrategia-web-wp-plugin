<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Stripe, the HTTP part: two calls to its API with wp_remote_*(), no SDK.
 *
 *   start()    POST /v1/checkout/sessions → the address of Stripe's payment page
 *   session()  GET  /v1/checkout/sessions/<id> → what Stripe says about it, read with the secret key
 *
 * What is sent and what an answer means is pure and tested (Rules::stripe_*).
 *
 * Why no SDK (stripe/stripe-php): the plugin is published on WordPress.org
 * with no Composer dependencies, and Checkout needs two calls; a 2 MB library
 * for two calls is maintenance (its versions, its PHP floor) without return.
 *
 * Why Checkout (Stripe's page) and not Elements (the card form on our page):
 * the card never touches the site, so the site's PCI duty is the minimum
 * (SAQ A), and Stripe's page already brings Apple Pay, Google Pay, the 3-D
 * Secure step and the receipt.
 *
 * How to maintain:
 * - The API version is NOT pinned: the account's default is used. Only fields
 *   that have not changed in years are sent and read (line_items with
 *   price_data, client_reference_id, payment_status, payment_intent). If one
 *   ever changes, pin it with a «Stripe-Version» header in call(), tried first
 *   on the test account.
 * - The trap: Stripe answers errors as JSON with HTTP 4xx, and wp_remote_*
 *   does NOT turn those into WP_Error: the code is checked here, and the
 *   message Stripe gives (error.message) is what goes to the payment's log.
 */
final class Stripe {

	public const API = 'https://api.stripe.com/v1/';

	/**
	 * Creates the Checkout session of a payment.
	 *
	 * @return array{url: string, id: string}|\WP_Error
	 */
	public static function start( array $payment, string $success_url, string $cancel_url, string $email ) {
		$params = Rules::stripe_session(
			array(
				'token'    => (string) $payment['token'],
				'amount'   => (int) $payment['amount'],
				'currency' => (string) $payment['currency'],
				'concept'  => (string) $payment['concept'],
				'form_id'  => (string) $payment['form_id'],
				'site'     => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			),
			$success_url,
			$cancel_url,
			$email
		);
		$answer = self::call( 'POST', 'checkout/sessions', (string) $payment['mode'], $params );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( empty( $answer['url'] ) || empty( $answer['id'] ) ) {
			return new \WP_Error( 'stripe_no_url', 'Stripe did not return a payment page.' );
		}
		return array(
			'url' => (string) $answer['url'],
			'id'  => (string) $answer['id'],
		);
	}

	/**
	 * Reads a Checkout session with the secret key of the payment's mode.
	 *
	 * @return array|\WP_Error
	 */
	public static function session( string $id, string $mode ) {
		if ( ! preg_match( '/^cs_(test|live)_[A-Za-z0-9]+$/', $id ) ) {
			return new \WP_Error( 'stripe_bad_session', 'Not a Checkout session id.' );
		}
		return self::call( 'GET', 'checkout/sessions/' . $id, $mode );
	}

	/**
	 * @return array|\WP_Error The decoded answer.
	 */
	private static function call( string $method, string $path, string $mode, array $params = array() ) {
		$secret = Settings::stripe_secret( $mode );
		if ( '' === $secret ) {
			return new \WP_Error( 'stripe_no_key', 'There is no Stripe secret key for ' . $mode . ' mode.' );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret,
			),
		);
		if ( 'POST' === $method ) {
			$args['body'] = http_build_query( $params, '', '&' );
		}
		$response = wp_remote_request( self::API . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code   = (int) wp_remote_retrieve_response_code( $response );
		$answer = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $answer ) ) {
			$message = is_array( $answer ) && isset( $answer['error']['message'] ) ? (string) $answer['error']['message'] : 'HTTP ' . $code;
			return new \WP_Error( 'stripe_http', $message );
		}
		return $answer;
	}
}
