<?php
/**
 * Reminder selection regression for confirmed bookings moved to a new time.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Database {
	final class Tables {
		public static function bookings_table(): string {
			return 'fixture_bookings';
		}
	}
}

namespace {
	use Bookingistic\Database\Booking_Repository;
	define( 'ABSPATH', __DIR__ );
	define( 'ARRAY_A', 'ARRAY_A' );

	function current_time( string $kind, bool $gmt ): string {
		if ( 'mysql' !== $kind || ! $gmt ) {
			throw new RuntimeException( 'Unexpected fixture date arguments.' );
		}
		return '2026-12-21 15:00:00';
	}

	$wpdb = new class() {
		public bool $queried = false;
		public function prepare( string $sql, $table, $window, $now, $limit ): string {
			if ( 'fixture_bookings' !== $table || '2026-12-22 15:00:00' !== $window || '2026-12-21 15:00:00' !== $now || 50 !== $limit ) {
				throw new RuntimeException( 'Reminder bounds changed.' );
			}

			if ( ! str_contains( $sql, "status IN ('pending','confirmed','rescheduled')" ) || ! str_contains( $sql, 'reminder_sent_at IS NULL' ) ) {
				throw new RuntimeException( 'Moved unsent bookings must be eligible without re-sending completed reminders.' );
			}
			$this->queried = true;
			return $sql;
		}
		public function get_results( string $sql, string $format ): array {
			return [];
		}
	};

	require dirname( __DIR__, 2 ) . '/includes/Database/Booking_Repository.php';
	if ( [] !== Booking_Repository::due_reminders() || ! $wpdb->queried ) {
		throw new RuntimeException( 'Reminder selector was not executed.' );
	}
}
