<?php
/**
 * Check that the reminder window still includes moved appointments.
 *
 * @package Bookingistic
 */

$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/rescheduled-reminder-query.php' );
passthru( $command, $rescheduled_reminder_exit );
t_check( 'unsent rescheduled bookings remain in the existing reminder window', 0 === $rescheduled_reminder_exit );
