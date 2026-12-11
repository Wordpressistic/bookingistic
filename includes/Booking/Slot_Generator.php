<?php
/**
 * Slot generator — turn working-hours + service duration into candidate slot starts.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Booking;

use Bookingistic\Helpers\Date_Time;

defined( 'ABSPATH' ) || exit;

class Slot_Generator {

	/**
	 * @param string             $date            Operator-local date in YYYY-MM-DD.
	 * @param string             $work_start_hhmm e.g. '09:00'.
	 * @param string             $work_end_hhmm   e.g. '17:00'.
	 * @param int                $duration_min    Service duration in minutes.
	 * @param int                $buffer_before   Buffer before each slot.
	 * @param int                $buffer_after    Buffer after each slot.
	 * @param int                $interval_min    Slot interval (e.g. 15).
	 * @param \DateTimeZone      $tz              Timezone the working hours are expressed in.
	 *
	 * @return array<int,array{start_local:string,end_local:string,start_utc:string,end_utc:string}>
	 */
	public static function for_day(
		string $date,
		string $work_start_hhmm,
		string $work_end_hhmm,
		int $duration_min,
		int $buffer_before,
		int $buffer_after,
		int $interval_min,
		\DateTimeZone $tz
	): array {
		$slots         = [];
		$total_minutes = max( 1, $duration_min + $buffer_before + $buffer_after );

		try {
			$cursor = new \DateTimeImmutable( $date . ' ' . $work_start_hhmm, $tz );
			$end    = new \DateTimeImmutable( $date . ' ' . $work_end_hhmm, $tz );
		} catch ( \Throwable $e ) {
			return [];
		}

		// Step through real instants so a fall-back hour yields both distinct
		// occurrences and a spring-forward gap never creates a nonexistent slot.
		$cursor_utc = $cursor->setTimezone( Date_Time::utc() );
		$end_utc    = $end->setTimezone( Date_Time::utc() );
		while ( true ) {
			$slot_start_utc = $cursor_utc->modify( '+' . $buffer_before . ' minutes' );
			$slot_end_utc   = $slot_start_utc->modify( '+' . $duration_min . ' minutes' );
			$bound_end_utc  = $slot_end_utc->modify( '+' . $buffer_after . ' minutes' );

			if ( $bound_end_utc > $end_utc ) {
				break;
			}

			$slot_start = $slot_start_utc->setTimezone( $tz );
			$slot_end   = $slot_end_utc->setTimezone( $tz );

			$slots[] = [
				'start_local' => $slot_start->format( 'Y-m-d H:i' ),
				'end_local'   => $slot_end->format( 'Y-m-d H:i' ),
				'start_utc'   => $slot_start_utc->format( 'Y-m-d H:i:s' ),
				'end_utc'     => $slot_end_utc->format( 'Y-m-d H:i:s' ),
			];

			$cursor_utc = $cursor_utc->modify( '+' . max( 1, $interval_min ) . ' minutes' );
		}

		return $slots;
	}
}
