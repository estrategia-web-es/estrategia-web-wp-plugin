<?php
namespace EstrategiaWeb\Site;

defined( 'ABSPATH' ) || exit;

/**
 * «Estrategia Web › Settings › Data recipients» (manage_options): the data
 * recipient registry (includes/class-recipient-registry.php), declared next
 * to measured. A section of the Settings page without declared options, like
 * the Cookies tab.
 *
 * Top to bottom: a warning when nothing can be measured; the measured hosts
 * NO declared recipient covers (the failure that matters), each with Delete;
 * the declared recipients with their measured hosts; and the plugins that
 * gave WordPress a privacy text (names only).
 *
 * How to maintain:
 * - Who and when: whoever touches the registry.
 * - Edge case: a deleted host comes back while a page still loads it.
 * - The trap: the hosts come from a PUBLIC endpoint: everything is escaped.
 */

use EstrategiaWeb\Admin\Admin_UI;
use EstrategiaWeb\Admin\Settings_Page;

final class Recipients_Page {

	public const TAB    = 'recipients';
	public const ACTION = 'estrategia_web_recipients';

	public static function boot(): void {
		add_action( Settings_Page::HOOK, array( self::class, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	public static function register(): void {
		Settings_Page::add_tab( self::TAB, __( 'Data recipients', 'estrategiaweb-toolkit' ), 11 );
		Settings_Page::add_section(
			self::TAB,
			array(
				'id'     => 'recipients',
				'render' => array( self::class, 'render' ),
			)
		);
	}

	/** Deletes one measured host. */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'estrategiaweb-toolkit' ), 403 );
		}
		check_admin_referer( self::ACTION );
		Recipient_Registry::delete( sanitize_text_field( wp_unslash( $_POST['host'] ?? '' ) ) );
		wp_safe_redirect( Settings_Page::url( self::TAB ) );
		exit;
	}

	public static function render(): void {
		$compared = Recipient_Registry::compare( Recipient_Registry::declared(), Recipient_Registry::seen() );
		$plugins  = Recipient_Registry::core_declared();
		$date     = static fn( array $dates ): string => (string) wp_date( get_option( 'date_format' ), (int) ( $dates['last_seen'] ?? 0 ) );
		?>
		<div>
			<p><?php esc_html_e( 'Third parties this site sends data to: what is declared, next to what visitors’ browsers connected to. Calls made by the server (an API, a calendar) and redirects to a payment page cannot be measured: they have to be declared in code.', 'estrategiaweb-toolkit' ); ?></p>
			<?php if ( ! Consent::categories() || ! Cookie_Registry::settings()['detector'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Nothing can be measured now: the notice asks about no category, or the detector is off (Cookies tab).', 'estrategiaweb-toolkit' ); ?></p></div>
			<?php endif; ?>

			<?php Admin_UI::box_open( __( 'Measured and not declared', 'estrategiaweb-toolkit' ), 'ew-box-recipients-undeclared' ); ?>
			<?php if ( ! $compared['undeclared'] ) : ?>
				<p><?php esc_html_e( 'Every measured domain belongs to a declared recipient.', 'estrategiaweb-toolkit' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Domain', 'estrategiaweb-toolkit' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'estrategiaweb-toolkit' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last seen', 'estrategiaweb-toolkit' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'estrategiaweb-toolkit' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $compared['undeclared'] as $host => $dates ) : ?>
							<tr>
								<td><code><?php echo esc_html( (string) $host ); ?></code></td>
								<td><strong><?php esc_html_e( 'Not declared', 'estrategiaweb-toolkit' ); ?></strong></td>
								<td><?php echo esc_html( $date( (array) $dates ) ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
										<?php wp_nonce_field( self::ACTION ); ?>
										<input type="hidden" name="host" value="<?php echo esc_attr( (string) $host ); ?>">
										<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'estrategiaweb-toolkit' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php Admin_UI::box_close(); ?>

			<?php Admin_UI::box_open( __( 'Declared recipients', 'estrategiaweb-toolkit' ), 'ew-box-recipients' ); ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Who', 'estrategiaweb-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'estrategiaweb-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Purpose', 'estrategiaweb-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Where', 'estrategiaweb-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Data from', 'estrategiaweb-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Declared domains', 'estrategiaweb-toolkit' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Measured domains', 'estrategiaweb-toolkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $compared['entries'] ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No module or site code has declared a recipient.', 'estrategiaweb-toolkit' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $compared['entries'] as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( $entry['name'] ); ?></td>
							<td>
								<?php esc_html_e( 'Declared', 'estrategiaweb-toolkit' ); ?>
								<?php if ( $entry['measured'] ) : ?>
									<br><?php esc_html_e( 'Measured', 'estrategiaweb-toolkit' ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $entry['purpose'] ); ?></td>
							<td><?php echo esc_html( $entry['location'] ); ?></td>
							<td><?php echo esc_html( $entry['data'] ); ?></td>
							<td><?php echo esc_html( implode( ', ', $entry['domains'] ) ); ?></td>
							<td>
								<?php foreach ( $entry['measured'] as $host => $dates ) : ?>
									<code><?php echo esc_html( (string) $host ); ?></code> <small><?php echo esc_html( $date( (array) $dates ) ); ?></small><br>
								<?php endforeach; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php Admin_UI::box_close(); ?>

			<?php Admin_UI::box_open( __( 'Declared to WordPress by plugins', 'estrategiaweb-toolkit' ), 'ew-box-recipients-plugins' ); ?>
			<?php if ( $plugins ) : ?>
				<ul>
					<?php foreach ( $plugins as $name ) : ?>
						<li><?php echo esc_html( $name ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'No plugin has given WordPress a privacy text.', 'estrategiaweb-toolkit' ); ?></p>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( admin_url( 'options-privacy.php?tab=policyguide' ) ); ?>"><?php esc_html_e( 'Read their texts in WordPress’ privacy policy guide', 'estrategiaweb-toolkit' ); ?></a></p>
			<?php Admin_UI::box_close(); ?>
		</div>
		<?php
	}
}
