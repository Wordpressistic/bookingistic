<?php
/**
 * Classify and create selected spreadsheet rows as inactive services.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\Migration;

use Bookingistic\Database\Service_Repository;

defined( 'ABSPATH' ) || exit;

final class Service_CSV_Import {

	/** A deterministic key for comparison with existing service names and slugs. */
	private static function key( string $name ): string {
		$slug = sanitize_title( $name );
		if ( '' !== $slug && strlen( $slug ) <= 191 ) {
			return $slug;
		}
		return 'migration-' . substr( hash( 'sha256', $name ), 0, 32 );
	}

	/** Add eligibility to existing dry-run output without storing any draft or upload. */
	public static function review( array $result, array $existing ): array {
		$keys = [];
		foreach ( $existing as $service ) {
			$keys[ self::key( $service['name'] ) ] = true;
			$keys[ $service['slug'] ]              = true;
		}
		$seen = [];
		foreach ( $result['rows'] as &$row ) {
			$row['import_status'] = 'invalid';
			if ( ! $row['service'] ) {
				continue;
			}
			$name = sanitize_text_field( $row['service']['name'] );
			if ( '' === $name ) {
				continue;
			}
			$slug = self::key( $name );
			$row['service']['name'] = $name;
			$row['service']['slug'] = $slug;
			if ( isset( $keys[ $slug ] ) ) {
				$row['import_status'] = 'existing';
			} elseif ( isset( $seen[ $slug ] ) ) {
				$row['import_status'] = 'duplicate_csv';
			} else {
				$row['import_status'] = 'ready';
			}
			$seen[ $slug ] = true;
		}
		unset( $row );

		return $result;
	}

	/**
	 * Import only valid selected rows from a reviewed, re-uploaded file.
	 *
	 * All requested line numbers are checked before the first insert. Each row
	 * remains explicitly inactive. Existing services are never updated.
	 */
	public static function apply( array $result, array $selected ): array {
		$counts = [ 'created' => 0, 'duplicate' => 0, 'failed' => 0, 'bad_selection' => false ];
		$by_line = array_column( $result['rows'], null, 'line' );
		$selected = array_values( array_unique( $selected ) );
		if ( $result['file_error'] || ! $selected || count( $selected ) > Service_CSV_Preview::MAX_RECORDS ) {
			$counts['bad_selection'] = true;
			return $counts;
		}
		foreach ( $selected as $line ) {
			if ( ! isset( $by_line[ $line ] ) || ! in_array( $by_line[ $line ]['import_status'], [ 'ready', 'existing' ], true ) ) {
				$counts['bad_selection'] = true;
				return $counts;
			}
		}

		foreach ( $selected as $line ) {
			$row = $by_line[ $line ];
			if ( 'existing' === $row['import_status'] ) {
				++$counts['duplicate'];
				continue;
			}
			$status = Service_Repository::create_inactive_from_csv( $row['service'] );
			++$counts[ $status ];
		}

		return $counts;
	}
}
