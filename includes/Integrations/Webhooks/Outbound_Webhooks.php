<?php
/**
 * Async, opt-in outbound booking events.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\Webhooks;

defined( 'ABSPATH' ) || exit;

final class Outbound_Webhooks {

	public const OPTION = 'bookingistic_outbound_webhook';
	public const LOG_OPTION = 'bookingistic_outbound_webhook_log';
	public const CRON_HOOK = 'bookingistic_outbound_webhook_dispatch';

	private const EVENTS = [
		'bookingistic_booking_confirmed'   => 'booking.confirmed',
		'bookingistic_booking_rescheduled' => 'booking.rescheduled',
		'bookingistic_booking_cancelled'   => 'booking.cancelled',
	];
	private const RETRY_SECONDS = [ 60, 300 ];
	private const MAX_AGE_SECONDS = 86400;
	private const LOG_SIZE = 25;

	public static function boot(): void {
		foreach ( self::EVENTS as $hook => $event ) {
			add_action(
				$hook,
				static function ( $booking ) use ( $event ): void {
					if ( is_array( $booking ) ) {
						self::queue( $event, $booking );
					}
				},
				20,
				1
			);
		}
		add_action( self::CRON_HOOK, [ self::class, 'dispatch' ], 10, 3 );
	}

	public static function settings(): array {
		$value = get_option( self::OPTION, [] );
		return is_array( $value ) ? $value : [];
	}

	public static function destination( string $url ): string {
		// Deliberately accept a narrow, absolute URL format. No redirects, port,
		// credentials, fragments, query strings, encoded path, or wildcard hosts.
		if ( strlen( $url ) > 350 || ! preg_match( '~^https://([a-z0-9.-]+)(/[A-Za-z0-9._/-]+)$~D', $url, $matches ) ) {
			return '';
		}
		list( , $host, $path ) = $matches;
		if ( ! preg_match( '~^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$~D', $host )
			|| filter_var( $host, FILTER_VALIDATE_IP )
			|| preg_match( '~(?:^|/)(?:\.|\.\.)(?:/|$)|//~', $path ) ) {
			return '';
		}

		$zapier = 'hooks.zapier.com' === $host && preg_match( '~^/hooks/catch/[0-9]+/[A-Za-z0-9_-]+/(?:silent/)?$~D', $path );
		$hosts  = defined( 'BOOKINGISTIC_WEBHOOK_ALLOWED_HOSTS' ) && is_string( BOOKINGISTIC_WEBHOOK_ALLOWED_HOSTS )
			? array_map( 'trim', explode( ',', BOOKINGISTIC_WEBHOOK_ALLOWED_HOSTS ) )
			: [];
		if ( ! $zapier && ( 'hooks.zapier.com' === $host || ! in_array( $host, $hosts, true ) ) ) {
			return '';
		}
		return $url;
	}

	public static function available_events(): array {
		return array_values( self::EVENTS );
	}

	public static function queue_test(): bool {
		return self::queue( 'booking.test', [] );
	}

	private static function active( array $settings ): bool {
		return ! empty( $settings['enabled'] ) && ! empty( $settings['revision'] )
			&& is_string( $settings['url'] ?? null ) && '' !== self::destination( $settings['url'] );
	}

	private static function uuid( $value ): bool {
		return is_string( $value ) && (bool) preg_match( '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value );
	}

	private static function utc( $raw ): string {
		if ( ! is_string( $raw ) || ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $raw ) ) {
			return '';
		}
		$value = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $raw, new \DateTimeZone( 'UTC' ) );
		return $value && $value->format( 'Y-m-d H:i:s' ) === $raw ? $value->format( 'Y-m-d\TH:i:s\Z' ) : '';
	}

	private static function project( array $booking ): array {
		// Explicit allowlist: no IDs for customers or staff, personal details,
		// notes, amounts, processor information, or identifiable service names.
		$start = self::utc( $booking['start_datetime'] ?? '' );
		$end   = self::utc( $booking['end_datetime'] ?? '' );
		return [
			'id'         => (int) ( $booking['id'] ?? 0 ),
			'service_id' => (int) ( $booking['service_id'] ?? 0 ),
			'start_utc'  => $start ?: null,
			'end_utc'    => $end ?: null,
		];
	}

	private static function queue( string $event, array $booking ): bool {
		$settings = self::settings();
		$is_test  = 'booking.test' === $event;
		if ( ! self::active( $settings ) || ! self::uuid( $settings['revision'] ) || ( ! $is_test && ! in_array( $event, (array) ( $settings['events'] ?? [] ), true ) ) ) {
			return false;
		}

		$record = $is_test ? self::project( [
			'id'             => 0,
			'service_id'     => 0,
			'start_datetime' => '2030-01-02 15:00:00',
			'end_datetime'   => '2030-01-02 15:30:00',
		] ) : self::project( $booking );

		if ( ! $is_test && ( $record['id'] < 1 || $record['service_id'] < 1 ) ) {
			return false;
		}

		$now = time();
		$envelope = [
			'schema_version' => 1,
			'event_id'       => wp_generate_uuid4(),
			'event'          => $event,
			'occurred_at'    => gmdate( 'Y-m-d\TH:i:s\Z', $now ),
			'test'           => $is_test,
			'booking'        => $record,
		];

		$queued = true === wp_schedule_single_event( $now + 1, self::CRON_HOOK, [ $envelope, $settings['revision'], 1 ], true );
		self::record( $envelope, $queued ? 'queued' : 'queue_failed', 0, 0 );
		return $queued;
	}

	public static function dispatch( array $envelope, string $revision, int $attempt ): void {
		$id   = $envelope['event_id'] ?? null;
		$type = $envelope['event'] ?? null;
		if ( ! self::uuid( $id ) || $attempt < 1 || $attempt > 3
			|| ! ( is_string( $type ) && ( 'booking.test' === $type || in_array( $type, self::available_events(), true ) ) ) ) {
			return;
		}
		$settings = self::settings();
		if ( ! self::active( $settings ) || $revision !== $settings['revision'] ) {
			self::record( $envelope, 'settings_changed', $attempt, 0 );
			return;
		}
		$now  = time();
		$time = is_string( $envelope['occurred_at'] ?? null ) ? strtotime( $envelope['occurred_at'] ) : false;
		if ( false === $time || $time > $now + 60 || $time + self::MAX_AGE_SECONDS < $now ) {
			self::record( $envelope, 'expired', $attempt, 0 );
			return;
		}

		$record = is_array( $envelope['booking'] ?? null ) ? $envelope['booking'] : [];
		$to_storage = static function ( $value ): string {
			return is_string( $value ) && preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/D', $value )
				? str_replace( 'T', ' ', substr( $value, 0, -1 ) )
				: '';
		};
		$projected = self::project( [
			'id'             => is_int( $record['id'] ?? null ) ? $record['id'] : 0,
			'service_id'     => is_int( $record['service_id'] ?? null ) ? $record['service_id'] : 0,
			'start_datetime' => $to_storage( $record['start_utc'] ?? null ),
			'end_datetime'   => $to_storage( $record['end_utc'] ?? null ),
		] );
		$body = wp_json_encode( [
			'schema_version' => 1,
			'event_id'       => $id,
			'event'          => $type,
			'occurred_at'    => gmdate( 'Y-m-d\TH:i:s\Z', $time ),
			'test'           => 'booking.test' === $type,
			'booking'        => $projected,
		], JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $body ) || strlen( $body ) > 1024 || ( 'booking.test' !== $type && ( $projected['id'] < 1 || $projected['service_id'] < 1 ) ) ) {
			self::record( $envelope, 'invalid_payload', $attempt, 0 );
			return;
		}

		$result = wp_safe_remote_post(
			$settings['url'],
			[
				'body'                => $body,
				'headers'             => [
					'Content-Type'           => 'application/json',
					'X-Bookingistic-Event'   => $type,
					'X-Bookingistic-Event-Id' => $id,
				],
				'timeout'             => 5,
				'redirection'         => 0,
				'sslverify'           => true,
				'user-agent'          => 'Bookingistic Webhooks/1.0',
				'limit_response_size' => 1024,
			]
		);

		$failed = is_wp_error( $result );
		$code   = $failed ? 0 : (int) wp_remote_retrieve_response_code( $result );
		if ( $code >= 200 && $code <= 299 ) {
			self::record( $envelope, 'delivered', $attempt, $code );
			return;
		}

		if ( isset( self::RETRY_SECONDS[ $attempt - 1 ] ) && ( $failed || 429 === $code || ( $code >= 500 && $code <= 599 ) ) ) {
			$queued = true === wp_schedule_single_event( $now + self::RETRY_SECONDS[ $attempt - 1 ], self::CRON_HOOK, [ $envelope, $revision, $attempt + 1 ], true );
			self::record( $envelope, $queued ? 'retry_queued' : 'queue_failed', $attempt, $code );
			return;
		}

		self::record( $envelope, $failed ? 'network_failed' : 'http_failed', $attempt, $code );
	}

	public static function log(): array {
		$rows = get_option( self::LOG_OPTION, [] );
		return is_array( $rows ) ? array_slice( $rows, 0, self::LOG_SIZE ) : [];
	}

	private static function record( array $envelope, string $state, int $attempt, int $status ): void {
		$rows = array_filter( self::log(), static fn( $row ): bool => is_array( $row ) && ( $row['id'] ?? '' ) !== $envelope['event_id'] );
		array_unshift( $rows, [
			'id'      => $envelope['event_id'],
			'event'   => $envelope['event'],
			'state'   => $state,
			'at'      => time(),
			'attempt' => $attempt,
			'http'    => $status,
		] );
		update_option( self::LOG_OPTION, array_slice( $rows, 0, self::LOG_SIZE ), false );
	}
}
