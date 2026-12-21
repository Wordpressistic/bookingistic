<?php
/**
 * Standalone test runner — no WordPress install required.
 * Usage: php tests/run-all.php
 *
 * @package Bookingistic
 */

require __DIR__ . '/bootstrap.php';

// Run operator-timezone repository stubs in isolation from other test fixtures.
$timezone_command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/operator-timezone-availability.php' );
passthru( $timezone_command, $timezone_exit );
if ( 0 !== $timezone_exit ) {
	exit( $timezone_exit );
}

// Isolate the calendar transaction model from the other repository stubs.
$calendar_command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/calendar-reschedule.php' );
passthru( $calendar_command, $calendar_exit );
if ( 0 !== $calendar_exit ) {
	exit( $calendar_exit );
}

// Isolate service import repository writes from other migration fixtures.
$migration_command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/service-csv-import.php' );
passthru( $migration_command, $migration_exit );
if ( 0 !== $migration_exit ) {
	exit( $migration_exit );
}

foreach ( glob( __DIR__ . '/test-*.php' ) as $test_file ) {
	echo '== ' . basename( $test_file ) . " ==\n";
	require $test_file;
}

t_summary();
