<?php
/**
 * Migration source checklists and local service-CSV dry run.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Admin;

use Bookingistic\Core\Capabilities;
use Bookingistic\Integrations\Migration\Service_CSV_Preview;

defined( 'ABSPATH' ) || exit;

final class Migration_Page {

	public const SLUG = 'bookingistic-migration';

	private static ?array $result = null;

	/** Run on the submenu's load hook, before WordPress sends its admin header. */
	public static function maybe_preview(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checking whether the preview was requested; the upload handler verifies the nonce before reading the file.
		if ( 'POST' !== $method || ! isset( $_POST['bookingistic_migration_preview'] ) ) {
			return;
		}
		Capabilities::verify( Capabilities::MANAGE );
		self::$result = self::preview_upload();
	}

	public static function render(): void {
		Capabilities::verify( Capabilities::MANAGE );

		echo '<div class="wrap bookingistic-admin">';
		Admin_Assets::page_header(
			__( 'Migration', 'bookingistic' ),
			__( 'Prepare services from your current booking tool without changing either site.', 'bookingistic' ),
			[],
			[ [ 'label' => __( 'Dry run only', 'bookingistic' ) ] ]
		);

		echo '<h2>' . esc_html__( 'Choose your source', 'bookingistic' ) . '</h2>';
		echo '<p>' . esc_html__( 'These guides help you prepare the three service fields used in the preview. No native vendor importer is included. Raw exports are not accepted.', 'bookingistic' ) . '</p>';
		echo '<div class="bookingistic-template-grid">';
		foreach ( self::sources() as $source ) {
			echo '<article class="bookingistic-template-card">';
			echo '<h3>' . esc_html( $source['name'] ) . '</h3>';
			echo '<p><strong>' . esc_html( $source['status'] ) . '</strong></p>';
			echo '<p>' . esc_html( $source['note'] ) . '</p>';
			echo '<a class="button button-secondary" href="' . esc_url( $source['url'] ) . '">' . esc_html( $source['label'] ) . '</a>';
			echo '</article>';
		}
		echo '</div>';

		echo '<section aria-labelledby="bookingistic-migration-preview-heading">';
		echo '<h2 id="bookingistic-migration-preview-heading">' . esc_html__( 'Preview a service CSV', 'bookingistic' ) . '</h2>';
		echo '<p>' . esc_html__( 'Create a new comma-separated UTF-8 file with the exact three headers below. Enter a whole number of minutes and a price with a decimal point and no currency symbol. Use the same currency as your Bookingistic site; no conversion is performed.', 'bookingistic' ) . '</p>';
		echo '<pre><code>' . esc_html( Service_CSV_Preview::HEADER . "\nConsultation,30,0.00\nFollow-up,45,49.00" ) . '</code></pre>';
		echo '<p id="bookingistic-migration-file-help">' . esc_html__( 'Only include service names, durations and prices. Do not upload customer data, appointments, payments, notes, credentials or full vendor backups. Limit: 64 KiB and 100 non-blank service rows. Nothing is saved by this preview.', 'bookingistic' ) . '</p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">';
		wp_nonce_field( 'bookingistic_migration_preview', '_bookingistic_migration_nonce' );
		echo '<input type="hidden" name="bookingistic_migration_preview" value="1">';
		echo '<p><label for="bookingistic-service-csv"><strong>' . esc_html__( 'Service CSV file', 'bookingistic' ) . '</strong></label><br>';
		echo '<input id="bookingistic-service-csv" name="bookingistic_service_csv" type="file" accept=".csv,text/csv" aria-describedby="bookingistic-migration-file-help" required></p>';
		submit_button( __( 'Preview services', 'bookingistic' ) );
		echo '</form>';
		if ( null !== self::$result ) {
			self::render_result( self::$result );
		}
		echo '</section>';
		echo '<h2>' . esc_html__( 'Before switching your booking page', 'bookingistic' ) . '</h2>';
		echo '<p>' . esc_html__( 'Keep your existing plugin and backup. Recreate and compare staff, working hours, capacity, time zones, custom fields and payment settings on a test site. Do not switch the public form until a full test booking passes. This page cannot move those settings or any booking history.', 'bookingistic' ) . '</p>';
		echo '</div>';
	}

	/** @return array<int,array{name:string,status:string,note:string,url:string,label:string}> */
	private static function sources(): array {
		return [
			[
				'name' => 'Amelia',
				'status' => __( 'Manual from Services', 'bookingistic' ),
				'note' => __( 'Copy standalone services from Amelia → Services. Do not upload an .AMELIAFILE backup; it can contain bookings, customer records and financial data.', 'bookingistic' ),
				'url' => 'https://wpamelia.com/documentation/services/',
				'label' => __( 'Amelia service guide', 'bookingistic' ),
			],
			[
				'name' => 'Bookly',
				'status' => __( 'Manual from service settings', 'bookingistic' ),
				'note' => __( 'Transcribe standard services into the preview file. Build separate rows for intentionally separate durations. This does not map custom-duration add-ons, bookings or staff pricing.', 'bookingistic' ),
				'url' => 'https://wordpress.org/plugins/bookly-responsive-appointment-booking-tool/',
				'label' => __( 'Bookly plugin reference', 'bookingistic' ),
			],
			[
				'name' => 'LatePoint',
				'status' => __( 'Base service mapping only', 'bookingistic' ),
				'note' => __( 'Use the base service name, length and price. Agent overrides, bundles, extras and tax rules need separate review.', 'bookingistic' ),
				'url' => 'https://latepoint.com/resources/what-is-latepoint/',
				'label' => __( 'LatePoint service reference', 'bookingistic' ),
			],
			[
				'name' => 'Simply Schedule Appointments',
				'status' => __( 'Manual from Appointment Types', 'bookingistic' ),
				'note' => __( 'Map each relevant Appointment Type to one service row. Appointment CSVs can contain visitor information and are not accepted.', 'bookingistic' ),
				'url' => 'https://simplyscheduleappointments.com/guides/appointment-type-settings/',
				'label' => __( 'Appointment Type guide', 'bookingistic' ),
			],
			[
				'name' => 'FluentBooking',
				'status' => __( 'Calendar JSON needs manual mapping', 'bookingistic' ),
				'note' => __( 'Use event definitions as a reference for service rows. Do not upload calendar JSON or booking exports; event hosts, links and schedules are not mapped.', 'bookingistic' ),
				'url' => 'https://docs.fluentbooking.com/import-export-and-clone-events',
				'label' => __( 'FluentBooking export guide', 'bookingistic' ),
			],
		];
	}

	private static function preview_upload(): array {
		// Require a valid preview nonce immediately before touching the upload superglobal.
		check_admin_referer( 'bookingistic_migration_preview', '_bookingistic_migration_nonce' );
		// Only a PHP-managed temporary upload may be read.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- All used fields are validated below; the temporary path is server-generated.
		$file = $_FILES['bookingistic_service_csv'] ?? null;
		$error = [ 'file_error' => 'upload', 'records' => 0, 'rows' => [] ];
		if ( ! is_array( $file ) ) {
			return $error;
		}
		if ( in_array( $file['error'] ?? null, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
			$error['file_error'] = 'size';
			return $error;
		}
		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['name'] ?? null )
			|| ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
			|| 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			return $error;
		}
		// This never moves an upload to WordPress media, a persistent location, or an external service.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a verified PHP temporary upload with a strict byte cap.
		$csv = file_get_contents( $file['tmp_name'], false, null, 0, Service_CSV_Preview::MAX_BYTES + 1 );

		return is_string( $csv ) ? Service_CSV_Preview::inspect( $csv ) : $error;
	}

	private static function render_result( array $result ): void {
		$messages = [
			'upload'   => __( 'Choose an uploaded .csv file and try again.', 'bookingistic' ),
			'header'   => __( 'Use exactly these headers in this order: name,duration_minutes,price.', 'bookingistic' ),
			'size'     => __( 'The CSV must not be empty or exceed 64 KiB.', 'bookingistic' ),
			'rows'     => __( 'Use at most 100 non-blank service rows per file.', 'bookingistic' ),
			'encoding' => __( 'Save a plain UTF-8 CSV without binary or control characters.', 'bookingistic' ),
			'empty'    => __( 'Add at least one service below the header.', 'bookingistic' ),
			'columns'  => __( 'Use three correctly quoted, comma-separated fields on one line.', 'bookingistic' ),
			'name'     => __( 'Use a plain service name between 1 and 100 characters; no markup or formula prefixes.', 'bookingistic' ),
			'duration' => __( 'Duration must be a whole number from 1 to 1,440 minutes.', 'bookingistic' ),
			'price'    => __( 'Price must be non-negative with at most two decimals, no currency symbol or separators.', 'bookingistic' ),
		];
		if ( '' !== $result['file_error'] ) {
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $messages[ $result['file_error'] ] ) . '</p></div>';
			return;
		}
		$valid = count( array_filter( $result['rows'], static fn( array $row ): bool => null !== $row['service'] ) );
		echo '<h3>' . esc_html__( 'Preview results', 'bookingistic' ) . '</h3>';
		printf(
			'<p role="status">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: valid rows, 2: total rows. */
					__( '%1$d of %2$d rows passed format checks. No data was saved.', 'bookingistic' ),
					$valid,
					$result['records']
				)
			)
		);
		echo '<p>' . esc_html__( 'Format checks do not detect existing or duplicate services and do not confirm availability.', 'bookingistic' ) . '</p>';
		echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Service CSV preview results', 'bookingistic' ) . '</caption><thead><tr>';
		foreach ( [ __( 'Line', 'bookingistic' ), __( 'Service', 'bookingistic' ), __( 'Minutes', 'bookingistic' ), __( 'Price', 'bookingistic' ), __( 'Validation', 'bookingistic' ) ] as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $result['rows'] as $row ) {
			$service = $row['service'];
			echo '<tr><th scope="row">' . esc_html( (string) $row['line'] ) . '</th>';
			echo '<td>' . esc_html( $service['name'] ?? '—' ) . '</td>';
			echo '<td>' . esc_html( (string) ( $service['duration_minutes'] ?? '—' ) ) . '</td>';
			echo '<td>' . esc_html( $service['price'] ?? '—' ) . '</td><td>';
			if ( $row['errors'] ) {
				echo '<ul>';
				foreach ( $row['errors'] as $error ) {
					echo '<li>' . esc_html( $messages[ $error ] ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo esc_html__( 'Format valid', 'bookingistic' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
