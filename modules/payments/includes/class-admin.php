<?php
// Before the header on purpose: Plugin Check only looks for the ABSPATH guard near the top (see module.php).
namespace EstrategiaWeb\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * «Forms › Payments»: the list of payments, newest first, with a filter by
 * state. Read only: a payment is changed by the bank, not by hand.
 *
 * Under Forms because a payment is always asked for by a form; the module
 * requires forms (module.php), so the menu is always there.
 *
 * How to maintain:
 * - A new column reads a column of the table (Store), never the submission:
 *   the submission is purged after 365 days and the list must still read.
 * - Edge case, by name: a test-mode payment is shown with a «Test» tag, and
 *   its reference links to Stripe's TEST dashboard; mixing them up is how a
 *   test charge gets counted as income.
 * - The trap: refunds are NOT here on purpose (out of scope, 04-12-2026): a
 *   refund is made in Stripe's dashboard, and this list does not learn about
 *   it. If that is ever needed, it is the charge.refunded event in
 *   Rules::stripe_event() and a «refunded» state in Rules::STATES.
 */
final class Admin {

	public const PAGE = 'estrategia-web-payments';

	public static function boot(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
	}

	public static function menu(): void {
		add_submenu_page( \EstrategiaWeb\Forms\Admin::PAGE, __( 'Payments', 'estrategiaweb-toolkit' ), __( 'Payments', 'estrategiaweb-toolkit' ), 'manage_options', self::PAGE, array( self::class, 'render' ) );
	}

	/** The labels of the states, for the list. */
	private static function state_label( string $state ): string {
		$labels = array(
			'pending'   => __( 'Pending', 'estrategiaweb-toolkit' ),
			'paid'      => __( 'Paid', 'estrategiaweb-toolkit' ),
			'failed'    => __( 'Failed', 'estrategiaweb-toolkit' ),
			'cancelled' => __( 'Cancelled', 'estrategiaweb-toolkit' ),
		);
		return $labels[ $state ] ?? $state;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only list's filters.
		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		$page  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		// phpcs:enable
		$per_page = 50;
		$result   = Store::query( $state, $per_page, $page );
		$base     = admin_url( 'admin.php?page=' . self::PAGE );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Payments', 'estrategiaweb-toolkit' ); ?></h1>
			<p><?php esc_html_e( 'Only «Paid» is money received. Refunds are made in the payment gateway and are not reflected here.', 'estrategiaweb-toolkit' ); ?></p>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" <?php echo '' === $state ? 'class="current"' : ''; ?>><?php esc_html_e( 'All', 'estrategiaweb-toolkit' ); ?></a> |</li>
				<?php foreach ( Rules::STATES as $i => $s ) : ?>
					<li><a href="<?php echo esc_url( add_query_arg( 'state', $s, $base ) ); ?>" <?php echo $state === $s ? 'class="current"' : ''; ?>><?php echo esc_html( self::state_label( $s ) ); ?></a><?php echo count( Rules::STATES ) - 1 > $i ? ' |' : ''; ?></li>
				<?php endforeach; ?>
			</ul>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'estrategiaweb-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Concept', 'estrategiaweb-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'estrategiaweb-toolkit' ); ?></th>
						<th><?php esc_html_e( 'State', 'estrategiaweb-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Form', 'estrategiaweb-toolkit' ); ?></th>
						<th><?php esc_html_e( 'Reference', 'estrategiaweb-toolkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $result['rows'] ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No payments yet.', 'estrategiaweb-toolkit' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<tr>
						<td><?php echo esc_html( get_date_from_gmt( (string) $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
						<td><?php echo esc_html( (string) $row['concept'] ); ?></td>
						<td><?php echo esc_html( Rules::format_amount( $row['amount'], (string) $row['currency'] ) ); ?></td>
						<td>
							<?php echo esc_html( self::state_label( (string) $row['state'] ) ); ?>
							<?php if ( 'live' !== $row['mode'] ) : ?>
								<span class="ew-tag" style="background:#f0f0f1;border-radius:3px;padding:0 6px;"><?php esc_html_e( 'Test', 'estrategiaweb-toolkit' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $row['form_id'] ); ?> <span class="description">#<?php echo (int) $row['submission_id']; ?></span></td>
						<td>
							<?php if ( 'stripe' === $row['provider'] && str_starts_with( (string) $row['reference'], 'pi_' ) ) : ?>
								<a href="<?php echo esc_url( 'https://dashboard.stripe.com/' . ( 'live' === $row['mode'] ? '' : 'test/' ) . 'payments/' . rawurlencode( (string) $row['reference'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $row['reference'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( (string) $row['reference'] ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $result['total'] / $per_page );
			if ( $pages > 1 ) {
				echo '<p class="tablenav-pages">' . wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%', '' !== $state ? add_query_arg( 'state', $state, $base ) : $base ),
							'format'  => '',
							'current' => $page,
							'total'   => $pages,
						)
					)
				) . '</p>';
			}
			?>
		</div>
		<?php
	}
}
