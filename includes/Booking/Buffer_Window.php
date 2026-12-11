<?php
/**
 * Calculate occupied intervals while keeping customer booking times unchanged.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Booking;

defined( 'ABSPATH' ) || exit;

class Buffer_Window {

	/**
	 * Whether two bookings overlap after each service's own buffers are applied.
	 */
	public static function overlaps(
		string $start_a,
		string $end_a,
		int $before_a,
		int $after_a,
		string $start_b,
		string $end_b,
		int $before_b,
		int $after_b
	): bool {
		$a_start = strtotime( $start_a . ' UTC' ) - ( max( 0, $before_a ) * MINUTE_IN_SECONDS );
		$a_end   = strtotime( $end_a . ' UTC' ) + ( max( 0, $after_a ) * MINUTE_IN_SECONDS );
		$b_start = strtotime( $start_b . ' UTC' ) - ( max( 0, $before_b ) * MINUTE_IN_SECONDS );
		$b_end   = strtotime( $end_b . ' UTC' ) + ( max( 0, $after_b ) * MINUTE_IN_SECONDS );

		return false !== $a_start && false !== $a_end && false !== $b_start && false !== $b_end
			&& $a_start < $b_end && $a_end > $b_start;
	}
}
