<?php
/**
 * Admin Integrations page — animated card grid.
 *
 * @var \Bookingistic\Integrations\Integration_Base[] $integrations
 * @var array<string,array{icon:string,tag:string}>   $ui_map
 *
 * @package Bookingistic
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only saved-notice.
$bookingistic_saved_slug = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : '';
?>
<div class="wrap bookingistic-wrap">
	<header class="bookingistic-header">
		<h1><?php esc_html_e( 'Integrations', 'bookingistic' ); ?><span class="bookingistic-header__badges"><span class="bookingistic-header__badge"><span class="dashicons dashicons-plugins"></span><?php echo esc_html( (string) ( count( $integrations ) + 6 ) ); ?></span></span></h1>
		<p class="bookingistic-header__tagline"><?php esc_html_e( 'Connect Bookingistic to your business tools. Relay integrations are marked separately from built-in connectors.', 'bookingistic' ); ?></p>
	</header>

	<?php if ( $bookingistic_saved_slug ) : ?>
		<div class="notice notice-success"><p><?php esc_html_e( 'Integration settings saved.', 'bookingistic' ); ?></p></div>
	<?php endif; ?>
	<section class="bookingistic-integration-catalog" aria-labelledby="bookingistic-automation-heading">
		<h2 id="bookingistic-automation-heading"><?php esc_html_e( 'AI and business automation', 'bookingistic' ); ?></h2>
		<div class="bookingistic-integrations">
			<?php
			$bookingistic_catalog = [
				[ __( 'AI & MCP', 'bookingistic' ), __( 'Optional · Read-only', 'bookingistic' ), 'dashicons-admin-site-alt3', __( 'Expose active services and available times to an approved MCP client. Requires WordPress 6.9+ and the optional WordPress MCP Adapter. No appointments or customer details are exposed.', 'bookingistic' ), 'bookingistic-ai-mcp', __( 'Open AI & MCP', 'bookingistic' ) ],
				[ __( 'Outbound webhooks', 'bookingistic' ), __( 'Built-in · Opt-in', 'bookingistic' ), 'dashicons-randomize', __( 'Send booking status events to an approved HTTPS relay. View a test result and delivery history in WordPress.', 'bookingistic' ), 'bookingistic-webhooks', __( 'Set up webhooks', 'bookingistic' ) ],
				[ __( 'Zapier', 'bookingistic' ), __( 'Via webhook · One-way', 'bookingistic' ), 'dashicons-controls-repeat', __( 'Use a Webhooks by Zapier Catch Hook as the destination for booking events. A Zapier account and a configured Zap are required.', 'bookingistic' ), 'bookingistic-webhooks', __( 'Open webhook setup', 'bookingistic' ) ],
				[ __( 'Zoho CRM', 'bookingistic' ), __( 'Via automation relay', 'bookingistic' ), 'dashicons-groups', __( 'Route booking status events to a configured Zoho CRM action in your automation account. This is not a direct CRM connection or contact sync.', 'bookingistic' ), 'bookingistic-webhooks', __( 'Open webhook setup', 'bookingistic' ) ],
				[ __( 'Google Sheets', 'bookingistic' ), __( 'Via automation relay', 'bookingistic' ), 'dashicons-media-spreadsheet', __( 'Map booking event fields to a row in a sheet via your automation account. This plugin does not sign into Google Sheets directly.', 'bookingistic' ), 'bookingistic-webhooks', __( 'Open webhook setup', 'bookingistic' ) ],
			];
			foreach ( $bookingistic_catalog as [ $bookingistic_title, $bookingistic_tag, $bookingistic_icon, $bookingistic_summary, $bookingistic_page, $bookingistic_action ] ) :
				?>
				<article class="bookingistic-integration">
					<div class="bookingistic-integration__icon"><span class="dashicons <?php echo esc_attr( $bookingistic_icon ); ?>" aria-hidden="true"></span></div>
					<h3 class="bookingistic-integration__name"><?php echo esc_html( $bookingistic_title ); ?></h3>
					<p><span class="bookingistic-header__badge"><?php echo esc_html( $bookingistic_tag ); ?></span></p>
					<p class="bookingistic-integration__desc"><?php echo esc_html( $bookingistic_summary ); ?></p>
					<div class="bookingistic-integration__foot"><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $bookingistic_page ) ); ?>"><?php echo esc_html( $bookingistic_action ); ?></a></div>
				</article>
			<?php endforeach; ?>
		</div>
		<p><?php esc_html_e( 'Webhook payloads do not include customer names or emails. Live provider delivery needs to be tested with your own approved connection.', 'bookingistic' ); ?></p>
	</section>
	<h2><?php esc_html_e( 'Other built-in integrations', 'bookingistic' ); ?></h2>
	<section class="bookingistic-integration" style="margin:20px 0;padding:20px;max-width:720px">
		<h2><?php esc_html_e( 'Elementor', 'bookingistic' ); ?></h2>
		<p><?php esc_html_e( 'Enable the Bookingistic Form widget for Elementor Free. The integration remains enabled by default for existing sites.', 'bookingistic' ); ?></p>
		<form method="post">
			<input type="hidden" name="bookingistic_admin_action" value="save_elementor_integration">
			<?php wp_nonce_field( 'bookingistic_admin_elementor_integration' ); ?>
			<label class="bookingistic-integration__check">
				<input type="checkbox" name="elementor_enabled" value="1" <?php checked( $elementor_enabled ); ?>>
				<?php esc_html_e( 'Enable Bookingistic Form widget', 'bookingistic' ); ?>
			</label>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bookingistic' ); ?></button></p>
		</form>
	</section>

	<div class="bookingistic-integrations">
		<?php $bookingistic_card_index = 0; ?>
		<?php foreach ( $integrations as $bookingistic_integration ) :
			$bookingistic_slug      = $bookingistic_integration->slug();
			$bookingistic_available = $bookingistic_integration->is_available();
			$bookingistic_enabled   = $bookingistic_integration->is_enabled();
			$bookingistic_fields    = $bookingistic_integration->fields();
			$bookingistic_current   = $bookingistic_integration->all_settings();
			$bookingistic_meta      = $ui_map[ $bookingistic_slug ] ?? [ 'icon' => 'dashicons-admin-generic', 'tag' => '' ];
			$bookingistic_connected = $bookingistic_enabled && $bookingistic_available;
			$bookingistic_state_key = ! $bookingistic_available ? 'disabled' : ( $bookingistic_enabled ? 'confirmed' : 'pending' );
			?>
			<div class="bookingistic-integration<?php echo $bookingistic_connected ? ' bookingistic-integration--connected' : ''; ?>" style="--bk-i: <?php echo (int) $bookingistic_card_index++; ?>">
				<div class="bookingistic-integration__icon"><span class="dashicons <?php echo esc_attr( $bookingistic_meta['icon'] ); ?>"></span></div>

				<div class="bookingistic-integration__head">
					<h2 class="bookingistic-integration__name"><?php echo esc_html( $bookingistic_integration->label() ); ?></h2>
					<span class="bookingistic-pill bookingistic-pill--<?php echo esc_attr( $bookingistic_state_key ); ?>">
						<?php
						if ( ! $bookingistic_available ) {
							esc_html_e( 'Not available', 'bookingistic' );
						} elseif ( $bookingistic_enabled ) {
							esc_html_e( 'Enabled', 'bookingistic' );
						} else {
							esc_html_e( 'Not enabled', 'bookingistic' );
						}
						?>
					</span>
				</div>

				<?php if ( '' !== $bookingistic_meta['tag'] ) : ?>
					<span class="bookingistic-header__badge" style="align-self:flex-start;margin-bottom:2px"><?php echo esc_html( $bookingistic_meta['tag'] ); ?></span>
				<?php endif; ?>

				<p class="bookingistic-integration__desc"><?php echo esc_html( $bookingistic_integration->description() ); ?></p>

				<div class="bookingistic-integration__foot">
					<?php if ( $bookingistic_saved_slug === $bookingistic_slug ) : ?>
						<span class="bookingistic-pill bookingistic-pill--confirmed"><?php esc_html_e( 'Saved', 'bookingistic' ); ?></span>
					<?php endif; ?>
					<?php if ( ! $bookingistic_available ) : ?>
						<span class="bookingistic-muted">
							<?php
							if ( $bookingistic_slug === 'woocommerce' ) {
								esc_html_e( 'WooCommerce is not active on this site. Install and activate WooCommerce to use this integration.', 'bookingistic' );
							} else {
								esc_html_e( 'Required dependencies are not available in this environment.', 'bookingistic' );
							}
							?>
						</span>
					<?php else : ?>
						<button type="button" class="button <?php echo $bookingistic_enabled ? '' : 'button-primary'; ?>" data-bookingistic-toggle-panel="<?php echo esc_attr( $bookingistic_slug ); ?>">
							<?php echo $bookingistic_enabled ? esc_html__( 'Configure', 'bookingistic' ) : esc_html__( 'Set up', 'bookingistic' ); ?>
						</button>
					<?php endif; ?>
				</div>

				<?php if ( $bookingistic_available ) : ?>
					<div class="bookingistic-integration__panel" id="bookingistic-panel-<?php echo esc_attr( $bookingistic_slug ); ?>" hidden>
						<form method="post">
							<?php wp_nonce_field( 'bookingistic_admin_integration' ); ?>
							<input type="hidden" name="bookingistic_admin_action" value="save_integration">
							<input type="hidden" name="integration_slug" value="<?php echo esc_attr( $bookingistic_slug ); ?>">

							<label class="bookingistic-integration__check">
								<input type="checkbox" name="_enabled" value="1" <?php checked( $bookingistic_enabled ); ?>>
								<?php esc_html_e( 'Activate this integration', 'bookingistic' ); ?>
							</label>

							<?php foreach ( $bookingistic_fields as $bookingistic_field_key => $bookingistic_field_schema ) :
								$bookingistic_field_value = $bookingistic_current[ $bookingistic_field_key ] ?? '';
								$bookingistic_field_type  = $bookingistic_field_schema['type'] ?? 'text';
								?>
								<?php if ( 'checkbox' === $bookingistic_field_type ) : ?>
									<label class="bookingistic-integration__check">
										<input type="checkbox" name="<?php echo esc_attr( $bookingistic_field_key ); ?>" value="1" <?php checked( ! empty( $bookingistic_field_value ) ); ?>>
										<?php echo '' !== (string) ( $bookingistic_field_schema['description'] ?? '' ) ? esc_html( (string) $bookingistic_field_schema['description'] ) : esc_html( (string) ( $bookingistic_field_schema['label'] ?? $bookingistic_field_key ) ); ?>
									</label>
								<?php else : ?>
									<label>
										<?php echo esc_html( (string) ( $bookingistic_field_schema['label'] ?? $bookingistic_field_key ) ); ?>
										<?php if ( 'textarea' === $bookingistic_field_type ) : ?>
											<textarea name="<?php echo esc_attr( $bookingistic_field_key ); ?>" rows="4"><?php echo esc_textarea( (string) $bookingistic_field_value ); ?></textarea>
										<?php else : ?>
											<input type="<?php echo esc_attr( 'password' === $bookingistic_field_type ? 'password' : $bookingistic_field_type ); ?>" name="<?php echo esc_attr( $bookingistic_field_key ); ?>" value="<?php echo esc_attr( (string) $bookingistic_field_value ); ?>" autocomplete="off" placeholder="<?php echo esc_attr( (string) ( $bookingistic_field_schema['placeholder'] ?? '' ) ); ?>">
										<?php endif; ?>
										<?php if ( 'checkbox' !== $bookingistic_field_type && ! empty( $bookingistic_field_schema['description'] ) ) : ?>
											<span class="description"><?php echo esc_html( (string) $bookingistic_field_schema['description'] ); ?></span>
										<?php endif; ?>
									</label>
								<?php endif; ?>
							<?php endforeach; ?>

							<p style="margin:4px 0 0">
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bookingistic' ); ?></button>
							</p>
						</form>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
</div>
