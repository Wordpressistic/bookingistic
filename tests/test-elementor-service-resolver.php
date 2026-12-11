<?php
/**
 * Imported Elementor templates require an explicit active service mapping.
 *
 * @package Bookingistic
 */

use Bookingistic\Integrations\Elementor\Elementor_Service_Resolver;

require_once __DIR__ . '/../includes/Integrations/Elementor/Elementor_Service_Resolver.php';

$unrelated_active = [ 'id' => 5, 'slug' => 'unrelated-service', 'name' => 'Unrelated active service', 'status' => 'active' ];
$intended_active  = [ 'id' => 88, 'slug' => 'intended-service', 'name' => 'Intended service', 'status' => 'active' ];
$active_services  = [ $unrelated_active ];
t_check( 'unconfigured imported template does not fall back to another active service', null === Elementor_Service_Resolver::resolve( null, null, $active_services, true ) );
t_check( 'legacy widget retains first-active fallback', $unrelated_active === Elementor_Service_Resolver::resolve( null, null, $active_services, false ) );
t_check( 'strict widget rejects a numeric ID that collides with an unrelated active service', null === Elementor_Service_Resolver::resolve( $unrelated_active, null, $active_services, true ) );
t_check( 'strict widget rejects stale inactive slug mapping', null === Elementor_Service_Resolver::resolve( null, [ 'id' => 5, 'slug' => 'stale', 'status' => 'inactive' ], $active_services, true ) );
t_check( 'strict widget accepts the intended active slug mapping', $intended_active === Elementor_Service_Resolver::resolve( $unrelated_active, $intended_active, [ $intended_active ], true ) );
