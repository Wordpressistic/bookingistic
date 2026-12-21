<?php
/**
 * Bounded, read-only parser for a Bookingistic service migration preview.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\Migration;

defined( 'ABSPATH' ) || exit;

final class Service_CSV_Preview {

	public const MAX_BYTES   = 65536;
	public const MAX_RECORDS = 100;
	public const HEADER      = 'name,duration_minutes,price';

	/**
	 * Inspect normalized service data. No entries are saved or transmitted.
	 *
	 * @return array{file_error:string,records:int,rows:array}
	 */
	public static function inspect( string $csv ): array {
		if ( '' === $csv || strlen( $csv ) > self::MAX_BYTES ) {
			return self::rejected( 'size' );
		}
		// Only valid UTF-8 and ordinary line delimiters; no binary uploads.
		if ( 1 !== preg_match( '//u', $csv ) || preg_match( '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $csv ) ) {
			return self::rejected( 'encoding' );
		}
		if ( 0 === strpos( $csv, "\xEF\xBB\xBF" ) ) {
			$csv = substr( $csv, 3 );
		}
		$lines  = preg_split( '/\r\n|\n|\r/', $csv );
		$header = array_shift( $lines );
		if ( null === $header || explode( ',', self::HEADER ) !== self::cells( $header ) ) {
			return self::rejected( 'header' );
		}

		$rows = [];
		foreach ( $lines as $offset => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_RECORDS ) {
				return self::rejected( 'rows' );
			}
			$errors = [];
			$cells  = self::cells( $line );
			$data   = null;
			if ( null === $cells ) {
				$errors[] = 'columns';
			} else {
				[ $name, $duration, $price ] = array_map( 'trim', $cells );
				// Avoid HTML and spreadsheet control prefixes. Preview does not export any data.
				if ( 1 !== preg_match( '/\A[^<>@=+\-][^<>]{0,99}\z/u', $name ) || preg_match( '/\p{Cc}|\p{Cf}/u', $name ) ) {
					$errors[] = 'name';
				}
				if ( 1 !== preg_match( '/\A[1-9][0-9]{0,3}\z/', $duration ) || (int) $duration > 1440 ) {
					$errors[] = 'duration';
				}
				if ( 1 !== preg_match( '/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $price ) ) {
					$errors[] = 'price';
				}
				if ( ! $errors ) {
					$parts = explode( '.', $price, 2 );
					$data  = [
						'name'             => $name,
						'duration_minutes' => (int) $duration,
						'price'            => $parts[0] . '.' . str_pad( $parts[1] ?? '', 2, '0' ),
					];
				}
			}
			$rows[] = [ 'line' => $offset + 2, 'errors' => $errors, 'service' => $data ];
		}

		if ( ! $rows ) {
			return self::rejected( 'empty' );
		}

		return [ 'file_error' => '', 'records' => count( $rows ), 'rows' => $rows ];
	}

	/** Only three single-line CSV fields with RFC-style doubled quotes. */
	private static function cells( string $line ): ?array {
		// Limit work even when a single malformed row occupies the full file.
		if ( strlen( $line ) > 2048 ) {
			return null;
		}
		$field = '(?:"(?:[^"]|"")*"|[^",]*)';
		if ( 1 !== preg_match( '/\A' . $field . ',' . $field . ',' . $field . '\z/', $line ) ) {
			return null;
		}
		$cells = str_getcsv( $line, ',', '"', '' );

		return 3 === count( $cells ) ? $cells : null;
	}

	private static function rejected( string $error ): array {
		return [ 'file_error' => $error, 'records' => 0, 'rows' => [] ];
	}
}
