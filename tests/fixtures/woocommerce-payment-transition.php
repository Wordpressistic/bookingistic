<?php
/**
 * Verify WooCommerce callbacks using real repository methods and in-memory WP/SQL shims.
 *
 * No WordPress install, WooCommerce payment provider, network or live data.
 *
 * @package Bookingistic
 */

use Bookingistic\Integrations\WooCommerce\WooCommerce_Integration;

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['hooks']         = [];
$GLOBALS['confirmations'] = [];
$GLOBALS['cancellations'] = 0;
$GLOBALS['orders']        = [];
$GLOBALS['auto_complete'] = false;

function add_action( $name, $function, $priority = 10, $accepted_args = 1 ): void {
	$GLOBALS['hooks'][ $name ][] = [ $function, $accepted_args ];
}
function do_action( $name, ...$args ): void {
	foreach ( $GLOBALS['hooks'][ $name ] ?? [] as [ $function, $accepted_args ] ) {
		$function( ...array_slice( $args, 0, $accepted_args ) );
	}
}
function add_filter( ...$args ): void {}
function __( $text, $domain = 'default' ): string { return $text; }
function wc_get_order( $id ): ?Woo_Test_Order { return $GLOBALS['orders'][ $id ] ?? null; }
function get_option( $name, $default = false ) {
	return 'bookingistic_integrations' === $name ? [ 'woocommerce' => [ 'auto_complete_virtual' => $GLOBALS['auto_complete'] ] ] : $default;
}
function current_time( $type, $gmt = false ): string { return '2026-12-21 12:00:00'; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_cache_get_last_changed( $group ): string { return (string) ( $GLOBALS['cache_versions'][ $group ] ?? 0 ); }
function wp_cache_get( $key, $group, $force = false, &$found = null ) {
	$found = array_key_exists( $key, $GLOBALS['cache'][ $group ] ?? [] );
	return $GLOBALS['cache'][ $group ][ $key ] ?? false;
}
function wp_cache_set( $key, $value, $group ): void { $GLOBALS['cache'][ $group ][ $key ] = $value; }
function wp_cache_delete( $key, $group ): void {
	unset( $GLOBALS['cache'][ $group ][ $key ] );
	if ( 'last_changed' === $key ) {
		$GLOBALS['cache_versions'][ $group ] = ( $GLOBALS['cache_versions'][ $group ] ?? 0 ) + 1;
	}
}

final class Woo_Test_Order {
	public function __construct( public int $id, public int $booking_id, public string $status = 'processing' ) {}
	public function get_meta( $key ): int { return '_bookingistic_booking_id' === $key ? $this->booking_id : 0; }
	public function get_status(): string { return $this->status; }
	public function update_status( string $status, string $note = '' ): void {
		$this->status = $status;
		do_action( 'woocommerce_order_status_' . $status, $this->id );
	}
}

final class Woo_Test_Wpdb {
	public string $prefix = 'wp_';
	public array $rows = [];
	public bool $cancel_before_conditional_write = false;
	public bool $fail_conditional_write = false;

	public function prepare( $sql, ...$parameters ): array {
		return [ $sql, $parameters ];
	}

	public function get_row( array $query, $output ): ?array {
		return $this->rows[ $query[1][1] ] ?? null;
	}

	public function update( $table, array $values, array $where, $formats = null, $where_formats = null ) {
		if ( 'wp_bookingistic_bookings' !== $table ) {
			throw new RuntimeException( 'Unexpected write table: ' . $table );
		}
		$id = $where['id'];
		if ( isset( $where['status'] ) ) {
			if ( $this->fail_conditional_write ) {
				return false;
			}
			if ( $this->cancel_before_conditional_write ) {
				$this->rows[ $id ]['status'] = 'cancelled';
				$this->cancel_before_conditional_write = false;
			}
		}
		if ( ! isset( $this->rows[ $id ] ) ) {
			return 0;
		}
		foreach ( $where as $column => $value ) {
			if ( $this->rows[ $id ][ $column ] !== $value ) {
				return 0;
			}
		}
		$updated = array_replace( $this->rows[ $id ], $values );
		$changed = $updated !== $this->rows[ $id ];
		$this->rows[ $id ] = $updated;
		return $changed ? 1 : 0;
	}
}

$root = dirname( __DIR__, 2 );
require $root . '/includes/Database/Cache.php';
require $root . '/includes/Database/Tables.php';
require $root . '/includes/Database/Booking_Repository.php';
require $root . '/includes/Integrations/Integration_Base.php';
require $root . '/includes/Integrations/WooCommerce/WooCommerce_Integration.php';

$wpdb = new Woo_Test_Wpdb();
$woo  = new WooCommerce_Integration();
$woo->boot();
add_action(
	'bookingistic_booking_confirmed',
	static function ( $booking ) {
		$GLOBALS['confirmations'][] = $booking;
	}
);
add_action(
	'bookingistic_booking_cancelled',
	static function () {
		++$GLOBALS['cancellations'];
	}
);

function woo_fixture( int $id, string $status ): Woo_Test_Order {
	global $wpdb;
	$wpdb->rows[ $id ] = [
		'id'             => $id,
		'status'         => $status,
		'payment_status' => 'pending',
		'service_id'     => 1,
		'staff_id'       => 0,
		'customer_id'    => 1,
		'payment_amount' => 25,
		'legacy_post_id' => null,
	];
	$order = new Woo_Test_Order( $id, $id );
	$GLOBALS['orders'][ $id ] = $order;
	return $order;
}

$assertions = 0;
$failures = 0;
function woo_check( string $message, bool $condition ): void {
	++$GLOBALS['assertions'];
	$GLOBALS['failures'] += $condition ? 0 : 1;
	echo ( $condition ? 'PASS: ' : 'FAIL: ' ) . $message . "\n";
}

$order = woo_fixture( 1, 'pending' );
$order->update_status( 'processing' );
woo_check( 'processing promotes the pending booking and records payment', 'confirmed' === $wpdb->rows[1]['status'] && 'paid' === $wpdb->rows[1]['payment_status'] );
woo_check( 'event sees the transitioned booking, not the primed cached pending row', 1 === count( $GLOBALS['confirmations'] ) && 'confirmed' === ( $GLOBALS['confirmations'][0]['status'] ?? null ) && 'paid' === ( $GLOBALS['confirmations'][0]['payment_status'] ?? null ) );
$order->update_status( 'completed' );
woo_check( 'separate completed notification cannot re-confirm', 1 === count( $GLOBALS['confirmations'] ) );

$GLOBALS['auto_complete'] = true;
$order = woo_fixture( 2, 'pending' );
$order->update_status( 'processing' );
woo_check( 'Woo auto-completion still runs, including the nested completed callback', 'completed' === $order->get_status() );
woo_check( 'only one confirmation is announced across nested callbacks', 2 === count( $GLOBALS['confirmations'] ) && 2 === ( $GLOBALS['confirmations'][1]['id'] ?? null ) );

$order = woo_fixture( 3, 'cancelled' );
$order->update_status( 'processing' );
woo_check( 'late payment is recorded without reopening an already cancelled booking', 'cancelled' === $wpdb->rows[3]['status'] && 'paid' === $wpdb->rows[3]['payment_status'] && 2 === count( $GLOBALS['confirmations'] ) );

$order = woo_fixture( 4, 'pending' );
$wpdb->cancel_before_conditional_write = true;
$order->update_status( 'completed' );
woo_check( 'cancellation between read and write wins over confirmation', 'cancelled' === $wpdb->rows[4]['status'] && 'paid' === $wpdb->rows[4]['payment_status'] && 2 === count( $GLOBALS['confirmations'] ) );

$order = woo_fixture( 5, 'pending' );
$wpdb->fail_conditional_write = true;
$order->update_status( 'completed' );
woo_check( 'a failed transition does not emit a confirmation', 'pending' === $wpdb->rows[5]['status'] && 2 === count( $GLOBALS['confirmations'] ) );
$wpdb->fail_conditional_write = false;

$order = $GLOBALS['orders'][1];
$order->update_status( 'refunded' );
woo_check( 'Woo refund changes payment state only, not booking state or hooks', 'refunded' === $wpdb->rows[1]['payment_status'] && 'confirmed' === $wpdb->rows[1]['status'] && 0 === $GLOBALS['cancellations'] && 2 === count( $GLOBALS['confirmations'] ) );
$order->update_status( 'cancelled' );
woo_check( 'Woo cancellation likewise changes only payment state', 'failed' === $wpdb->rows[1]['payment_status'] && 'confirmed' === $wpdb->rows[1]['status'] && 0 === $GLOBALS['cancellations'] && 2 === count( $GLOBALS['confirmations'] ) );

do_action( 'woocommerce_order_status_completed', 999 );
woo_check( 'unrelated/unavailable Woo orders cannot create events', 2 === count( $GLOBALS['confirmations'] ) );

echo $assertions . " WooCommerce lifecycle assertions\n";
exit( $failures ? 1 : 0 );
