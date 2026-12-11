<?php
/**
 * Resolve the widget service while keeping imported strict mappings safe.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\Elementor;

defined( 'ABSPATH' ) || exit;

class Elementor_Service_Resolver {
	/**
	 * @param array|null $id_selected Service returned by the legacy numeric ID.
	 * @param array|null $slug_selected Service returned by the imported-safe slug.
	 * @param array      $active   Active services in configured sort order.
	 * @param bool       $strict   Disable first-active fallback for imported pages.
	 */
	public static function resolve( ?array $id_selected, ?array $slug_selected, array $active, bool $strict ): ?array {
		// Never trust a portable numeric Elementor setting in strict mode: IDs
		// can collide with unrelated records on the destination site.
		$selected = $strict ? $slug_selected : $id_selected;
		if ( $selected && 'active' === ( $selected['status'] ?? '' ) ) {
			return $selected;
		}
		if ( $strict ) {
			return null;
		}
		return $active[0] ?? null;
	}
}
