<?php
/**
 * Standalone parser tests for the local services-only migration preview.
 *
 * @package Bookingistic
 */

require_once dirname( __DIR__ ) . '/includes/Integrations/Migration/Service_CSV_Preview.php';

use Bookingistic\Integrations\Migration\Service_CSV_Preview;

$header  = Service_CSV_Preview::HEADER;
$preview = Service_CSV_Preview::inspect( "\xEF\xBB\xBF" . $header . "\r\n\"Review, follow-up\",30,1.2\r\n\r\nMassage,45,0\r\n" );

t_check( 'normalized migration CSV accepts UTF-8 BOM, CRLF and quoted comma', '' === $preview['file_error'] && 2 === $preview['records'] );
t_check( 'dry run reports actual line numbers and decimal strings', [ 2, 4 ] === array_column( $preview['rows'], 'line' ) && '1.20' === $preview['rows'][0]['service']['price'] && '0.00' === $preview['rows'][1]['service']['price'] );
t_check( 'quoted name, translated Unicode and doubled quotes are retained', 'Révision "Plus"' === Service_CSV_Preview::inspect( $header . "\n\"Révision \"\"Plus\"\"\",15,30" )['rows'][0]['service']['name'] );
t_check( 'raw exports and extra columns in the header are not accepted', 'header' === Service_CSV_Preview::inspect( $header . ",customer_email\nTest,15,0,someone@example.test" )['file_error'] );
t_check( 'extra cells, formula prefixes and invalid quotes fail safely', [ [ 'columns' ], [ 'name' ], [ 'columns' ], [ 'columns' ] ] === array_column( Service_CSV_Preview::inspect( $header . "\nTest,15,0,extra\n=2+2,15,0\n\"unclosed,15,0\nTe\"st,15,0" )['rows'], 'errors' ) );
t_check( 'invalid service limits and price format are flagged individually', [ 'name', 'duration', 'price' ] === Service_CSV_Preview::inspect( $header . "\n<b>Unsafe</b>,1441,2.005" )['rows'][0]['errors'] );
t_check( 'binary bytes and broken UTF-8 fail at file level', 'encoding' === Service_CSV_Preview::inspect( $header . "\nA\0,15,0" )['file_error'] && 'encoding' === Service_CSV_Preview::inspect( $header . "\n\xFF,15,0" )['file_error'] );
t_check( 'limits reject too many rows and a file over 64 KiB', 'rows' === Service_CSV_Preview::inspect( $header . str_repeat( "\nTest,30,20", 101 ) )['file_error'] && 'size' === Service_CSV_Preview::inspect( str_repeat( 'x', 65537 ) )['file_error'] );
t_check( 'an empty service list and a multiline cell do not produce a valid service', 'empty' === Service_CSV_Preview::inspect( $header . "\n\n" )['file_error'] && [ null, null ] === array_column( Service_CSV_Preview::inspect( $header . "\n\"Broken\nname\",30,20" )['rows'], 'service' ) );
t_check( 'maximum bounded fields are accepted while overlong row is invalid', 1440 === Service_CSV_Preview::inspect( $header . "\nService,1440,99999999.99" )['rows'][0]['service']['duration_minutes'] && null === Service_CSV_Preview::inspect( $header . "\n" . str_repeat( 'a', 2100 ) . ',1,1' )['rows'][0]['service'] );
