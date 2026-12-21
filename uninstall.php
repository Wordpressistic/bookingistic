<?php
/**
 * Uninstall — only removes data when BOOKINGISTIC_DELETE_DATA is true.
 * Default: preserve all booking history. Site owners must explicitly opt in
 * to data deletion via `define( 'BOOKINGISTIC_DELETE_DATA', true );` in wp-config.php.
 *
 * @package Bookingistic
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'BOOKINGISTIC_DELETE_DATA' ) || ! BOOKINGISTIC_DELETE_DATA ) {
	return;
}

require_once __DIR__ . '/includes/Database/Cache.php';
require_once __DIR__ . '/includes/Database/Tables.php';
\Bookingistic\Database\Tables::drop_all();

delete_option( 'bookingistic_settings' );
delete_option( 'bookingistic_db_version' );
delete_option( 'bookingistic_appearance' );
delete_option( 'bookingistic_integrations' );
delete_option( 'bookingistic_ai_abilities_enabled' );
delete_option( 'bookingistic_outbound_webhook' );
delete_option( 'bookingistic_outbound_webhook_log' );

// Rate-limit transients (bookingistic_rl_*) are short-lived but removed here too.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off uninstall cleanup of this plugin's own transients; there is no core API to delete transients by prefix.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_bookingistic_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_bookingistic_' ) . '%'
	)
);

wp_clear_scheduled_hook( 'bookingistic_send_reminders' );
wp_clear_scheduled_hook( 'bookingistic_gcal_sync' );
wp_unschedule_hook( 'bookingistic_outbound_webhook_dispatch' );

// Capabilities cleanup.
$bookingistic_role = get_role( 'administrator' );
if ( $bookingistic_role ) {
	foreach ( [
		'manage_bookingistic',
		'view_bookingistic',
		'create_bookingistic_bookings',
		'edit_bookingistic_bookings',
		'delete_bookingistic_bookings',
		'manage_bookingistic_services',
		'manage_bookingistic_staff',
		'manage_bookingistic_settings',
		'manage_bookingistic_email_automations',
	] as $bookingistic_cap ) {
		$bookingistic_role->remove_cap( $bookingistic_cap );
	}
}
