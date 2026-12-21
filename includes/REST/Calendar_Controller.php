<?php
/**
 * Calendar REST controller — returns bookings within [from, to) as compact events.
 *
 * GET /calendar/events?from=YYYY-MM-DD&to=YYYY-MM-DD[&service_id=&staff_id=&status=]
 *
 * Admin-only. Response shape is FullCalendar-compatible plus extras (status,
 * customer_name, payment_status) for the inline detail modal.
 *
 * @package Bookingistic
 */

namespace Bookingistic\REST;

use Bookingistic\Booking\Calendar_Reschedule;
use Bookingistic\Database\Booking_Repository;
use Bookingistic\Database\Customer_Repository;
use Bookingistic\Database\Service_Repository;
use Bookingistic\Database\Staff_Repository;
use Bookingistic\Helpers\Date_Time;

defined( 'ABSPATH' ) || exit;

class Calendar_Controller {

	public static function register_routes(): void {
		register_rest_route(
			BOOKINGISTIC_REST_NAMESPACE,
			'/calendar/events',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ self::class, 'events' ],
				'permission_callback' => [ REST_Controller::class, 'require_manage' ],
				'args'                => [
					'from'           => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
					'to'             => [ 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
					'service_id'     => [ 'sanitize_callback' => 'absint' ],
					'staff_id'       => [ 'sanitize_callback' => 'absint' ],
					'status'         => [ 'sanitize_callback' => 'sanitize_key' ],
					'payment_status' => [ 'sanitize_callback' => 'sanitize_key' ],
				],
			]
		);
		register_rest_route(
			BOOKINGISTIC_REST_NAMESPACE,
			'/calendar/bookings/(?P<id>\d+)/move',
			[
				[
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => [ self::class, 'move_slots' ],
					'permission_callback' => [ REST_Controller::class, 'require_manage' ],
					'args'                => [
						'date' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					],
				],
				[
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => [ self::class, 'move_booking' ],
					'permission_callback' => [ REST_Controller::class, 'require_manage' ],
					'args'                => [
						'expected_start_utc' => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
						'start_utc'          => [ 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					],
				],
			]
		);
	}

	public static function move_slots( \WP_REST_Request $req ) {
		return rest_ensure_response( Calendar_Reschedule::slots( (int) $req['id'], (string) $req['date'] ) );
	}

	public static function move_booking( \WP_REST_Request $req ) {
		return rest_ensure_response( Calendar_Reschedule::apply( (int) $req['id'], (string) $req['expected_start_utc'], (string) $req['start_utc'] ) );
	}

	public static function events( \WP_REST_Request $req ) {
		$from = (string) $req->get_param( 'from' );
		$to   = (string) $req->get_param( 'to' );

		$zone      = Date_Time::site_timezone();
		$range_min = self::calendar_date( $from, $zone );
		$range_max = self::calendar_date( $to, $zone );
		if ( ! $range_min || ! $range_max || $range_min > $range_max || $range_min->diff( $range_max )->days > 62 ) {
			return new \WP_Error( 'invalid_range', __( 'Invalid date range.', 'bookingistic' ), [ 'status' => 422 ] );
		}

		$args = [
			'from'           => $range_min->setTimezone( Date_Time::utc() )->format( 'Y-m-d H:i:s' ),
			'to'             => $range_max->modify( '+1 day' )->setTimezone( Date_Time::utc() )->modify( '-1 second' )->format( 'Y-m-d H:i:s' ),
			'per_page'       => 500,
			'orderby'        => 'start_datetime',
			'order'          => 'ASC',
			'service_id'     => (int) $req->get_param( 'service_id' ),
			'staff_id'       => (int) $req->get_param( 'staff_id' ),
			'status'         => (string) $req->get_param( 'status' ),
			'payment_status' => (string) $req->get_param( 'payment_status' ),
		];
		$result = Booking_Repository::query( array_filter( $args, static fn( $v ) => $v !== '' && $v !== 0 ) );

		$service_cache  = [];
		$customer_cache = [];
		$staff_cache    = [];
		$events         = [];

		foreach ( $result['items'] as $b ) {
			if ( ! $b['start_datetime'] ) {
				continue;
			}
			$service_cache[ $b['service_id'] ]   ??= Service_Repository::find( (int) $b['service_id'] );
			$customer_cache[ $b['customer_id'] ] ??= Customer_Repository::find( (int) $b['customer_id'] );
			if ( $b['staff_id'] ) {
				$staff_cache[ $b['staff_id'] ] ??= Staff_Repository::find( (int) $b['staff_id'] );
			}

			$service  = $service_cache[ $b['service_id'] ];
			$customer = $customer_cache[ $b['customer_id'] ];
			$staff    = $b['staff_id'] ? $staff_cache[ $b['staff_id'] ] : null;

			$local_start = Date_Time::from_utc( $b['start_datetime'], $zone );
			$time_format = get_option( 'time_format', 'g:i a' ) . ' (P)';
			$local_end   = $b['end_datetime'] ? Date_Time::from_utc( $b['end_datetime'], $zone ) : null;
			$events[] = [
				'id'             => (int) $b['id'],
				'title'          => trim( ( $customer['full_name'] ?? __( 'Unknown', 'bookingistic' ) ) . ' · ' . ( $service['name'] ?? '' ), ' ·' ),
				'start'          => str_replace( ' ', 'T', $b['start_datetime'] ) . 'Z',
				'end'            => $b['end_datetime'] ? str_replace( ' ', 'T', $b['end_datetime'] ) . 'Z' : null,
				'operator_date'  => $local_start->format( 'Y-m-d' ),
				'operator_start' => wp_date( $time_format, $local_start->getTimestamp(), $zone ),
				'operator_end'   => $local_end ? wp_date( $time_format, $local_end->getTimestamp(), $zone ) : '',
				'status'         => $b['status'],
				'payment_status' => $b['payment_status'],
				'service_name'   => $service['name'] ?? '',
				'service_id'     => (int) $b['service_id'],
				'staff_name'     => $staff['name'] ?? '',
				'staff_id'       => (int) $b['staff_id'],
				'customer_name'  => $customer['full_name'] ?? '',
				'customer_email' => $customer['email'] ?? '',
				'customer_id'    => (int) $b['customer_id'],
				'can_reschedule' => Calendar_Reschedule::can_offer( $b ),
				'admin_url'      => admin_url( 'admin.php?page=bookingistic-bookings&view=' . (int) $b['id'] ),
			];
		}

		return rest_ensure_response(
			[
				'from'   => $from,
				'to'     => $to,
				'total'  => count( $events ),
				'events' => $events,
			]
		);
	}
	private static function calendar_date( string $value, \DateTimeZone $timezone ): ?\DateTimeImmutable {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) || ! checkdate( (int) substr( $value, 5, 2 ), (int) substr( $value, 8, 2 ), (int) substr( $value, 0, 4 ) ) ) {
			return null;
		}

		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timezone );
		return $date ?: null;
	}

}
