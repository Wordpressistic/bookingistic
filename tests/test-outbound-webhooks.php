<?php
/**
 * Run the webhook contract in an isolated PHP process.
 *
 * @package Bookingistic
 */

$webhook_command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/outbound-webhooks.php' );
passthru( $webhook_command, $webhook_exit );
t_check( 'Outbound webhook scheduling, delivery and redaction', 0 === $webhook_exit );
