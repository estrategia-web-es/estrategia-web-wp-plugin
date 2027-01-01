<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top of the file, and
// this header is long (missing_direct_file_access_protection, an error, 02-11-2026).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Module Name: Payments
 * Description: A form can take a payment: after sending it, the visitor pays on the gateway's page (Stripe) and comes back. Notifications can wait for the payment.
 * Default: off
 * Requires: forms
 * Category: Contact
 *
 * Born with a client site's contribution form (04-12-2026): 1, 3, 5 or 10 €
 * or another amount, with the payer's name in the concept. Stripe first
 * because it has no monthly fee and asks for documents, not money; BBVA's
 * virtual POS (Redsys) will be the second provider.
 *
 *   In a form (Forms → Forms, the form block's «Payment» panel):
 *     the gateway, the amount field (and the «other amount» one), the concept
 *     («Aportación» + the name field), the email field (the receipt), limits.
 *   In a notification: «Send it: When the payment is confirmed», with
 *     {{payment_amount}}, {{payment_concept}}, {{payment_reference}}.
 *   Estrategia Web › Settings › Payments: test/live and Stripe's keys.
 *   Forms › Payments: the list.
 *
 * Where everything lives:
 *   includes/class-rules.php     the pure part: amount, concept, states, Stripe's parameters,
 *                                signature and events (level 1 tests)
 *   includes/class-store.php     the table; the only place a state changes (move())
 *   includes/class-payments.php  the flow: forms' two filters, go, return, webhook, confirm()
 *   includes/class-stripe.php    Stripe's two HTTP calls
 *   includes/class-fake.php      the fake provider, only with ESTRATEGIA_WEB_PAYMENTS_FAKE
 *   includes/class-settings.php  the keys and the mode
 *   includes/class-admin.php     the list
 *   And in forms: Definitions::payment_settings() and «paid» in WHEN,
 *   Notifier::send_event(), the two filters in Rest::handle(), the panel in
 *   assets/editor.js.
 *
 * For other modules and themes:
 *   do_action( 'estrategia_web_payment_paid', $payment )   once per confirmed payment
 *   Store::totals( $form_id )                              paid sum (cents) and count, live mode
 *
 * WHY Default: off: it adds a table and talks to a bank; only a site that
 * charges wants it.
 *
 * HOW TO MAINTAIN
 * - Who and when: whoever adds a provider (Redsys is next) touches Rules (its
 *   pure part and cases), a class for its HTTP, Payments (providers(),
 *   ready(), go(), its notice route), Settings (its keys) and the
 *   README's public names table, in one commit.
 * - Criterion: the server decides the amount and the state; nothing the
 *   browser says about money is believed (Rules' header). A payment knows only
 *   about payments; what was consented stays in the submission.
 * - Edge case, by name: the module off with a form that still has «takes a
 *   payment» on: the form just sends, and its «paid» notifications never go
 *   out. That is why the panel only appears while the module is on.
 * - The trap: Stripe sends its notices to ONE address per endpoint and mode.
 *   A site copied to staging with the same keys would confirm payments in the
 *   wrong database; each copy gets its own test endpoint, and live keys only
 *   on the real site.
 *
 * Personal data: the concept may carry the payer's name (the form decides);
 * no card data ever reaches the site (Stripe's page). Payments are accounting
 * records: they are NOT purged with the submissions. uninstall.php deletes the
 * keys always, and the table only if wp-config.php asks for it.
 */

require_once __DIR__ . '/includes/class-rules.php';
require_once __DIR__ . '/includes/class-store.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-stripe.php';
require_once __DIR__ . '/includes/class-fake.php';
require_once __DIR__ . '/includes/class-payments.php';

// Idempotent on every load: enabling the module does not go through activation.
add_action( 'plugins_loaded', array( Store::class, 'maybe_install' ) );
Settings::boot();
Payments::boot();
Fake::boot();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-admin.php';
	Admin::boot();
}

// Data recipient (consent module's register; nothing happens without it).
add_filter(
	'estrategia_web_data_recipients',
	static function ( $recipients ) {
		$recipients = (array) $recipients;
		if ( ! Payments::ready( 'stripe' ) ) {
			return $recipients;
		}
		$recipients[] = array(
			'id'       => 'stripe',
			'name'     => 'Stripe',
			'purpose'  => __( 'Taking payments', 'estrategiaweb-toolkit' ),
			'location' => __( 'Ireland, United States', 'estrategiaweb-toolkit' ),
			'data'     => __( 'Payment forms', 'estrategiaweb-toolkit' ),
			'domains'  => array( 'stripe.com' ),
		);
		return $recipients;
	}
);
