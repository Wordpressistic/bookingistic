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

foreach ( glob( __DIR__ . '/test-*.php' ) as $test_file ) {
	echo '== ' . basename( $test_file ) . " ==\n";
	require $test_file;
}

t_summary();
