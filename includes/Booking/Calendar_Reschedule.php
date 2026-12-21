<?php
/**
 * Operator-facing slot lookup and safe in-place schedule updates.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Booking;

use Bookingistic\Database\Booking_Repository;
use Bookingistic\Database\Service_Repository;
use Bookingistic\Database\Staff_Repository;
use Bookingistic\Helpers\Date_Time;

defined( 'ABSPATH' ) || exit;

final class Calendar_Reschedule {

	/** Pending payments and closed bookings are intentionally not changed here. */
	public static function can_offer( array $booking ): bool {
		return in_array( $booking['status'], [ 'confirmed', 'rescheduled' ], true )
			&& ! empty( $booking['start_datetime'] )
			&& strtotime( $booking['start_datetime'] . ' UTC' ) > time();
	}

	public static function slots( int $id, string $date ) {
		$booking = Booking_Repository::find( $id );
		$ready   = self::ready( $booking );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$zone   = Date_Time::site_timezone();
		$result = Availability_Engine::for_service_date( (int) $booking['service_id'], $date, (int) $booking['staff_id'], $zone->getName(), $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$options = [];
		foreach ( $result['slots'] as $slot ) {
			if ( $slot['start_utc'] === $booking['start_datetime'] ) {
				continue;
			}
			$options[] = [
				'start_utc' => $slot['start_utc'],
				'label'     => wp_date( get_option( 'time_format', 'g:i a' ) . ' (P)', strtotime( $slot['start_utc'] . ' UTC' ), $zone ),
			];
		}

		return [ 'slots' => $options, 'timezone' => $zone->getName() ];
	}

	public static function apply( int $id, string $expected_start, string $new_start ) {
		if ( ! self::valid_utc( $expected_start ) || ! self::valid_utc( $new_start ) || $expected_start === $new_start ) {
			return new \WP_Error( 'calendar_invalid_start', __( 'Choose a different available time from the list.', 'bookingistic' ), [ 'status' => 422 ] );
		}

		$booking = Booking_Repository::find( $id );
		$ready   = self::ready( $booking );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		if ( $expected_start !== $booking['start_datetime'] ) {
			return self::booking_changed();
		}

		$staff_id   = (int) $booking['staff_id'];
		$service_id = (int) $booking['service_id'];
		if ( ! Booking_Repository::begin_slot_lock( $staff_id, $service_id ) ) {
			return self::unavailable();
		}

		$committed = false;
		try {
			// An uncached read under the row lock prevents stale dialogs from overwriting schedule or status changes.
			$current = Booking_Repository::find_for_slot_update( $id );
			if ( ! $current || ! self::can_offer( $current ) || $expected_start !== $current['start_datetime']
				|| $staff_id !== (int) $current['staff_id'] || $service_id !== (int) $current['service_id'] ) {
				return self::booking_changed();
			}

			$ready = self::ready( $current );
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			$validation = Booking_Validator::validate_slot( $service_id, $new_start, $staff_id, $id );
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}

			// The live availability engine also applies connected-calendar busy and availability filters.
			$zone = Date_Time::site_timezone();
			$date = Date_Time::from_utc( $new_start, $zone )->format( 'Y-m-d' );
			$list = Availability_Engine::for_service_date( $service_id, $date, $staff_id, $zone->getName(), $id );
			if ( is_wp_error( $list ) || ! in_array( $new_start, array_column( $list['slots'], 'start_utc' ), true ) ) {
				return new \WP_Error( 'calendar_slot_unavailable', __( 'That time is no longer available. Check times again.', 'bookingistic' ), [ 'status' => 409 ] );
			}
			$updated = Booking_Repository::update( $id, [
				'start_datetime' => $new_start,
				'end_datetime'   => $validation['end_utc'],
				'status'         => 'rescheduled',
			] );
			if ( is_wp_error( $updated ) || ! $updated || $new_start !== $updated['start_datetime'] || 'rescheduled' !== $updated['status'] ) {
				return self::unavailable();
			}
			$committed = Booking_Repository::commit_slot_lock();
			if ( ! $committed ) {
				return self::unavailable();
			}
		} finally {
			if ( ! $committed ) {
				Booking_Repository::rollback_slot_lock();
			}
		}

		// Run the established notification and connected calendar workflow only after the move is committed.
		do_action( 'bookingistic_booking_rescheduled', $updated, null, null );

		return [
			'id'        => $id,
			'start_utc' => $updated['start_datetime'],
			'end_utc'   => $updated['end_datetime'],
			'status'    => $updated['status'],
		];
	}

	private static function ready( ?array $booking ) {
		if ( ! $booking ) {
			return new \WP_Error( 'calendar_booking_not_found', __( 'Booking not found.', 'bookingistic' ), [ 'status' => 404 ] );
		}
		if ( ! self::can_offer( $booking ) ) {
			return self::booking_changed();
		}
		$service = Service_Repository::find( (int) $booking['service_id'] );
		$staff   = (int) $booking['staff_id'] > 0 ? Staff_Repository::find( (int) $booking['staff_id'] ) : null;
		if ( ! $service || 'active' !== $service['status'] || ( (int) $booking['staff_id'] > 0 && ( ! $staff || 'active' !== $staff['status'] ) ) ) {
			return new \WP_Error( 'calendar_inactive_schedule', __( 'The assigned service or staff member is inactive. Open the full booking record to review it.', 'bookingistic' ), [ 'status' => 409 ] );
		}

		// Do not silently alter the booked duration if the service was changed after the booking.
		$duration = strtotime( $booking['end_datetime'] . ' UTC' ) - strtotime( $booking['start_datetime'] . ' UTC' );
		if ( (int) $service['duration_minutes'] * MINUTE_IN_SECONDS !== $duration ) {
			return new \WP_Error( 'calendar_duration_changed', __( 'The service length differs from this booking. Review the full booking record before making changes.', 'bookingistic' ), [ 'status' => 409 ] );
		}

		return true;
	}

	private static function valid_utc( string $value ): bool {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value ) ) {
			return false;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, Date_Time::utc() );
		return $date && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	private static function booking_changed(): \WP_Error {
		return new \WP_Error( 'calendar_booking_changed', __( 'This booking changed or cannot be moved from the calendar. Refresh the booking details.', 'bookingistic' ), [ 'status' => 409 ] );
	}

	private static function unavailable(): \WP_Error {
		return new \WP_Error( 'calendar_move_unavailable', __( 'The new time could not be confirmed. Refresh the booking before trying again.', 'bookingistic' ), [ 'status' => 503 ] );
	}
}
