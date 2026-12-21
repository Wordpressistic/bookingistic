<?php
/**
 * Optional, capability-gated WordPress abilities for booking discovery.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\AI;

use Bookingistic\Booking\Availability_Engine;
use Bookingistic\Core\Capabilities;
use Bookingistic\Database\Service_Repository;
use Bookingistic\Helpers\Date_Time;

defined( 'ABSPATH' ) || exit;

final class Read_Only_Abilities {

	public const CATEGORY     = 'bookingistic';
	public const SERVICES     = 'bookingistic/list-services';
	public const AVAILABILITY = 'bookingistic/get-availability';

	public const OPTION = 'bookingistic_ai_abilities_enabled';

	/** The constant is an explicit site-operator override, including false. */
	public static function is_enabled(): bool {
		if ( defined( 'BOOKINGISTIC_ENABLE_AI_ABILITIES' ) ) {
			return true === constant( 'BOOKINGISTIC_ENABLE_AI_ABILITIES' );
		}
		return 'yes' === get_option( self::OPTION, 'no' );
	}

	public static function is_supported(): bool {
		return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' );
	}

	public static function boot(): void {
		if ( ! self::is_enabled() || ! self::is_supported() ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', [ self::class, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ self::class, 'register_abilities' ] );
		add_action( 'mcp_adapter_init', [ Read_Only_Server::class, 'register' ] );
	}

	public static function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			[
				'label'       => __( 'Bookingistic', 'bookingistic' ),
				'description' => __( 'Read active booking services and available times.', 'bookingistic' ),
			]
		);
	}

	public static function register_abilities(): void {
		$shared = [
			'category'            => self::CATEGORY,
			'permission_callback' => [ self::class, 'can_read' ],
			'meta'                => [
				'public'       => false,
				'show_in_rest' => false,
				'mcp'          => [ 'public' => true, 'type' => 'tool' ],
				'annotations'  => [ 'readonly' => true, 'destructive' => false, 'idempotent' => true ],
			],
		];

		wp_register_ability(
			self::SERVICES,
			$shared + [
				'label'            => __( 'List active booking services', 'bookingistic' ),
				'description'      => __( 'Lists active Bookingistic services with their IDs, names, and durations, plus the business timezone.', 'bookingistic' ),
				'input_schema'     => self::object_schema( [
					'offset' => [ 'type' => 'integer', 'minimum' => 0, 'default' => 0 ],
					'limit'  => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20 ],
				] ) + [ 'default' => [] ],
				'output_schema'    => self::object_schema( [
					'timezone' => [ 'type' => 'string' ],
					'has_more' => [ 'type' => 'boolean' ],
					'services' => [
						'type'  => 'array',
						'items' => self::object_schema( [
							'id'               => [ 'type' => 'integer' ],
							'name'             => [ 'type' => 'string' ],
							'duration_minutes' => [ 'type' => 'integer' ],
						], [ 'id', 'name', 'duration_minutes' ] ),
					],
				], [ 'timezone', 'has_more', 'services' ] ),
				'execute_callback' => [ self::class, 'list_services' ],
			]
		);

		wp_register_ability(
			self::AVAILABILITY,
			$shared + [
				'label'            => __( 'Check booking availability', 'bookingistic' ),
				'description'      => __( 'Reads available times for one active service on a YYYY-MM-DD date in the business timezone. Does not reserve a slot.', 'bookingistic' ),
				'input_schema'     => self::object_schema( [
					'service_id' => [ 'type' => 'integer', 'minimum' => 1 ],
					'date'       => [ 'type' => 'string', 'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' ],
				], [ 'service_id', 'date' ] ),
				'output_schema'    => self::object_schema( [
					'service_id' => [ 'type' => 'integer' ],
					'date'       => [ 'type' => 'string' ],
					'timezone'   => [ 'type' => 'string' ],
					'slots'      => [
						'type'  => 'array',
						'items' => self::object_schema( [
							'start' => [ 'type' => 'string', 'format' => 'date-time' ],
							'end'   => [ 'type' => 'string', 'format' => 'date-time' ],
						], [ 'start', 'end' ] ),
					],
				], [ 'service_id', 'date', 'timezone', 'slots' ] ),
				'execute_callback' => [ self::class, 'get_availability' ],
			]
		);
	}

	public static function can_read(): bool {
		return is_user_logged_in() && current_user_can( Capabilities::VIEW );
	}

	public static function list_services( ?array $input = null ): array {
		$offset = max( 0, (int) ( $input['offset'] ?? 0 ) );
		$limit  = min( 50, max( 1, (int) ( $input['limit'] ?? 20 ) ) );
		$active = array_values( array_filter(
			Service_Repository::all( [ 'status' => 'active' ] ),
			static fn( array $row ): bool => 'active' === $row['status']
		) );
		$page   = array_slice( $active, $offset, $limit + 1 );

		return [
			'timezone' => Date_Time::site_timezone()->getName(),
			'has_more' => count( $page ) > $limit,
			'services' => array_map(
				static fn( array $row ): array => [
					'id'               => (int) $row['id'],
					'name'             => sanitize_text_field( $row['name'] ),
					'duration_minutes' => (int) $row['duration_minutes'],
				],
				array_slice( $page, 0, $limit )
			),
		];
	}

	/** @return array|\WP_Error */
	public static function get_availability( array $input ) {
		$service_id = (int) ( $input['service_id'] ?? 0 );
		$date       = (string) ( $input['date'] ?? '' );
		$timezone   = Date_Time::site_timezone();
		// Match the guest availability route without passing an arbitrary staff ID.
		$result = Availability_Engine::for_service_date( $service_id, $date, 0, $timezone->getName() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$slots = [];
		foreach ( $result['slots'] as $slot ) {
			// Existing availability filters may add fields. Project only known timestamps.
			$start = self::parse_utc( $slot['start_utc'] ?? null );
			$end   = self::parse_utc( $slot['end_utc'] ?? null );
			if ( ! $start || ! $end || $end <= $start ) {
				continue;
			}
			$slots[] = [
				'start' => $start->setTimezone( $timezone )->format( DATE_RFC3339 ),
				'end'   => $end->setTimezone( $timezone )->format( DATE_RFC3339 ),
			];
		}

		return [
			'service_id' => $service_id,
			'date'       => $date,
			'timezone'   => $timezone->getName(),
			'slots'      => $slots,
		];
	}

	private static function parse_utc( $value ): ?\DateTimeImmutable {
		if ( ! is_string( $value ) || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return null;
		}
		$time = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, Date_Time::utc() );
		return $time && $value === $time->format( 'Y-m-d H:i:s' ) ? $time : null;
	}

	private static function object_schema( array $properties, array $required = [] ): array {
		$schema = [ 'type' => 'object', 'properties' => $properties, 'additionalProperties' => false ];
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}
}
