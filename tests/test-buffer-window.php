<?php
/**
 * Booking interval boundaries with service buffers.
 *
 * @package Bookingistic
 */

use Bookingistic\Booking\Buffer_Window;

require_once __DIR__ . '/../includes/Booking/Buffer_Window.php';

$existing = [ '2026-12-11 09:00:00', '2026-12-11 09:30:00', 0, 10 ];
t_check( '10-minute after-buffer blocks a booking starting at 09:30', Buffer_Window::overlaps( $existing[0], $existing[1], $existing[2], $existing[3], '2026-12-11 09:30:00', '2026-12-11 10:00:00', 0, 0 ) );
t_check( '10-minute after-buffer blocks a booking starting at 09:35', Buffer_Window::overlaps( $existing[0], $existing[1], $existing[2], $existing[3], '2026-12-11 09:35:00', '2026-12-11 10:05:00', 0, 0 ) );
t_check( 'half-open boundary permits a booking starting at 09:40', ! Buffer_Window::overlaps( $existing[0], $existing[1], $existing[2], $existing[3], '2026-12-11 09:40:00', '2026-12-11 10:10:00', 0, 0 ) );
t_check( 'next booking before-buffer also participates in overlap', Buffer_Window::overlaps( $existing[0], $existing[1], 0, 0, '2026-12-11 09:35:00', '2026-12-11 10:05:00', 10, 0 ) );
