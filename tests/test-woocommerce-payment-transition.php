<?php
/**
 * Run WooCommerce lifecycle callbacks in an isolated PHP process.
 *
 * @package Bookingistic
 */

$woocommerce_command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/woocommerce-payment-transition.php' );
passthru( $woocommerce_command, $woocommerce_exit );
t_check( 'WooCommerce order callbacks announce only real booking confirmations', 0 === $woocommerce_exit );
