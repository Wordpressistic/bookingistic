<?php
/**
 * Migration source checklists and local service-CSV dry run.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Admin;

use Bookingistic\Core\Capabilities;
use Bookingistic\Database\Service_Repository;
use Bookingistic\Integrations\Migration\Service_CSV_Import;
use Bookingistic\Integrations\Migration\Service_CSV_Preview;

defined( 'ABSPATH' ) || exit;

final class Migration_Page {

	public const SLUG = 'bookingistic-migration';

	private static ?array $result = null;
	private static ?array $applied = null;
	private static string $digest = '';

	/** Run on the submenu's load hook, before WordPress sends its admin header. */
	public static function maybe_preview(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only dispatching. The chosen handler verifies origin before using upload/selection data.
		$apply = isset( $_POST['bookingistic_migration_apply'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only dispatching. The preview nonce is verified below before reading the upload.
		$preview = isset( $_POST['bookingistic_migration_preview'] );
		if ( ! $apply && ! $preview ) {
			return;
		}
		Capabilities::verify( $apply ? Capabilities::MANAGE_SERVICES : Capabilities::MANAGE );

		if ( $apply ) {
			self::apply_upload();
			return;
		}

		check_admin_referer( 'bookingistic_migration_preview', '_bookingistic_migration_nonce' );
		[ self::$result, self::$digest ] = self::read_upload();
	}

	private static function apply_upload(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This digest names the nonce action; no upload or selection is used before verification.
		$digest = isset( $_POST['bookingistic_review_digest'] ) && is_string( $_POST['bookingistic_review_digest'] ) ? sanitize_text_field( wp_unslash( $_POST['bookingistic_review_digest'] ) ) : '';
		if ( ! preg_match( '/^[0-9a-f]{64}$/D', $digest ) ) {
			self::$applied = [ 'bad_selection' => true ];
			return;
		}
		check_admin_referer( 'bookingistic_migration_apply_' . $digest, '_bookingistic_migration_apply_nonce' );
		$consent = isset( $_POST['bookingistic_import_consent'] ) && is_string( $_POST['bookingistic_import_consent'] ) ? sanitize_key( wp_unslash( $_POST['bookingistic_import_consent'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The unslashed values must match bounded positive decimal line numbers before use.
		$selected = isset( $_POST['bookingistic_import_rows'] ) && is_array( $_POST['bookingistic_import_rows'] ) ? wp_unslash( $_POST['bookingistic_import_rows'] ) : [];
		if ( 'yes' !== $consent || ! is_array( $selected ) || ! $selected || count( $selected ) > Service_CSV_Preview::MAX_RECORDS ) {
			self::$applied = [ 'bad_selection' => true ];
			return;
		}
		$lines = [];
		foreach ( $selected as $line ) {
			if ( ! is_string( $line ) || ! preg_match( '/^[1-9][0-9]{0,4}$/D', $line ) ) {
				self::$applied = [ 'bad_selection' => true ];
				return;
			}
			$lines[] = (int) $line;
		}
		[ $result, $actual_digest ] = self::read_upload();
		if ( ! $actual_digest || ! hash_equals( $digest, $actual_digest ) ) {
			self::$applied = [ 'changed_file' => true ];
			return;
		}

		self::$applied = Service_CSV_Import::apply( $result, $lines );
	}

	public static function render(): void {
		Capabilities::verify( Capabilities::MANAGE );

		echo '<div class="wrap bookingistic-admin">';
		Admin_Assets::page_header(
			__( 'Migration', 'bookingistic' ),
			__( 'Prepare services from your current booking tool without changing either site.', 'bookingistic' ),
			[],
			[ [ 'label' => __( 'Preview, then import inactive services', 'bookingistic' ) ] ]
		);

		echo '<h2>' . esc_html__( 'Choose your source', 'bookingistic' ) . '</h2>';
		echo '<p>' . esc_html__( 'These five guides explain how to prepare a Bookingistic service CSV. This is not a native vendor importer; raw exports and backups are not accepted.', 'bookingistic' ) . '</p>';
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
		if ( null !== self::$applied ) {
			self::render_import_result( self::$applied );
		}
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

	private static function read_upload(): array {
		// Both call sites verify a nonce and capability before this reads an upload.
		// Only a PHP-managed temporary upload may be read.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Both private call sites check the appropriate form nonce first. The PHP-managed temporary upload is validated below.
		$file = $_FILES['bookingistic_service_csv'] ?? null;
		$error = [ 'file_error' => 'upload', 'records' => 0, 'rows' => [] ];
		if ( ! is_array( $file ) ) {
			return [ $error, '' ];
		}
		if ( in_array( $file['error'] ?? null, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
			$error['file_error'] = 'size';
			return [ $error, '' ];
		}
		if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $file['name'] ?? null )
			|| ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
			|| 'csv' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			return [ $error, '' ];
		}
		// This never moves an upload to WordPress media, a persistent location, or an external service.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a verified PHP temporary upload with a strict byte cap.
		$csv = file_get_contents( $file['tmp_name'], false, null, 0, Service_CSV_Preview::MAX_BYTES + 1 );

		if ( ! is_string( $csv ) ) {
			return [ $error, '' ];
		}
		$result = Service_CSV_Preview::inspect( $csv );
		return [ Service_CSV_Import::review( $result, Service_Repository::all() ), hash( 'sha256', $csv ) ];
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
		echo '<p>' . esc_html__( 'Same-name or same-slug service matches are skipped. This preview does not confirm availability.', 'bookingistic' ) . '</p>';
		$ready = in_array( 'ready', array_column( $result['rows'], 'import_status' ), true );
		if ( $ready ) {
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">';
			wp_nonce_field( 'bookingistic_migration_apply_' . self::$digest, '_bookingistic_migration_apply_nonce' );
			echo '<input type="hidden" name="bookingistic_migration_apply" value="1">';
			echo '<input type="hidden" name="bookingistic_review_digest" value="' . esc_attr( self::$digest ) . '">';
		}
		echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Service CSV preview results', 'bookingistic' ) . '</caption><thead><tr>';
		foreach ( [ __( 'Import', 'bookingistic' ), __( 'Line', 'bookingistic' ), __( 'Service', 'bookingistic' ), __( 'Minutes', 'bookingistic' ), __( 'Price', 'bookingistic' ), __( 'Validation', 'bookingistic' ) ] as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $result['rows'] as $row ) {
			$service = $row['service'];
			echo '<tr><td>';
			if ( 'ready' === $row['import_status'] ) {
				echo '<label><input type="checkbox" name="bookingistic_import_rows[]" value="' . esc_attr( (string) $row['line'] ) . '">';
				printf( '<span class="screen-reader-text">%s</span>', esc_html( sprintf(
					/* translators: %d: service CSV line number. */
					__( 'Select line %d to import', 'bookingistic' ),
					$row['line']
				) ) );
				echo '</label>';
			}
			echo '</td><th scope="row">' . esc_html( (string) $row['line'] ) . '</th>';
			echo '<td>' . esc_html( $service['name'] ?? '—' ) . '</td>';
			echo '<td>' . esc_html( (string) ( $service['duration_minutes'] ?? '—' ) ) . '</td>';
			echo '<td>' . esc_html( $service['price'] ?? '—' ) . '</td><td>';
			if ( $row['errors'] ) {
				echo '<ul>';
				foreach ( $row['errors'] as $error ) {
					echo '<li>' . esc_html( $messages[ $error ] ) . '</li>';
				}
				echo '</ul>';
			} elseif ( 'ready' === $row['import_status'] ) {
				echo esc_html__( 'Ready to import inactive', 'bookingistic' );
			} elseif ( 'existing' === $row['import_status'] ) {
				echo esc_html__( 'Skipped: matches an existing service', 'bookingistic' );
			} elseif ( 'duplicate_csv' === $row['import_status'] ) {
				echo esc_html__( 'Skipped: name appears earlier in the file', 'bookingistic' );
			} else {
				echo esc_html__( 'The normalized service name is empty', 'bookingistic' );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $ready ) {
			echo '<h3>' . esc_html__( 'Import the selected lines', 'bookingistic' ) . '</h3>';
			echo '<p>' . esc_html__( 'Select the reviewed rows above and choose the same CSV again. Imported services are inactive until you activate them. Existing services, appointments and customer records are not changed. To remove an unused import, delete that inactive service individually in Services.', 'bookingistic' ) . '</p>';
			echo '<p><label for="bookingistic-reviewed-csv">' . esc_html__( 'Select the same CSV file', 'bookingistic' ) . '</label> <input id="bookingistic-reviewed-csv" name="bookingistic_service_csv" type="file" accept=".csv,text/csv" required></p>';
			echo '<p><label><input type="checkbox" name="bookingistic_import_consent" value="yes" required> ' . esc_html__( 'I reviewed these lines and want to create inactive services.', 'bookingistic' ) . '</label></p>';
			submit_button( __( 'Create selected inactive services', 'bookingistic' ) );
			echo '</form>';
		}
	}

	private static function render_import_result( array $result ): void {
		if ( ! empty( $result['bad_selection'] ) || ! empty( $result['changed_file'] ) ) {
			$message = ! empty( $result['changed_file'] )
				? __( 'This is not the same file you reviewed. Preview the desired CSV again; no service was created.', 'bookingistic' )
				: __( 'Select valid lines and confirm that you reviewed them. No service was created.', 'bookingistic' );
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $message ) . '</p></div>';
			return;
		}

		printf( '<div class="notice notice-info inline" role="status"><p>%s</p></div>', esc_html( sprintf(
			/* translators: 1: created, 2: duplicates skipped, 3: failed. */
			__( '%1$d inactive services created; %2$d duplicates skipped; %3$d could not be saved.', 'bookingistic' ),
			$result['created'],
			$result['duplicate'],
			$result['failed']
		) ) );
	}
}
