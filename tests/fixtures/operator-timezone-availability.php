<?php
/**
 * Operator calendar timezone behavior without WordPress or customer data.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Database {
	class Service_Repository {
		public static function find( int $id ): ?array {
			return 999 === $id ? null : [ 'id' => $id, 'status' => 8 === $id ? 'inactive' : 'active', 'duration_minutes' => 30, 'buffer_before' => 0, 'buffer_after' => 10 ];
		}
		public static function all( array $args ): array {
			$GLOBALS['ability_service_query'] = $args;
			return [
				[ 'id' => '7', 'status' => 'active', 'name' => 'Consultation', 'duration_minutes' => '30', 'internal' => 'do not expose' ],
				[ 'id' => '8', 'status' => 'inactive', 'name' => 'Hidden', 'duration_minutes' => '30' ],
				[ 'id' => '9', 'status' => 'active', 'name' => 'Follow-up', 'duration_minutes' => '15' ],
			];
		}
	}
	class Staff_Repository {
		public static function find( int $id ): ?array { return [ 'id' => $id, 'working_hours' => $GLOBALS['timezone_staff_hours'] ?? [], 'days_off' => $GLOBALS['timezone_staff_days_off'] ?? [], 'booking_limit_per_day' => $GLOBALS['timezone_staff_limit'] ?? 0 ]; }
	}
	class Booking_Repository {
		public static function in_range( int $service_id, int $staff_id, string $start, string $end ): array { return $GLOBALS['ability_bookings'] ?? []; }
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
	if ( ! function_exists( 'get_option' ) ) { function get_option( $key, $default = false ) { return 'bookingistic_settings' === $key ? $GLOBALS['bookingistic_test_settings'] : ( $GLOBALS['ability_test_options'][ $key ] ?? $default ); } }
	if ( ! function_exists( 'wp_timezone_string' ) ) { function wp_timezone_string() { return $GLOBALS['timezone_wp_default'] ?? 'UTC'; } }
	function apply_filters( $tag, $value, ...$args ) {
		if ( 'bookingistic_available_slots' === $tag && ! empty( $GLOBALS['ability_extra_slot_fields'] ) ) {
			$value = array_map( static fn( array $slot ): array => $slot + [ 'customer_email' => 'discard@example.test' ], $value );
			$value[] = [ 'start_utc' => '2027-02-30 14:00:00', 'end_utc' => '2027-02-30 14:30:00' ];
		}
		return $value;
	}
	function __( $message, $domain ) { return $message; }
	function is_wp_error( $value ) { return $value instanceof WP_Error; }
	function sanitize_text_field( $value ) { return strip_tags( $value ); }
	function is_user_logged_in() { return $GLOBALS['ability_logged_in'] ?? false; }
	function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['ability_caps'] ?? [], true ); }
	function add_action( $hook, $callback ) { $GLOBALS['ability_hooks'][ $hook ] = $callback; }
	function wp_register_ability_category( $name, $config ) { $GLOBALS['ability_category'][ $name ] = $config; }
	function wp_register_ability( $name, $config ) { $GLOBALS['ability_registry'][ $name ] = $config; }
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
	require_once __DIR__ . '/../../includes/Core/Capabilities.php';
	require_once __DIR__ . '/../../includes/Integrations/AI/Read_Only_Abilities.php';
	$abilities = \Bookingistic\Integrations\AI\Read_Only_Abilities::class;
	$abilities::boot();
	t_check( 'AI abilities are disabled by default', empty( $GLOBALS['ability_hooks'] ) );
	$GLOBALS['ability_test_options'][ $abilities::OPTION ] = true;
	$abilities::boot();
	t_check( 'Unexpected persisted option cannot opt in', empty( $GLOBALS['ability_hooks'] ) );
	$GLOBALS['ability_test_options'][ $abilities::OPTION ] = 'yes';
	$abilities::boot();
	t_check( 'The saved per-site option activates the dedicated adapter hook', isset( $GLOBALS['ability_hooks']['mcp_adapter_init'] ) );
	$GLOBALS['ability_hooks'] = [];
	$GLOBALS['ability_test_options'][ $abilities::OPTION ] = 'no';
	define( 'BOOKINGISTIC_ENABLE_AI_ABILITIES', true );
	$abilities::boot();
	t_check( 'An explicit true constant overrides a disabled admin option', isset( $GLOBALS['ability_hooks']['mcp_adapter_init'] ) );
	call_user_func( $GLOBALS['ability_hooks']['wp_abilities_api_categories_init'] );
	call_user_func( $GLOBALS['ability_hooks']['wp_abilities_api_init'] );
	$registered = $GLOBALS['ability_registry'];
	t_check( 'only two read-only abilities are registered', [ 'bookingistic/list-services', 'bookingistic/get-availability' ] === array_keys( $registered ) && isset( $GLOBALS['ability_category']['bookingistic'] ) );
	foreach ( $registered as $name => $ability ) {
		t_check( "$name is read-only and MCP-discoverable, not registered for core REST", true === $ability['meta']['annotations']['readonly'] && true === $ability['meta']['mcp']['public'] && false === $ability['meta']['show_in_rest'] );
		t_check( "$name rejects unknown input properties", false === $ability['input_schema']['additionalProperties'] );
	}
	t_check( 'omitted service-list arguments use the core empty-object default', [] === $registered['bookingistic/list-services']['input_schema']['default'] );
	$permission = $registered['bookingistic/list-services']['permission_callback'];
	t_check( 'anonymous callers fail permission', ! call_user_func( $permission ) );
	$GLOBALS['ability_logged_in'] = true;
	t_check( 'signed in without the booking capability still fails', ! call_user_func( $permission ) );
	$GLOBALS['ability_caps'] = [ 'view_bookingistic' ];
	t_check( 'the existing Bookingistic view capability permits reads', call_user_func( $permission ) );
	$GLOBALS['bookingistic_test_settings']['timezone']      = 'America/New_York';
	$GLOBALS['bookingistic_test_settings']['working_start'] = '14:00';
	$GLOBALS['bookingistic_test_settings']['working_end']   = '16:00';

	$list = $registered['bookingistic/list-services']['execute_callback'];
	$page = call_user_func( $list, [ 'limit' => 1 ] );
	t_check( 'services query and output contain only active, projected service fields', [ 'status' => 'active' ] === $GLOBALS['ability_service_query'] && [ [ 'id' => 7, 'name' => 'Consultation', 'duration_minutes' => 30 ] ] === $page['services'] && true === $page['has_more'] );
	$next = call_user_func( $list, [ 'offset' => 1, 'limit' => 1 ] );
	t_check( 'service pagination skips inactive rows', 9 === $next['services'][0]['id'] && false === $next['has_more'] );
	$get = $registered['bookingistic/get-availability']['execute_callback'];
	$input = [ 'service_id' => 7, 'date' => '2027-01-12' ];
	$engine = Availability_Engine::for_service_date( 7, $input['date'] );
	$GLOBALS['ability_extra_slot_fields'] = true;
	$available = call_user_func( $get, $input );
	$first = $available['slots'][0];
	t_check( 'first open slot matches the guest engine and preserves local offset', '2027-01-12T14:00:00-05:00' === $first['start'] && $engine['slots'][0]['start_utc'] === gmdate( 'Y-m-d H:i:s', strtotime( $first['start'] ) ) );
	t_check( 'filtered rows cannot leak extra fields or malformed timestamps', [ 'start', 'end' ] === array_keys( $first ) && count( $engine['slots'] ) === count( $available['slots'] ) );

	$GLOBALS['ability_bookings'] = [ [ 'start_datetime' => '2027-01-12 19:00:00', 'end_datetime' => '2027-01-12 19:30:00' ] ];
	$shifted = call_user_func( $get, $input );
	t_check( 'existing booking shifts the next opening without changing fixture records', '2027-01-12T14:30:00-05:00' === $shifted['slots'][0]['start'] && 1 === count( $GLOBALS['ability_bookings'] ) );
	$GLOBALS['bookingistic_test_settings']['holidays'] = [ '2027-01-12' ];
	t_check( 'closed days return an empty result without fabricated slots', [] === call_user_func( $get, $input )['slots'] );
	t_check( 'inactive services are rejected', 'service_not_found' === call_user_func( $get, [ 'service_id' => 8, 'date' => '2027-01-12' ] )->code );
	t_check( 'invalid calendar dates are rejected', 'invalid_date' === call_user_func( $get, [ 'service_id' => 7, 'date' => '2027-02-30' ] )->code );

	echo 'Timezone and ability assertions: ' . (int) $GLOBALS['timezone_assertions'] . "\n";
	exit( ! empty( $GLOBALS['timezone_failures'] ) ? 1 : 0 );
}
