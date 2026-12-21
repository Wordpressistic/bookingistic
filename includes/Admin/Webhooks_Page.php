<?php
/**
 * Outbound Webhooks configuration and redacted delivery history.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Admin;

use Bookingistic\Core\Capabilities;
use Bookingistic\Integrations\Webhooks\Outbound_Webhooks;

defined( 'ABSPATH' ) || exit;

final class Webhooks_Page {

	public const SLUG = 'bookingistic-webhooks';

	public static function register(): void {
		add_action( 'admin_post_bookingistic_save_webhook', [ self::class, 'save' ] );
		add_action( 'admin_post_bookingistic_test_webhook', [ self::class, 'test_delivery' ] );
	}

	private static function redirect( string $notice ): void {
		wp_safe_redirect( add_query_arg( [ 'page' => self::SLUG, 'bookingistic_webhook_status' => $notice ], admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save(): void {
		Capabilities::verify( Capabilities::MANAGE );
		check_admin_referer( 'bookingistic_save_webhook' );
		$current       = Outbound_Webhooks::settings();
		$enabled       = isset( $_POST['bookingistic_webhook_enabled'] ) && '1' === $_POST['bookingistic_webhook_enabled'];
		$remove        = isset( $_POST['bookingistic_webhook_remove'] ) && '1' === $_POST['bookingistic_webhook_remove'];
		$posted_events = isset( $_POST['bookingistic_webhook_events'] ) && is_array( $_POST['bookingistic_webhook_events'] )
			? map_deep( wp_unslash( $_POST['bookingistic_webhook_events'] ), 'sanitize_text_field' )
			: [];
		$events = array_values( array_intersect( Outbound_Webhooks::available_events(), array_filter( $posted_events, 'is_string' ) ) );
		if ( $remove ) {
			$enabled = false;
			$url     = '';
		} else {
			$url_input = '';
			if ( isset( $_POST['bookingistic_webhook_url'] ) ) {
				if ( ! is_string( $_POST['bookingistic_webhook_url'] ) ) {
					self::redirect( 'invalid_destination' );
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The original is compared only to reject rewritten inputs; only the sanitized, allowlisted URL can be saved.
				$candidate = trim( wp_unslash( $_POST['bookingistic_webhook_url'] ) );
				$url_input = sanitize_url( $candidate, [ 'https' ] );
				if ( $url_input !== $candidate ) {
					self::redirect( 'invalid_destination' );
				}
			}
			$url = '' === $url_input ? (string) ( $current['url'] ?? '' ) : Outbound_Webhooks::destination( $url_input );
			if ( ( '' !== $url_input && '' === $url ) || ( $enabled && ! Outbound_Webhooks::destination( $url ) ) ) {
				self::redirect( 'invalid_destination' );
			}
			if ( $enabled && ! $events ) {
				self::redirect( 'missing_event' );
			}
		}

		$next = [ 'enabled' => $enabled, 'url' => $url, 'events' => $events ];
		if ( $next !== array_intersect_key( $current, $next ) || empty( $current['revision'] ) ) {
			$next['revision'] = wp_generate_uuid4();
			if ( ! update_option( Outbound_Webhooks::OPTION, $next, false ) ) {
				self::redirect( 'save_failed' );
			}
		}
		self::redirect( 'saved' );
	}

	public static function test_delivery(): void {
		Capabilities::verify( Capabilities::MANAGE );
		check_admin_referer( 'bookingistic_test_webhook' );
		self::redirect( Outbound_Webhooks::queue_test() ? 'queued' : 'not_queued' );
	}

	public static function render(): void {
		Capabilities::verify( Capabilities::MANAGE );
		$settings = Outbound_Webhooks::settings();
		$has_url  = is_string( $settings['url'] ?? null ) && '' !== $settings['url'];
		$events   = (array) ( $settings['events'] ?? [] );
		$enabled  = ! empty( $settings['enabled'] );
		$ok       = $has_url && '' !== Outbound_Webhooks::destination( $settings['url'] );
		$labels   = [
			'booking.confirmed'   => __( 'Booking confirmed', 'bookingistic' ),
			'booking.rescheduled' => __( 'Booking rescheduled', 'bookingistic' ),
			'booking.cancelled'   => __( 'Booking cancelled', 'bookingistic' ),
		];
		$notices = [
			'saved'               => [ true, __( 'Webhook settings saved.', 'bookingistic' ) ],
			'queued'              => [ true, __( 'A synthetic event was queued. Refresh the delivery history after WordPress Cron runs.', 'bookingistic' ) ],
			'invalid_destination' => [ false, __( 'Enter a supported Catch Hook URL or an HTTPS endpoint on a host approved by your site operator.', 'bookingistic' ) ],
			'missing_event'       => [ false, __( 'Choose at least one booking event before enabling webhooks.', 'bookingistic' ) ],
			'save_failed'         => [ false, __( 'Webhook settings could not be saved.', 'bookingistic' ) ],
			'not_queued'          => [ false, __( 'Test could not be queued. Verify the enabled destination and that WordPress Cron can schedule jobs.', 'bookingistic' ) ],
		];
		$states = [
			'queued'           => __( 'Queued', 'bookingistic' ),
			'delivered'        => __( 'Receiver accepted', 'bookingistic' ),
			'retry_queued'     => __( 'Retry queued', 'bookingistic' ),
			'queue_failed'     => __( 'Queue failed', 'bookingistic' ),
			'http_failed'      => __( 'Receiver returned an unsuccessful status', 'bookingistic' ),
			'network_failed'   => __( 'Connection failed', 'bookingistic' ),
			'settings_changed' => __( 'Stopped because settings changed', 'bookingistic' ),
			'expired'          => __( 'Expired in queue', 'bookingistic' ),
			'invalid_payload'  => __( 'Invalid payload', 'bookingistic' ),
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only; notice text comes from the fixed allowlist above.
		$notice = isset( $_GET['bookingistic_webhook_status'] ) && is_string( $_GET['bookingistic_webhook_status'] ) ? sanitize_key( wp_unslash( $_GET['bookingistic_webhook_status'] ) ) : '';
		?>
		<div class="wrap bookingistic-wrap">
			<h1><?php esc_html_e( 'Outbound Webhooks', 'bookingistic' ); ?></h1>
			<p><?php esc_html_e( 'Send booking events to Webhooks by Zapier or an approved HTTPS relay. Route those events to Zoho CRM, Google Sheets, or another tool using your automation platform. Bookingistic does not connect directly to those accounts.', 'bookingistic' ); ?></p>
			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice <?php echo $notices[ $notice ][0] ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
			<?php endif; ?>
			<?php if ( $enabled && ! $ok ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Delivery is paused: the stored destination is no longer approved.', 'bookingistic' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bookingistic_save_webhook">
				<?php wp_nonce_field( 'bookingistic_save_webhook' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bookingistic-webhook-enabled"><?php esc_html_e( 'Status', 'bookingistic' ); ?></label></th>
						<td><label><input id="bookingistic-webhook-enabled" type="checkbox" name="bookingistic_webhook_enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Enable outbound delivery', 'bookingistic' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="bookingistic-webhook-url"><?php esc_html_e( 'Destination', 'bookingistic' ); ?></label></th>
						<td>
							<input id="bookingistic-webhook-url" type="password" name="bookingistic_webhook_url" maxlength="350" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $has_url ? __( 'Stored; leave blank to keep it', 'bookingistic' ) : 'https://hooks.zapier.com/hooks/catch/…/' ); ?>">
							<p class="description"><?php esc_html_e( 'Paste your Zapier Catch Hook URL or use a site-operator-approved relay. Your saved URL is never shown here.', 'bookingistic' ); ?></p>
							<?php if ( $has_url ) : ?>
								<p><label><input type="checkbox" name="bookingistic_webhook_remove" value="1"> <?php esc_html_e( 'Remove stored destination and turn delivery off', 'bookingistic' ); ?></label></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Events', 'bookingistic' ); ?></th>
						<td><fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Choose outbound events', 'bookingistic' ); ?></legend>
							<?php foreach ( $labels as $event => $label ) : ?>
								<p><label><input type="checkbox" name="bookingistic_webhook_events[]" value="<?php echo esc_attr( $event ); ?>" <?php checked( in_array( $event, $events, true ) ); ?>> <?php echo esc_html( $label ); ?></label></p>
							<?php endforeach; ?>
						</fieldset></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save webhook settings', 'bookingistic' ) ); ?>
			</form>
			<h2><?php esc_html_e( 'Test and delivery history', 'bookingistic' ); ?></h2>
			<p><?php esc_html_e( 'The payload contains booking and service IDs and UTC slot times, not customer details, notes, or payment data. Restrict access to your destination and filter out events with test=true in live automations.', 'bookingistic' ); ?></p>
			<p><?php esc_html_e( 'Delivery is asynchronous and may be duplicated or arrive out of order. Deduplicate by event_id. WordPress Cron can retry temporary failures twice. A 2xx response confirms the receiver accepted the request, not that downstream steps completed.', 'bookingistic' ); ?></p>
			<?php if ( $enabled && $ok ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bookingistic_test_webhook">
					<?php wp_nonce_field( 'bookingistic_test_webhook' ); ?>
					<?php submit_button( __( 'Queue synthetic test event', 'bookingistic' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
			<?php $log = Outbound_Webhooks::log(); ?>
			<?php if ( ! $log ) : ?>
				<p><?php esc_html_e( 'No delivery history yet.', 'bookingistic' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Latest 25 events. No destination, payload, headers, or response body is recorded.', 'bookingistic' ); ?></p>
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Updated', 'bookingistic' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Event', 'bookingistic' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Delivery', 'bookingistic' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Attempt / HTTP', 'bookingistic' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Event ID', 'bookingistic' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $log as $row ) : ?>
						<?php if ( ! is_array( $row ) ) { continue; } ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i:s T', (int) ( $row['at'] ?? 0 ) ) ); ?></td>
							<td><?php echo esc_html( $row['event'] ?? '' ); ?></td>
							<td><?php echo esc_html( $states[ $row['state'] ?? '' ] ?? __( 'Unknown', 'bookingistic' ) ); ?></td>
							<td><?php echo esc_html( (int) ( $row['attempt'] ?? 0 ) . ' / ' . ( ! empty( $row['http'] ) ? (int) $row['http'] : '—' ) ); ?></td>
							<td><?php echo esc_html( $row['id'] ?? '' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
