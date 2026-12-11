<?php
/**
 * Elementor integration — "Bookingistic Form" widget + category.
 *
 * Registers only when Elementor is installed and initialized. The widget wraps
 * the same shortcode/template pipeline, so every design option available to the
 * shortcode works inside Elementor with live preview controls.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\Elementor;

defined( 'ABSPATH' ) || exit;

class Elementor_Module {

	public static function register(): void {
		// Elementor caches widget output per document. If the integration is
		// disabled while a legacy page is rendered, that cached markup no longer
		// contains the widget. Clear Elementor's generated files and element
		// cache on either toggle transition so re-enabling restores saved widgets.
		add_action( 'update_option_bookingistic_elementor_enabled', [ self::class, 'clear_cache_on_toggle' ], 10, 2 );

		// Missing option defaults to enabled so existing installs keep their widget.
		if ( 'no' === get_option( 'bookingistic_elementor_enabled', 'yes' ) ) {
			return;
		}
		// Elementor may load before or after us — cover both orders.
		if ( did_action( 'elementor/loaded' ) ) {
			self::boot_widgets();
			return;
		}
		add_action( 'elementor/loaded', [ self::class, 'boot_widgets' ] );
	}

	/**
	 * Clear Elementor's output cache when the integration setting changes.
	 *
	 * @param mixed $old_value Previously saved integration value.
	 * @param mixed $new_value Newly saved integration value.
	 */
	public static function clear_cache_on_toggle( $old_value, $new_value ): void {
		if ( $old_value === $new_value || ! class_exists( '\\Elementor\\Plugin' ) ) {
			return;
		}

		$elementor = \Elementor\Plugin::$instance ?? null;
		if ( $elementor && isset( $elementor->files_manager ) && method_exists( $elementor->files_manager, 'clear_cache' ) ) {
			$elementor->files_manager->clear_cache();
		}
	}

	public static function boot_widgets(): void {
		add_action( 'elementor/widgets/register', [ self::class, 'register_widgets' ] );
		add_action( 'elementor/elements/categories_registered', [ self::class, 'register_category' ] );
	}

	public static function register_category( $manager ): void {
		$manager->add_category(
			'bookingistic',
			[
				'title' => __( 'Bookingistic', 'bookingistic' ),
				'icon'  => 'eicon-calendar',
			]
		);
	}

	public static function register_widgets( $manager ): void {
		require_once __DIR__ . '/class-bookingistic-widget.php';
		if ( ! class_exists( Bookingistic_Widget::class ) ) {
			return; // Elementor base classes unavailable — degrade silently.
		}
		$manager->register( new Bookingistic_Widget() );
	}
}
