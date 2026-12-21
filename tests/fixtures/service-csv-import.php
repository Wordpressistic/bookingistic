<?php
/**
 * Standalone service-only migration review and apply tests.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Database {
	final class Service_Repository {
		public static array $created = [];
		public static function create_inactive_from_csv( array $row ): string {
			if ( isset( self::$created[ $row['slug'] ] ) ) {
				return 'duplicate';
			}
			self::$created[ $row['slug'] ] = $row;
			return 'created';
		}
	}
}

namespace {
	use Bookingistic\Database\Service_Repository;
	use Bookingistic\Integrations\Migration\Service_CSV_Import;
	use Bookingistic\Integrations\Migration\Service_CSV_Preview;
	define( 'ABSPATH', __DIR__ );
	function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
	function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $value ) ), '-' ); }
	function ck( bool $ok, string $label ): void {
		if ( ! $ok ) throw new RuntimeException( 'FAIL: ' . $label );
		echo '  PASS: ' . $label . PHP_EOL;
	}
	require dirname( __DIR__, 2 ) . '/includes/Integrations/Migration/Service_CSV_Preview.php';
	require dirname( __DIR__, 2 ) . '/includes/Integrations/Migration/Service_CSV_Import.php';
	$csv = Service_CSV_Preview::inspect( "name,duration_minutes,price\nExisting treatment,40,10\nWellness appointment,55,25.05\nwellness appointment,40,33\nService with existing slug,30,5\nClass,30,45\nBad,-10,0" );
	$review = Service_CSV_Import::review( $csv, [
		[ 'name' => 'Existing Treatment', 'slug' => 'changed-slug' ],
		[ 'name' => 'Other label', 'slug' => 'service-with-existing-slug' ],
	] );
	ck( [ 'existing', 'ready', 'duplicate_csv', 'existing', 'ready', 'invalid' ] === array_column( $review['rows'], 'import_status' ), 'migration review matches normalized names, slugs and duplicate file rows' );
	ck( [] === Service_Repository::$created, 'migration review is read-only' );
	ck( Service_CSV_Import::apply( $review, [ 3, 4 ] )['bad_selection'] && [] === Service_Repository::$created, 'invalid selection aborts before any creation' );
	ck( Service_CSV_Import::apply( $review, [] )['bad_selection'], 'no selection is not consent to apply' );
	$applied = Service_CSV_Import::apply( $review, [ 2, 3, 3 ] );
	ck( 1 === $applied['created'] && 1 === $applied['duplicate'], 'only reviewed selected rows are passed to persistence' );
	ck( [ 'wellness-appointment' ] === array_keys( Service_Repository::$created ), 'unselected eligible rows are not created' );
	ck( '25.05' === Service_Repository::$created['wellness-appointment']['price'], 'price is preserved in the reviewed decimal format' );
	$repeat = Service_CSV_Import::apply( $review, [ 3 ] );
	ck( 0 === $repeat['created'] && 1 === $repeat['duplicate'], 'ordinary repeat continues to skip duplicates' );
	$raw_vendor = Service_CSV_Preview::inspect( '{"services":[{"title":"do not import this"}]}' );
	ck( Service_CSV_Import::apply( $raw_vendor, [ 1 ] )['bad_selection'], 'unsupported vendor payload cannot enter import apply' );
}
