<?php
/**
 * Read-only AI connector configuration for the current WordPress site.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Admin;

use Bookingistic\Core\Capabilities;
use Bookingistic\Integrations\AI\Read_Only_Abilities;
use Bookingistic\Integrations\AI\Read_Only_Server;

defined( 'ABSPATH' ) || exit;

final class AI_MCP_Page {

	public const SLUG = 'bookingistic-ai-mcp';

	private const SAVE_ACTION = 'bookingistic_save_ai_mcp';

	public static function register(): void {
		add_action( 'admin_post_' . self::SAVE_ACTION, [ self::class, 'save' ] );
	}

	public static function save(): void {
		self::require_manage();
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Save this setting from the AI & MCP page.', 'bookingistic' ), '', [ 'response' => 405 ] );
		}
		check_admin_referer( self::SAVE_ACTION );
		if ( defined( 'BOOKINGISTIC_ENABLE_AI_ABILITIES' ) || ! Read_Only_Abilities::is_supported() ) {
			wp_die( esc_html__( 'The AI setting cannot be changed on this site.', 'bookingistic' ), '', [ 'response' => 403 ] );
		}

		// Strict value checking after the nonce; arrays and unexpected values never enable MCP.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Accept exactly one literal value, and no data is stored directly.
		$enabled = isset( $_POST['bookingistic_ai_enabled'] ) && '1' === $_POST['bookingistic_ai_enabled'];
		update_option( Read_Only_Abilities::OPTION, $enabled ? 'yes' : 'no', false );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	public static function render(): void {
		self::require_manage();

		$supported = Read_Only_Abilities::is_supported();
		$enabled   = Read_Only_Abilities::is_enabled();
		$locked    = defined( 'BOOKINGISTIC_ENABLE_AI_ABILITIES' );
		$adapter   = Read_Only_Server::adapter_is_supported();
		$endpoint  = $supported && $enabled && $adapter ? Read_Only_Server::endpoint_url() : '';
		$tls       = 'https' === wp_parse_url( $endpoint, PHP_URL_SCHEME );
		$status    = match ( true ) {
			! $supported => __( 'Requires WordPress 6.9 or later', 'bookingistic' ),
			! $enabled   => __( 'Disabled', 'bookingistic' ),
			! $adapter   => __( 'Enabled locally · MCP Adapter required', 'bookingistic' ),
			! $tls       => __( 'Configured locally · HTTPS needed for remote use', 'bookingistic' ),
			default      => __( 'Configured · verify with your MCP client', 'bookingistic' ),
		};

		?>
		<div class="wrap bookingistic-wrap">
			<?php
			Admin_Assets::page_header(
				__( 'AI & MCP', 'bookingistic' ),
				__( 'Give an approved assistant read-only access to this site’s services and available times.', 'bookingistic' ),
				[ [ 'url' => admin_url( 'admin.php?page=bookingistic-integrations' ), 'label' => __( 'Back to integrations', 'bookingistic' ) ] ]
			);
			?>
			<section class="bookingistic-integration" aria-labelledby="bookingistic-ai-config-title">
				<h2 id="bookingistic-ai-config-title"><?php esc_html_e( 'Bookingistic MCP server', 'bookingistic' ); ?></h2>
				<p><strong><?php esc_html_e( 'Status:', 'bookingistic' ); ?></strong> <?php echo esc_html( $status ); ?></p>
				<p><?php esc_html_e( 'Tools: list active services and check availability. No customer records, existing appointments, payments, or changes to bookings are exposed by this server.', 'bookingistic' ); ?></p>
				<?php if ( $locked ) : ?>
					<p><strong><?php esc_html_e( 'Managed by site configuration:', 'bookingistic' ); ?></strong>
						<?php esc_html_e( 'The BOOKINGISTIC_ENABLE_AI_ABILITIES constant overrides this page.', 'bookingistic' ); ?></p>
				<?php elseif ( $supported ) : ?>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
						<?php wp_nonce_field( self::SAVE_ACTION ); ?>
						<label class="bookingistic-integration__check">
							<input type="checkbox" name="bookingistic_ai_enabled" value="1" <?php checked( $enabled ); ?>>
							<?php esc_html_e( 'Enable Bookingistic’s read-only AI tools', 'bookingistic' ); ?>
						</label>
						<?php submit_button( __( 'Save AI settings', 'bookingistic' ) ); ?>
					</form>
				<?php endif; ?>
			</section>

			<section class="bookingistic-integration" aria-labelledby="bookingistic-ai-setup-title">
				<h2 id="bookingistic-ai-setup-title"><?php esc_html_e( 'Connect an MCP client', 'bookingistic' ); ?></h2>
				<?php if ( ! $adapter ) : ?>
					<p>
					<?php esc_html_e( 'For the MCP endpoint, install and activate the official WordPress MCP Adapter version 0.7.4 or later. Bookingistic does not install the adapter or connect to an AI provider automatically.', 'bookingistic' ); ?>
					<a href="https://github.com/WordPress/mcp-adapter/releases"><?php esc_html_e( 'Official adapter releases', 'bookingistic' ); ?></a>
					</p>
				<?php endif; ?>
				<?php if ( '' !== $endpoint ) : ?>
					<p><label for="bookingistic-ai-endpoint"><strong><?php esc_html_e( 'Site-local MCP endpoint', 'bookingistic' ); ?></strong></label></p>
					<input id="bookingistic-ai-endpoint" class="large-text code" type="text" readonly value="<?php echo esc_attr( $endpoint ); ?>">
				<?php endif; ?>
				<ol>
					<li><?php esc_html_e( 'Use an HTTPS site and a separate WordPress user with the view_bookingistic capability. Avoid connecting with an administrator account.', 'bookingistic' ); ?></li>
					<li><?php esc_html_e( 'Create a revocable Application Password for that user in WordPress. Enter it only in your approved client or gateway. Bookingistic does not collect it here.', 'bookingistic' ); ?></li>
					<li><?php esc_html_e( 'Use a client that supports authenticated Streamable HTTP. Verify that it can see only the two Bookingistic tools and compare a returned slot with the public booking form.', 'bookingistic' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'This configures the WordPress plugin only. It does not connect the hosted Bookingistic app or publish a branded MCP domain. An available time is not a reservation.', 'bookingistic' ); ?></p>
			</section>
		</div>
		<?php
	}

	private static function require_manage(): void {
		if ( ! current_user_can( Capabilities::MANAGE ) ) {
			wp_die( esc_html__( 'You do not have permission to configure Bookingistic AI settings.', 'bookingistic' ), '', [ 'response' => 403 ] );
		}
	}
}
