<?php
/**
 * Isolated WordPress shims for the outbound webhook contract.
 *
 * @package Bookingistic
 */

define( 'ABSPATH', __DIR__ );
define( 'BOOKINGISTIC_WEBHOOK_ALLOWED_HOSTS', 'RelayIgnored.example,relay.example' );

function add_action( $hook, $cb ) { $GLOBALS['hooks'][ $hook ] = $cb; }
function get_option( $key, $default ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload ) {
	$GLOBALS['options'][ $key ] = $value;
	$GLOBALS['autoload'][ $key ] = $autoload;
}
function wp_generate_uuid4() { return sprintf( 'aabbccdd-1234-4abc-8abc-%012d', ++$GLOBALS['sequence'] ); }
function wp_schedule_single_event( $time, $hook, $args, $wp_error ) {
	$GLOBALS['queue'][] = [ $time, $hook, $args ];
	return $GLOBALS['schedule_success'] ?? true;
}
function wp_json_encode( $data, $flags ) { return json_encode( $data, $flags ); }
function wp_safe_remote_post( $url, $args ) {
	$GLOBALS['requests'][] = [ $url, $args ];
	return $GLOBALS['response'] ?? [ 'status' => 204, 'body' => 'hidden-remote-body' ];
}
function is_wp_error( $value ) { return $value instanceof RuntimeException; }
function wp_remote_retrieve_response_code( $response ) { return $response['status']; }

require __DIR__ . '/../../includes/Integrations/Webhooks/Outbound_Webhooks.php';
use Bookingistic\Integrations\Webhooks\Outbound_Webhooks as Webhooks;

function expect( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$GLOBALS['checks'];
}

$GLOBALS['checks'] = $GLOBALS['sequence'] = 0;
$GLOBALS['hooks'] = $GLOBALS['options'] = $GLOBALS['queue'] = $GLOBALS['requests'] = [];
Webhooks::boot();
$hook = 'bookingistic_booking_confirmed';
$zap = 'https://hooks.zapier.com/hooks/catch/12345/abcdef/';
$relay = 'https://relay.example/bookingistic';
$rev = wp_generate_uuid4();
$booking = [
	'id'             => 27,
	'service_id'     => 8,
	'start_datetime' => '2031-01-02 09:00:00',
	'end_datetime'   => '2031-01-02 10:00:00',
	'customer_id'    => 42,
	'name'           => 'Never transmit',
	'notes'          => 'Sensitive notes',
	'email'          => 'unused@example.test',
	'payment_amount' => 99,
	'staff_id'       => 15,
];
expect( $zap === Webhooks::destination( $zap ), 'Zapier Catch Hook is supported' );
expect( $relay === Webhooks::destination( $relay ), 'Operator-approved HTTPS relay is supported' );
expect( '' === Webhooks::destination( 'https://other.example/bookingistic' ), 'Unapproved hostname rejected' );
expect( '' === Webhooks::destination( 'http://relay.example/bookingistic' ), 'Plain HTTP rejected' );
expect( '' === Webhooks::destination( 'https://relay.example/bookingistic?key=example' ), 'Unexpected URL component rejected' );
expect( array_keys( $GLOBALS['hooks'] ) === [
	'bookingistic_booking_confirmed',
	'bookingistic_booking_rescheduled',
	'bookingistic_booking_cancelled',
	Webhooks::CRON_HOOK,
], 'Exactly three booking triggers and one worker are registered' );
$GLOBALS['hooks'][ $hook ]( $booking );
expect( [] === $GLOBALS['queue'], 'Default off' );
$GLOBALS['options'][ Webhooks::OPTION ] = [
	'enabled' => true,
	'url' => $zap,
	'revision' => $rev,
	'events' => [ 'booking.confirmed' ],
];
$GLOBALS['hooks']['bookingistic_booking_cancelled']( $booking );
expect( [] === $GLOBALS['queue'], 'Unselected event does not queue' );
$GLOBALS['hooks'][ $hook ]( $booking );
expect( 1 === count( $GLOBALS['queue'] ) && [] === $GLOBALS['requests'], 'Booking hook queues but does not send synchronously' );
list( $envelope, $revision, $attempt ) = $GLOBALS['queue'][0][2];
expect( [ 'id' => 27, 'service_id' => 8, 'start_utc' => '2031-01-02T09:00:00Z', 'end_utc' => '2031-01-02T10:00:00Z' ] === $envelope['booking'], 'Booking projection contains only allowlisted keys' );
expect( 1 === $attempt && false === $envelope['test'], 'First real event attempt' );
expect( $rev === $revision && 'queued' === Webhooks::log()[0]['state'], 'Status matches queue generation' );
$GLOBALS['response'] = [ 'status' => 503, 'body' => 'secret-remote-body' ];
Webhooks::dispatch( $envelope, $revision, $attempt );
list( $requested_url, $args ) = $GLOBALS['requests'][0];
expect( $zap === $requested_url && 0 === $args['redirection'] && 5 === $args['timeout'] && true === $args['sslverify'], 'Delivery is pinned to the approved destination with safe bounded arguments' );
expect( $args['headers']['X-Bookingistic-Event-Id'] === $envelope['event_id'], 'Receiver sees a stable deduplication key' );
expect( [ $envelope, $revision, 2 ] === $GLOBALS['queue'][1][2] && 'retry_queued' === Webhooks::log()[0]['state'], 'Retry retains UUID and changes only attempt' );
Webhooks::dispatch( ...$GLOBALS['queue'][1][2] );
expect( [ $envelope, $revision, 3 ] === $GLOBALS['queue'][2][2], 'Second retry scheduled' );
Webhooks::dispatch( ...$GLOBALS['queue'][2][2] );
expect( 3 === count( $GLOBALS['queue'] ) && 'http_failed' === Webhooks::log()[0]['state'], 'Third HTTP failure is terminal' );
expect( 3 === Webhooks::log()[0]['attempt'] && 503 === Webhooks::log()[0]['http'], 'Bounded status is durable' );
expect( false === strpos( json_encode( Webhooks::log() ), 'secret-remote-body' ) && false === strpos( json_encode( Webhooks::log() ), 'zapier.com' ), 'History contains no body or destination' );
expect( false === $GLOBALS['autoload'][ Webhooks::LOG_OPTION ], 'Delivery history is not autoloaded' );
expect( Webhooks::queue_test(), 'Operator can queue a synthetic test' );
$synthetic = $GLOBALS['queue'][3][2];
expect( true === $synthetic[0]['test'] && 0 === $synthetic[0]['booking']['id'], 'Synthetic event is tagged and contains no real booking reference' );
$GLOBALS['response'] = [ 'status' => 204 ];
Webhooks::dispatch( ...$synthetic );
expect( 'delivered' === Webhooks::log()[0]['state'], '2xx acknowledges receiver acceptance' );

$GLOBALS['options'][ Webhooks::OPTION ]['revision'] = wp_generate_uuid4();
$prior = count( $GLOBALS['requests'] );
Webhooks::dispatch( ...$synthetic );
expect( 'settings_changed' === Webhooks::log()[0]['state'] && $prior === count( $GLOBALS['requests'] ), 'Old jobs cannot reach a changed destination' );

for ( $n = 0; $n < 35; ++$n ) {
	Webhooks::queue_test();
}
expect( 25 === count( Webhooks::log() ), 'History is capped' );
echo "Outbound webhook fixture: {$GLOBALS['checks']} checks passed.\n";
