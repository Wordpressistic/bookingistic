<?php
/**
 * Admin menu registration.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Admin;

use Bookingistic\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

class Admin_Menu {

	public const SLUG = 'bookingistic';

	public static function register(): void {
		AI_MCP_Page::register();
		Webhooks_Page::register();
		add_action( 'admin_menu', [ self::class, 'register_menu' ] );
		add_action( 'admin_init', [ self::class, 'handle_post_actions' ] );
	}

	public static function register_menu(): void {
		$cap = Capabilities::MANAGE;

		add_menu_page(
			__( 'Bookingistic', 'bookingistic' ),
			__( 'Bookingistic', 'bookingistic' ),
			$cap,
			self::SLUG,
			[ Dashboard_Page::class, 'render' ],
			'dashicons-calendar-alt',
			26
		);
		add_submenu_page( self::SLUG, __( 'Dashboard', 'bookingistic' ), __( 'Dashboard', 'bookingistic' ), $cap, self::SLUG, [ Dashboard_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Calendar', 'bookingistic' ), __( 'Calendar', 'bookingistic' ), $cap, self::SLUG . '-calendar', [ Calendar_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Bookings', 'bookingistic' ), __( 'Bookings', 'bookingistic' ), $cap, self::SLUG . '-bookings', [ Bookings_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Services', 'bookingistic' ), __( 'Services', 'bookingistic' ), $cap, self::SLUG . '-services', [ Services_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Staff', 'bookingistic' ), __( 'Staff', 'bookingistic' ), $cap, self::SLUG . '-staff', [ Staff_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Customers', 'bookingistic' ), __( 'Customers', 'bookingistic' ), $cap, self::SLUG . '-customers', [ Customers_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Email Automations', 'bookingistic' ), __( 'Email Automations', 'bookingistic' ), $cap, self::SLUG . '-emails', [ Email_Automations_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Email Logs', 'bookingistic' ), __( 'Email Logs', 'bookingistic' ), $cap, self::SLUG . '-email-logs', [ Email_Logs_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Payments', 'bookingistic' ), __( 'Payments', 'bookingistic' ), $cap, self::SLUG . '-payments', [ Payments_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Reports', 'bookingistic' ), __( 'Reports', 'bookingistic' ), $cap, self::SLUG . '-reports', [ Reports_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Integrations', 'bookingistic' ), __( 'Integrations', 'bookingistic' ), $cap, self::SLUG . '-integrations', [ Integrations_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'AI & MCP', 'bookingistic' ), __( 'AI & MCP', 'bookingistic' ), $cap, AI_MCP_Page::SLUG, [ AI_MCP_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Webhooks', 'bookingistic' ), __( 'Webhooks', 'bookingistic' ), $cap, Webhooks_Page::SLUG, [ Webhooks_Page::class, 'render' ] );
		$migration_hook = add_submenu_page( self::SLUG, __( 'Migration', 'bookingistic' ), __( 'Migration', 'bookingistic' ), $cap, Migration_Page::SLUG, [ Migration_Page::class, 'render' ] );
		if ( $migration_hook ) {
			add_action( 'load-' . $migration_hook, [ Migration_Page::class, 'maybe_preview' ] );
		}
		add_submenu_page( self::SLUG, __( 'Page Templates', 'bookingistic' ), __( 'Page Templates', 'bookingistic' ), $cap, self::SLUG . '-templates', [ Template_Library_Page::class, 'render' ] );
		add_submenu_page( self::SLUG, __( 'Settings', 'bookingistic' ), __( 'Settings', 'bookingistic' ), $cap, self::SLUG . '-settings', [ Settings_Page::class, 'render' ] );
	}

	public static function handle_post_actions(): void {
		// Dispatcher only: each handler below verifies its own capability and
		// nonce before processing any input.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
		if ( ! is_admin() || empty( $_POST['bookingistic_admin_action'] ) ) {
			return;
		}
		Services_Page::maybe_save();
		Settings_Page::maybe_save();
		Bookings_Page::maybe_act();
		Email_Automations_Page::maybe_save();
		Staff_Page::maybe_save();
		Staff_Page::maybe_gcal();
		Integrations_Page::maybe_save();
		Template_Library_Page::maybe_import();
		Payments_Page::maybe_save();
		Payments_Page::maybe_act();
	}
}
