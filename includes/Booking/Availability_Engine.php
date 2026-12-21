<?php
/**
 * Availability engine — schedules are defined in the operator's timezone;
 * customer dates are used only to select and display intersecting instants.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Booking;

use Bookingistic\Database\Booking_Repository;
use Bookingistic\Database\Service_Repository;
use Bookingistic\Database\Staff_Repository;
use Bookingistic\Helpers\Date_Time;

defined( 'ABSPATH' ) || exit;

class Availability_Engine {

	/**
	 * @return array{slots:array<int,array<string,string>>,timezone:string}|\WP_Error
	 */
	public static function for_service_date( int $service_id, string $date, int $staff_id = 0, string $customer_tz = '', int $exclude_booking_id = 0 ) {
		$service = Service_Repository::find( $service_id );
		if ( ! $service || 'active' !== $service['status'] ) {
			return new \WP_Error( 'service_not_found', __( 'Service not found.', 'bookingistic' ), [ 'status' => 404 ] );
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
			return new \WP_Error( 'invalid_date', __( 'Invalid date.', 'bookingistic' ), [ 'status' => 422 ] );
		}

		$settings   = get_option( 'bookingistic_settings', [] );
		$operator_tz = Date_Time::site_timezone();
		$customer_tz = self::valid_timezone( $customer_tz, $operator_tz );
		$customer_day_start = new \DateTimeImmutable( $date . ' 00:00:00', $customer_tz );
		$customer_day_end   = $customer_day_start->modify( '+1 day' );
		$range_start_utc = $customer_day_start->setTimezone( Date_Time::utc() );
		$range_end_utc   = $customer_day_end->setTimezone( Date_Time::utc() );

		$first_operator_day = $range_start_utc->setTimezone( $operator_tz )->setTime( 0, 0 );
		$last_operator_day  = $range_end_utc->modify( '-1 second' )->setTimezone( $operator_tz )->setTime( 0, 0 );
		$candidates = [];
		for ( $day = $first_operator_day; $day <= $last_operator_day; $day = $day->modify( '+1 day' ) ) {
			$operator_date = $day->format( 'Y-m-d' );
			if ( ! self::operator_day_is_open( $operator_date, $settings, $staff_id ) ) {
				continue;
			}
			if ( self::staff_day_is_limited( $staff_id, $operator_date, $operator_tz, $exclude_booking_id ) ) {
				continue;
			}
			$window = self::resolve_working_window( (int) $day->format( 'N' ), $settings, $staff_id );
			if ( ! $window ) {
				continue;
			}
			$day_slots = Slot_Generator::for_day(
				$operator_date,
				$window['start'],
				$window['end'],
				(int) $service['duration_minutes'],
				(int) $service['buffer_before'],
				(int) $service['buffer_after'],
				max( 5, (int) ( $settings['slot_interval'] ?? 15 ) ),
				$operator_tz
			);
			foreach ( $day_slots as $slot ) {
				$start = new \DateTimeImmutable( $slot['start_utc'], Date_Time::utc() );
				if ( $start < $range_start_utc || $start >= $range_end_utc ) {
					continue;
				}
				$candidates[] = $slot;
			}
		}

		$min_notice  = max( 0, (int) ( $settings['min_notice_hours'] ?? 4 ) );
		$max_advance = max( 1, (int) ( $settings['max_advance_days'] ?? 60 ) );
		$earliest    = ( new \DateTimeImmutable( 'now', Date_Time::utc() ) )->modify( '+' . $min_notice . ' hours' );
		$latest      = ( new \DateTimeImmutable( 'now', Date_Time::utc() ) )->modify( '+' . $max_advance . ' days' );
		$candidates  = array_values( array_filter( $candidates, static function ( $slot ) use ( $earliest, $latest ) {
			$start = new \DateTimeImmutable( $slot['start_utc'], Date_Time::utc() );
			return $start >= $earliest && $start <= $latest;
		} ) );
		if ( ! $candidates ) {
			return [ 'slots' => [], 'timezone' => $customer_tz->getName() ];
		}

		$range_start = gmdate( 'Y-m-d H:i:s', strtotime( $candidates[0]['start_utc'] . ' UTC' ) - ( (int) $service['buffer_before'] * MINUTE_IN_SECONDS ) );
		$range_end   = gmdate( 'Y-m-d H:i:s', strtotime( end( $candidates )['end_utc'] . ' UTC' ) + ( (int) $service['buffer_after'] * MINUTE_IN_SECONDS ) );
		$existing    = Booking_Repository::in_range( $service_id, $staff_id, $range_start, $range_end );
		if ( $exclude_booking_id > 0 ) {
			$existing = array_values( array_filter( $existing, static fn( array $booking ): bool => (int) $booking['id'] !== $exclude_booking_id ) );
		}
		$existing    = apply_filters( 'bookingistic_external_busy_intervals', $existing, $staff_id );
		$available   = [];
		foreach ( $candidates as $slot ) {
			$conflict = false;
			foreach ( $existing as $booking ) {
				if ( Buffer_Window::overlaps( $slot['start_utc'], $slot['end_utc'], (int) $service['buffer_before'], (int) $service['buffer_after'], $booking['start_datetime'], $booking['end_datetime'], (int) ( $booking['buffer_before'] ?? 0 ), (int) ( $booking['buffer_after'] ?? 0 ) ) ) {
					$conflict = true;
					break;
				}
			}
			if ( ! $conflict ) {
				$slot['start_local'] = ( new \DateTimeImmutable( $slot['start_utc'], Date_Time::utc() ) )->setTimezone( $customer_tz )->format( 'Y-m-d H:i' );
				$slot['end_local']   = ( new \DateTimeImmutable( $slot['end_utc'], Date_Time::utc() ) )->setTimezone( $customer_tz )->format( 'Y-m-d H:i' );
				$available[] = $slot;
			}
		}
		return [
			'slots'    => apply_filters( 'bookingistic_available_slots', $available, $service, $date, $staff_id ),
			'timezone' => $customer_tz->getName(),
		];
	}

	/** Ensure confirmation and signed rescheduling honor the operator schedule. */
	public static function is_scheduled_start( array $service, string $start_utc, int $staff_id = 0, int $exclude_id = 0 ): bool {
		$settings    = get_option( 'bookingistic_settings', [] );
		$operator_tz = Date_Time::site_timezone();
		$start       = new \DateTimeImmutable( $start_utc, Date_Time::utc() );
		$date        = $start->setTimezone( $operator_tz )->format( 'Y-m-d' );
		if ( ! self::operator_day_is_open( $date, $settings, $staff_id ) ) {
			return false;
		}
		if ( self::staff_day_is_limited( $staff_id, $date, $operator_tz, $exclude_id ) ) {
			return false;
		}
		$window = self::resolve_working_window( (int) $start->setTimezone( $operator_tz )->format( 'N' ), $settings, $staff_id );
		if ( ! $window ) {
			return false;
		}
		$slots = Slot_Generator::for_day( $date, $window['start'], $window['end'], (int) $service['duration_minutes'], (int) $service['buffer_before'], (int) $service['buffer_after'], max( 5, (int) ( $settings['slot_interval'] ?? 15 ) ), $operator_tz );
		foreach ( $slots as $slot ) {
			if ( $slot['start_utc'] === $start->format( 'Y-m-d H:i:s' ) ) {
				return true;
			}
		}
		return false;
	}

	private static function valid_timezone( string $timezone, \DateTimeZone $fallback ): \DateTimeZone {
		try {
			return $timezone ? new \DateTimeZone( $timezone ) : $fallback;
		} catch ( \Throwable $e ) {
			return $fallback;
		}
	}

	private static function operator_day_is_open( string $date, array $settings, int $staff_id ): bool {
		if ( self::is_holiday( $date, (array) ( $settings['holidays'] ?? [] ) ) ) {
			return false;
		}
		$day = new \DateTimeImmutable( $date . ' 12:00:00', Date_Time::site_timezone() );
		if ( ! self::resolve_working_window( (int) $day->format( 'N' ), $settings, $staff_id ) ) {
			return false;
		}
		if ( $staff_id > 0 ) {
			$staff = Staff_Repository::find( $staff_id );
			if ( $staff && self::is_day_off( $date, $staff['days_off'] ) ) {
				return false;
		}
		}
		return true;
	}

	private static function staff_day_is_limited( int $staff_id, string $date, \DateTimeZone $timezone, int $exclude_id = 0 ): bool {
		if ( $staff_id <= 0 ) {
			return false;
		}
		$staff = Staff_Repository::find( $staff_id );
		if ( ! $staff || $staff['booking_limit_per_day'] <= 0 ) {
			return false;
		}
		$start = new \DateTimeImmutable( $date . ' 00:00:00', $timezone );
		$end   = $start->modify( '+1 day' );
		return Booking_Repository::count_for_staff_day( $staff_id, $start->setTimezone( Date_Time::utc() )->format( 'Y-m-d H:i:s' ), $end->setTimezone( Date_Time::utc() )->format( 'Y-m-d H:i:s' ), $exclude_id ) >= $staff['booking_limit_per_day'];
	}

	private static function resolve_working_window( int $dow, array $settings, int $staff_id ): ?array {
		$work_days  = array_map( 'intval', (array) ( $settings['working_days'] ?? [ 1, 2, 3, 4, 5 ] ) );
		$work_start = $settings['working_start'] ?? '09:00';
		$work_end   = $settings['working_end'] ?? '17:00';
		$default    = in_array( $dow, $work_days, true ) ? [ 'start' => $work_start, 'end' => $work_end ] : null;
		if ( $staff_id <= 0 ) {
			return $default;
		}
		$staff = Staff_Repository::find( $staff_id );
		if ( ! $staff || empty( $staff['working_hours'] ) ) {
			return $default;
		}
		$hours = $staff['working_hours'];
		if ( isset( $hours[(string) $dow] ) || isset( $hours[$dow] ) ) {
			$entry = $hours[(string) $dow] ?? $hours[$dow];
			return empty( $entry['start'] ) || empty( $entry['end'] ) ? null : [ 'start' => $entry['start'], 'end' => $entry['end'] ];
		}
		if ( isset( $hours['start'], $hours['end'] ) ) {
			$days = ! empty( $hours['days'] ) ? array_map( 'intval', (array) $hours['days'] ) : $work_days;
			return in_array( $dow, $days, true ) ? [ 'start' => $hours['start'], 'end' => $hours['end'] ] : null;
		}
		return $default;
	}

	private static function is_day_off( string $date, array $days_off ): bool {
		foreach ( $days_off as $entry ) {
			if ( is_array( $entry ) ) {
				$from = $entry['from'] ?? '';
				$to   = $entry['to'] ?? $from;
				if ( $from && $to && $date >= $from && $date <= $to ) {
					return true;
				}
			} elseif ( is_string( $entry ) && $date === $entry ) {
				return true;
			}
		}
		return false;
	}

	private static function is_holiday( string $date, array $holidays ): bool {
		return self::is_day_off( $date, $holidays );
	}
}
