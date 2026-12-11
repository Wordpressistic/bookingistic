<?php
/**
 * Operator calendar timezone behavior without WordPress or customer data.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Database {
	class Service_Repository {
		public static function find( int $id ): ?array { return [ 'id' => $id, 'status' => 'active', 'duration_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 10 ]; }
	}
	class Staff_Repository {
		public static function find( int $id ): ?array { return [ 'id' => $id, 'working_hours' => $GLOBALS['timezone_staff_hours'] ?? [], 'days_off' => $GLOBALS['timezone_staff_days_off'] ?? [], 'booking_limit_per_day' => $GLOBALS['timezone_staff_limit'] ?? 0 ]; }
	}
	class Booking_Repository {
		public static function in_range( int $service_id, int $staff_id, string $start, string $end ): array { return []; }
		public static function count_for_staff_day( int $staff_id, string $start, string $end ): int { return $start === ( $GLOBALS['timezone_limited_day_start'] ?? '' ) ? 1 : 0; }
	}
}

namespace {
	if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ ); }
	if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error {
			public function __construct( public string $code = '', public string $message = '' ) {}
		}
	}
	$GLOBALS['bookingistic_test_settings'] = [];
	if ( ! function_exists( 'get_option' ) ) { function get_option( $key, $default = false ) { return 'bookingistic_settings' === $key ? $GLOBALS['bookingistic_test_settings'] : $default; } }
	if ( ! function_exists( 'wp_timezone_string' ) ) { function wp_timezone_string() { return $GLOBALS['timezone_wp_default'] ?? 'UTC'; } }
	function apply_filters( $tag, $value, ...$args ) { return $value; }
	function t_check( string $label, bool $condition ): void {
		$GLOBALS['timezone_assertions'] = ( $GLOBALS['timezone_assertions'] ?? 0 ) + 1;
		if ( $condition ) { echo "PASS: $label\n"; } else { echo "FAIL: $label\n"; $GLOBALS['timezone_failures'] = ( $GLOBALS['timezone_failures'] ?? 0 ) + 1; }
	}

	require_once __DIR__ . '/../../includes/Helpers/Date_Time.php';
	require_once __DIR__ . '/../../includes/Booking/Slot_Generator.php';
	require_once __DIR__ . '/../../includes/Booking/Buffer_Window.php';
	require_once __DIR__ . '/../../includes/Booking/Availability_Engine.php';

	use Bookingistic\Booking\Availability_Engine;

	$GLOBALS['bookingistic_test_settings'] = [
		'timezone'         => 'America/New_York',
		'working_days'     => [ 1, 2, 3, 4, 5 ],
		'working_start'    => '09:00',
		'working_end'      => '17:00',
		'slot_interval'    => 30,
		'min_notice_hours' => 0,
		'max_advance_days' => 5000,
		'holidays'         => [],
	];
	$GLOBALS['timezone_staff_hours'] = [];
	$GLOBALS['timezone_staff_days_off'] = [];
	$GLOBALS['timezone_staff_limit'] = 0;
	$GLOBALS['timezone_wp_default'] = 'UTC';

	function timezone_slot( array $result, string $utc ): ?array {
		foreach ( $result['slots'] as $slot ) {
			if ( $slot['start_utc'] === $utc ) { return $slot; }
		}
		return null;
	}

	$new_york = Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'America/New_York' );
	$dhaka    = Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'Asia/Dhaka' );
	$expected = '2027-01-12 14:00:00';
	t_check( '09:00 New York operator slot is 14:00 UTC', null !== timezone_slot( $new_york, $expected ) );
	t_check( 'same instant is presented as 20:00 Dhaka', '2027-01-12 20:00' === timezone_slot( $dhaka, $expected )['start_local'] );
	t_check( 'customer day that begins at Dhaka midnight includes intersecting operator hours', null !== timezone_slot( Availability_Engine::for_service_date( 7, '2027-01-13', 3, 'Asia/Dhaka' ), '2027-01-12 18:00:00' ) );

	$GLOBALS['bookingistic_test_settings']['holidays'] = [ '2027-01-12' ];
	$holiday_result = Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'Asia/Dhaka' );
	t_check( 'operator holiday excludes that operator date while retaining intersecting prior-day hours', null === timezone_slot( $holiday_result, '2027-01-12 14:00:00' ) && null !== timezone_slot( $holiday_result, '2027-01-11 18:00:00' ) );
	$GLOBALS['bookingistic_test_settings']['holidays'] = [];
	$GLOBALS['timezone_staff_hours'] = [ 'start' => '10:00', 'end' => '11:00', 'days' => [ 2 ] ];
	$staff_hours = Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'America/New_York' );
	t_check( 'staff override uses operator-local weekday and hours', '2027-01-12 15:00:00' === $staff_hours['slots'][0]['start_utc'] );
	$GLOBALS['timezone_staff_hours'] = [];
	$GLOBALS['timezone_staff_days_off'] = [ '2027-01-12' ];
	t_check( 'staff day off is evaluated on the operator calendar', [] === Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'America/New_York' )['slots'] );
	$GLOBALS['timezone_staff_days_off'] = [];
	$GLOBALS['timezone_staff_limit'] = 1;
	$GLOBALS['timezone_limited_day_start'] = '2027-01-12 05:00:00';
	$daily_limit = Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'Asia/Dhaka' );
	t_check( 'staff daily limit applies to operator date but keeps intersecting prior operator day', null === timezone_slot( $daily_limit, '2027-01-12 14:00:00' ) && null !== timezone_slot( $daily_limit, '2027-01-11 18:00:00' ) );
	$GLOBALS['timezone_staff_limit'] = 0;
	$GLOBALS['timezone_limited_day_start'] = '';

	$before_spring = Availability_Engine::for_service_date( 7, '2027-03-08', 3, 'America/New_York' );
	$after_spring  = Availability_Engine::for_service_date( 7, '2027-03-15', 3, 'America/New_York' );
	$after_fall    = Availability_Engine::for_service_date( 7, '2027-11-01', 3, 'America/New_York' );
	t_check( 'spring DST changes 09:00 operator slot from 14:00 to 13:00 UTC', null !== timezone_slot( $before_spring, '2027-03-08 14:00:00' ) && null !== timezone_slot( $after_spring, '2027-03-15 13:00:00' ) );
	t_check( 'fall DST restores 09:00 operator slot to 14:00 UTC', null !== timezone_slot( $after_fall, '2027-11-01 14:00:00' ) );
	$fall_slots = \Bookingistic\Booking\Slot_Generator::for_day( '2027-11-07', '00:00', '04:00', 30, 0, 0, 30, new \DateTimeZone( 'America/New_York' ) );
	$fall_ones = array_values( array_filter( $fall_slots, static function ( $slot ) { return '2027-11-07 01:00' === $slot['start_local']; } ) );
	t_check( 'fall-back repeated operator hour produces two distinct UTC slots', 2 === count( $fall_ones ) && $fall_ones[0]['start_utc'] !== $fall_ones[1]['start_utc'] );
	$spring_slots = \Bookingistic\Booking\Slot_Generator::for_day( '2027-03-14', '00:00', '04:00', 30, 0, 0, 30, new \DateTimeZone( 'America/New_York' ) );
	t_check( 'spring-forward operator schedule contains no nonexistent 02:xx local slots', [] === array_values( array_filter( $spring_slots, static function ( $slot ) { return str_contains( $slot['start_local'], ' 02:' ); } ) ) );
	t_check( 'invalid visitor timezone safely falls back to operator zone', 'America/New_York' === Availability_Engine::for_service_date( 7, '2027-01-12', 3, 'Invalid/Timezone' )['timezone'] );
	t_check( 'booking confirmation accepts a scheduled 09:00 New York instant', Availability_Engine::is_scheduled_start( [ 'duration_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 10 ], $expected, 3 ) );
	t_check( 'booking confirmation rejects an unscheduled operator-hour instant', ! Availability_Engine::is_scheduled_start( [ 'duration_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 10 ], '2027-01-12 13:00:00', 3 ) );
	$GLOBALS['timezone_staff_limit'] = 1;
	$GLOBALS['timezone_limited_day_start'] = '2027-01-12 05:00:00';
	t_check( 'booking confirmation enforces staff daily limit in operator timezone', ! Availability_Engine::is_scheduled_start( [ 'duration_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 10 ], $expected, 3 ) );
	$GLOBALS['timezone_staff_limit'] = 0;
	$GLOBALS['timezone_limited_day_start'] = '';
	$GLOBALS['bookingistic_test_settings']['timezone'] = 'Invalid/Operator';
	$GLOBALS['timezone_wp_default'] = 'America/Chicago';
	$invalid_operator_zone = Availability_Engine::for_service_date( 7, '2027-01-12', 3 );
	t_check( 'invalid operator timezone falls back to WordPress timezone', 'America/Chicago' === $invalid_operator_zone['timezone'] && null !== timezone_slot( $invalid_operator_zone, '2027-01-12 15:00:00' ) );
	echo 'Timezone assertions: ' . (int) $GLOBALS['timezone_assertions'] . "\n";
	exit( ! empty( $GLOBALS['timezone_failures'] ) ? 1 : 0 );
}
