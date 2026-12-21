<?php
/**
 * Standalone state/lock model for the Bookingistic 3.0 calendar move.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Database {
	final class Booking_Repository {
		public static array $booking;
		public static array $locked_read;
		public static array $calls = [];
		public static bool $open = false;
		public static bool $allow_begin = true;
		public static bool $allow_commit = true;

		public static function find( int $id ): ?array {
			return 42 === $id ? self::$booking : null;
		}
		public static function begin_slot_lock( int $staff, int $service ): bool {
			self::$calls[] = [ 'begin', $staff, $service ];
			return self::$open = self::$allow_begin;
		}
		public static function find_for_slot_update( int $id ): ?array {
			self::$calls[] = [ 'fresh', $id ];
			return self::$locked_read;
		}
		public static function update( int $id, array $row ): array {
			self::$calls[] = [ 'update', $id, $row ];
			return array_replace( self::$locked_read, $row );
		}
		public static function commit_slot_lock(): bool {
			self::$calls[] = [ 'commit' ];
			return self::$allow_commit;
		}
		public static function rollback_slot_lock(): void {
			self::$calls[] = [ 'rollback' ];
			self::$open = false;
		}
	}

	final class Service_Repository {
		public static int $duration = 30;
		public static function find( int $id ): array {
			return [ 'duration_minutes' => self::$duration, 'status' => 'active' ];
		}
	}

	final class Staff_Repository {
		public static function find( int $id ): array {
			return [ 'status' => 'active' ];
		}
	}
}

namespace Bookingistic\Helpers {
	final class Date_Time {
		public static function utc(): \DateTimeZone {
			return new \DateTimeZone( 'UTC' );
		}
		public static function site_timezone(): \DateTimeZone {
			return new \DateTimeZone( 'Asia/Kathmandu' );
		}
		public static function from_utc( string $value, \DateTimeZone $zone ): \DateTimeImmutable {
			return ( new \DateTimeImmutable( $value, self::utc() ) )->setTimezone( $zone );
		}
	}
}

namespace Bookingistic\Booking {
	final class Availability_Engine {
		public static bool $blocked = false;
		public static array $last = [];
		public static function for_service_date( int $service, string $date, int $staff, string $zone, int $exclude ): array {
			self::$last = [ $service, $date, $staff, $zone, $exclude ];
			return [ 'slots' => self::$blocked ? [] : [ [ 'start_utc' => $GLOBALS['new_start'] ], [ 'start_utc' => $GLOBALS['old_start'] ] ] ];
		}
	}
	final class Booking_Validator {
		public static bool $blocked = false;
		public static function validate_slot( int $service, string $start, int $staff, int $exclude ) {
			if ( [ 8, $GLOBALS['new_start'], 5, 42 ] !== [ $service, $start, $staff, $exclude ] ) {
				throw new \LogicException( 'Unexpected validation payload.' );
			}
			return self::$blocked ? new \WP_Error( 'slot_taken' ) : [ 'end_utc' => $GLOBALS['new_end'] ];
		}
	}
}

namespace {
	use Bookingistic\Booking\Availability_Engine;
	use Bookingistic\Booking\Booking_Validator;
	use Bookingistic\Booking\Calendar_Reschedule;
	use Bookingistic\Database\Booking_Repository;
	use Bookingistic\Database\Service_Repository;

	define( 'ABSPATH', __DIR__ );
	define( 'MINUTE_IN_SECONDS', 60 );
	function __( $text, $domain ) { return $text; }
	function get_option( $key, $default ) { return $default; }
	function wp_date( $format, $timestamp, $zone ) { return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $zone )->format( $format ); }
	function is_wp_error( $value ) { return $value instanceof WP_Error; }
	function do_action( $tag, ...$args ) { Booking_Repository::$calls[] = [ 'event', $tag ]; }
	class WP_Error {
		public string $code;
		public function __construct( $code, ...$args ) { $this->code = $code; }
	}
	function ck( $ok, $label ) {
		if ( ! $ok ) throw new RuntimeException( 'FAIL: ' . $label );
		echo '  PASS: ' . $label . PHP_EOL;
	}

	require dirname( __DIR__, 2 ) . '/includes/Booking/Calendar_Reschedule.php';
	$day = ( new DateTimeImmutable( '+3 days', new DateTimeZone( 'Asia/Kathmandu' ) ) )->format( 'Y-m-d' );
	$utc = static fn( string $time ): string => ( new DateTimeImmutable( "$day $time", new DateTimeZone( 'Asia/Kathmandu' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	$old_start = $utc( '02:15:00' );
	$old_end   = $utc( '02:45:00' );
	$new_start = $utc( '03:15:00' );
	$new_end   = $utc( '03:45:00' );

	function reset_fixture(): void {
		Booking_Repository::$booking = [
			'id' => 42, 'staff_id' => 5, 'service_id' => 8, 'customer_id' => 3, 'status' => 'confirmed',
			'start_datetime' => $GLOBALS['old_start'], 'end_datetime' => $GLOBALS['old_end'], 'payment_status' => 'paid',
		];
		Booking_Repository::$locked_read = Booking_Repository::$booking;
		Booking_Repository::$calls = [];
		Booking_Repository::$allow_begin = Booking_Repository::$allow_commit = true;
		Booking_Validator::$blocked = Availability_Engine::$blocked = false;
		Service_Repository::$duration = 30;
	}
	$move = static fn(): mixed => Calendar_Reschedule::apply( 42, $GLOBALS['old_start'], $GLOBALS['new_start'] );
	$steps = static fn(): array => array_column( Booking_Repository::$calls, 0 );

	reset_fixture();
	$preview = Calendar_Reschedule::slots( 42, $day );
	ck( 'Asia/Kathmandu' === $preview['timezone'] && str_contains( $preview['slots'][0]['label'], '+05:45' ), 'preview labels the business timezone and offset' );
	ck( [ $new_start ] === array_column( $preview['slots'], 'start_utc' ), 'preview never suggests the original time' );
	ck( [ 8, $day, 5, 'Asia/Kathmandu', 42 ] === Availability_Engine::$last, 'preview excludes only its booking and uses the exact same service and staff' );
	ck( 'calendar_invalid_start' === Calendar_Reschedule::apply( 42, $old_start, '2026-02-31 09:00:00' )->code, 'reject malformed normalized UTC dates' );
	ck( 'calendar_booking_not_found' === Calendar_Reschedule::slots( 5, $day )->code, 'missing booking fails safely' );
	Booking_Repository::$booking['status'] = 'pending';
	ck( 'calendar_booking_changed' === $move()->code && [] === $steps(), 'pending or otherwise ineligible booking is never written' );
	reset_fixture();
	Service_Repository::$duration = 60;
	ck( 'calendar_duration_changed' === $move()->code && [] === $steps(), 'changed service length is not silently applied' );
	reset_fixture();
	Booking_Repository::$locked_read['start_datetime'] = $new_start;
	ck( 'calendar_booking_changed' === $move()->code && [ 'begin', 'fresh', 'rollback' ] === $steps(), 'concurrent move detected from the uncached locked row' );
	reset_fixture();
	Booking_Repository::$locked_read['status'] = 'cancelled';
	ck( 'calendar_booking_changed' === $move()->code && [ 'begin', 'fresh', 'rollback' ] === $steps(), 'cannot reopen a booking cancelled after the dialog loaded' );
	reset_fixture();
	Booking_Validator::$blocked = true;
	ck( 'slot_taken' === $move()->code && [ 'begin', 'fresh', 'rollback' ] === $steps(), 'conflict detected and transaction rolled back' );
	reset_fixture();
	Availability_Engine::$blocked = true;
	ck( 'calendar_slot_unavailable' === $move()->code && [ 'begin', 'fresh', 'rollback' ] === $steps(), 'external busy change blocks the write' );
	reset_fixture();
	Booking_Repository::$allow_begin = false;
	ck( 'calendar_move_unavailable' === $move()->code && [ 'begin' ] === $steps(), 'no write if storage cannot guarantee the lock' );
	reset_fixture();
	Booking_Repository::$allow_commit = false;
	ck( 'calendar_move_unavailable' === $move()->code && [ 'begin', 'fresh', 'update', 'commit', 'rollback' ] === $steps(), 'no notification if commit fails' );
	reset_fixture();
	$success = $move();
	ck( [ 'id' => 42, 'start_utc' => $new_start, 'end_utc' => $new_end, 'status' => 'rescheduled' ] === $success, 'response includes only the changed schedule' );
	ck( [ 'begin', 'fresh', 'update', 'commit', 'event' ] === $steps(), 'one event fires only after commit' );
	ck( [ 'start_datetime', 'end_datetime', 'status' ] === array_keys( Booking_Repository::$calls[2][2] ), 'write cannot mutate payment, customer, staff, service or tokens' );
}
