<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The payments settings: option estrategia_web_payments, edited in
 * «Estrategia Web › Settings › Payments» (a tab of the Settings page's
 * registry, includes/admin/class-settings-page.php).
 *
 *   mode                 test | live: which of the two key pairs is used for NEW payments.
 *                        A payment keeps the mode it was created in (Store), so its notices
 *                        are checked with the right secret after switching.
 *   stripe_test_secret   sk_test_… / rk_test_…  Stripe → Developers → API keys, test mode
 *   stripe_test_webhook  whsec_…               the signing secret of the test webhook
 *   stripe_live_secret   sk_live_… / rk_live_…
 *   stripe_live_webhook  whsec_…
 *
 * The publishable key (pk_…) is not asked for: Checkout is Stripe's own page,
 * reached by redirection, so the browser never talks to Stripe from our site.
 *
 * Why the keys are in a settings screen and not in wp-config.php (David,
 * 04-12-2026): every payment plugin works that way, and whoever runs a site
 * expects to paste them there and to flip test/live without touching files.
 * They are secrets all the same: not in REST, never printed back (the field
 * shows only the last characters), deleted on uninstall. Where they live
 * outside the site: 1Password, vault «Estrategia Web», «<site> - Stripe».
 *
 * How to maintain:
 * - Who and when: whoever adds a provider adds its keys here (DEFAULTS,
 *   sanitize(), render_section()) in the same commit, with the same
 *   «empty keeps it» rule.
 * - Edge case, by name: saving the tab with a key field EMPTY keeps the
 *   stored key; «Forget» is the only way to remove it. Switching to live
 *   without a live secret is refused with a message, and the mode stays.
 * - The trap: a key of the other mode pasted in the wrong box (sk_live_ in the
 *   test one) would charge real cards from «test». sanitize() checks the
 *   prefix and refuses it.
 */

use EstrategiaWeb\Admin\Admin_UI;
use EstrategiaWeb\Admin\Settings_Page;

final class Settings {

	public const OPTION = 'estrategia_web_payments';

	public const DEFAULTS = array(
		'mode'                => 'test',
		'stripe_test_secret'  => '',
		'stripe_test_webhook' => '',
		'stripe_live_secret'  => '',
		'stripe_live_webhook' => '',
	);

	/** Key → the prefixes it must start with. */
	private const PREFIXES = array(
		'stripe_test_secret'  => array( 'sk_test_', 'rk_test_' ),
		'stripe_test_webhook' => array( 'whsec_' ),
		'stripe_live_secret'  => array( 'sk_live_', 'rk_live_' ),
		'stripe_live_webhook' => array( 'whsec_' ),
	);

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( Settings_Page::HOOK, array( self::class, 'register_section' ) );
	}

	public static function register(): void {
		register_setting(
			Settings_Page::group( 'payments' ),
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::DEFAULTS,
				'show_in_rest'      => false, // It holds the keys.
			)
		);
	}

	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::DEFAULTS, array_intersect_key( is_array( $saved ) ? $saved : array(), self::DEFAULTS ) );
	}

	/** The mode new payments are created in. */
	public static function mode(): string {
		return 'live' === self::get()['mode'] ? 'live' : 'test';
	}

	/** Stripe's secret key for a mode, or ''. */
	public static function stripe_secret( string $mode ): string {
		return (string) self::get()[ 'live' === $mode ? 'stripe_live_secret' : 'stripe_test_secret' ];
	}

	/** Stripe's webhook signing secret for a mode, or ''. */
	public static function stripe_webhook( string $mode ): string {
		return (string) self::get()[ 'live' === $mode ? 'stripe_live_webhook' : 'stripe_test_webhook' ];
	}

	/**
	 * Merges with what is stored: options.php posts null for a missing key
	 * (header of class-settings-page.php), and an empty key field means «keep».
	 *
	 * @param mixed $value What options.php posts.
	 */
	public static function sanitize( $value ): array {
		$stored = self::get();
		if ( ! is_array( $value ) ) {
			return $stored;
		}
		$out = $stored;
		foreach ( self::PREFIXES as $key => $prefixes ) {
			if ( ! empty( $value[ 'forget_' . $key ] ) ) {
				$out[ $key ] = '';
				continue;
			}
			$new = isset( $value[ $key ] ) ? trim( sanitize_text_field( (string) $value[ $key ] ) ) : '';
			if ( '' === $new ) {
				continue;
			}
			$ok = false;
			foreach ( $prefixes as $prefix ) {
				$ok = $ok || str_starts_with( $new, $prefix );
			}
			if ( ! $ok ) {
				/* translators: 1: the beginning a key must have, such as sk_test_. */
				add_settings_error( self::OPTION, $key, sprintf( __( 'A key that does not start with %s was not saved: check that it is the right key and the right mode.', 'estrategiaweb-toolkit' ), implode( ' / ', $prefixes ) ) );
				continue;
			}
			$out[ $key ] = $new;
		}
		if ( isset( $value['mode'] ) ) {
			$mode = 'live' === $value['mode'] ? 'live' : 'test';
			if ( 'live' === $mode && ( '' === $out['stripe_live_secret'] || '' === $out['stripe_live_webhook'] ) ) {
				add_settings_error( self::OPTION, 'mode', __( 'Live mode needs the live secret key and the live webhook secret. The mode was not changed.', 'estrategiaweb-toolkit' ) );
			} else {
				$out['mode'] = $mode;
			}
		}
		return $out;
	}

	/** The address Stripe must send its notices to. */
	public static function webhook_url(): string {
		return rest_url( Payments::NS . '/payments/stripe' );
	}

	/** On Settings_Page::HOOK: the Payments tab. */
	public static function register_section(): void {
		Settings_Page::add_tab( 'payments', __( 'Payments', 'estrategiaweb-toolkit' ), 60 );
		Settings_Page::add_section(
			'payments',
			array(
				'id'      => 'payments',
				'options' => array( self::OPTION ),
				'render'  => array( self::class, 'render_section' ),
			)
		);
	}

	public static function render_section(): void {
		$s    = self::get();
		$name = static fn( string $key ): string => self::OPTION . '[' . $key . ']';
		$key  = static function ( string $key, string $label, string $placeholder, string $help ) use ( $s, $name ): void {
			$id = 'ew-payments-' . str_replace( '_', '-', $key );
			?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
				<td>
					<input type="password" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name( $key ) ); ?>" value="" autocomplete="off" placeholder="<?php echo esc_attr( '' !== $s[ $key ] ? '…' . substr( $s[ $key ], -6 ) : $placeholder ); ?>">
					<p class="description"><?php echo esc_html( '' !== $s[ $key ] ? __( 'Saved. Leave it empty to keep it.', 'estrategiaweb-toolkit' ) : $help ); ?></p>
					<?php if ( '' !== $s[ $key ] ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( $name( 'forget_' . $key ) ); ?>" value="1"> <?php esc_html_e( 'Forget it', 'estrategiaweb-toolkit' ); ?></label>
					<?php endif; ?>
				</td>
			</tr>
			<?php
		};
		Admin_UI::box_open( __( 'Mode', 'estrategiaweb-toolkit' ), 'ew-box-payments-mode' );
		?>
		<p><?php esc_html_e( 'In test mode no card is charged: Stripe accepts its test cards (4242 4242 4242 4242, any future date and CVC). A payment keeps the mode it was made in.', 'estrategiaweb-toolkit' ); ?></p>
		<fieldset>
			<label><input type="radio" name="<?php echo esc_attr( $name( 'mode' ) ); ?>" value="test" <?php checked( 'live' !== $s['mode'] ); ?>> <?php esc_html_e( 'Test', 'estrategiaweb-toolkit' ); ?></label><br>
			<label><input type="radio" name="<?php echo esc_attr( $name( 'mode' ) ); ?>" value="live" <?php checked( 'live' === $s['mode'] ); ?>> <strong><?php esc_html_e( 'Live: real charges', 'estrategiaweb-toolkit' ); ?></strong></label>
		</fieldset>
		<?php
		Admin_UI::box_close();
		Admin_UI::box_open( __( 'Stripe', 'estrategiaweb-toolkit' ), 'ew-box-payments-stripe' );
		?>
		<p>
			<?php esc_html_e( 'Stripe → Developers → Webhooks → Add endpoint, with this address and the events checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed and checkout.session.expired. Its signing secret (whsec_…) goes below. One endpoint in test mode and another in live mode.', 'estrategiaweb-toolkit' ); ?>
		</p>
		<p><input type="text" class="large-text code" readonly value="<?php echo esc_attr( self::webhook_url() ); ?>"></p>
		<table class="form-table" role="presentation">
			<?php
			$key( 'stripe_test_secret', __( 'Test secret key', 'estrategiaweb-toolkit' ), 'sk_test_…', __( 'Stripe → Developers → API keys, with «Test mode» on.', 'estrategiaweb-toolkit' ) );
			$key( 'stripe_test_webhook', __( 'Test webhook secret', 'estrategiaweb-toolkit' ), 'whsec_…', __( 'The signing secret of the test endpoint.', 'estrategiaweb-toolkit' ) );
			$key( 'stripe_live_secret', __( 'Live secret key', 'estrategiaweb-toolkit' ), 'sk_live_…', __( 'Stripe → Developers → API keys, with «Test mode» off.', 'estrategiaweb-toolkit' ) );
			$key( 'stripe_live_webhook', __( 'Live webhook secret', 'estrategiaweb-toolkit' ), 'whsec_…', __( 'The signing secret of the live endpoint.', 'estrategiaweb-toolkit' ) );
			?>
		</table>
		<?php
		Admin_UI::box_close();
	}
}
