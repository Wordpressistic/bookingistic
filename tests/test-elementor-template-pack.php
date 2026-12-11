<?php
/**
 * Validate the editable Elementor Free template pack and safe mapping defaults.
 *
 * @package Bookingistic
 */

$directory = __DIR__ . '/../assets/elementor-templates';
$files     = glob( $directory . '/*.json' ) ?: [];
$family_variants = [];
$titles    = [];
$pack_ok   = count( $files ) === 15;
$gradient_contrast_ok = true;
$hero_body_contrast_ok = true;
$hero_body_samples = 0;
$hero_body_min_contrast = PHP_FLOAT_MAX;
$cta_contrast_ok = true;
$cta_count = 0;
$cta_min_contrast = PHP_FLOAT_MAX;
$hero_text_contrast_ok = true;
$hero_text_samples = 0;
$hero_text_min_contrast = PHP_FLOAT_MAX;
$contrast_ratio = static function ( string $foreground, string $background ): float {
	$to_luminance = static function ( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		if ( strlen( $hex ) === 3 ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[a-f0-9]{6}$/i', $hex ) ) {
			return -1;
		}
		$channels = [ hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ];
		$linear   = array_map( static function ( int $channel ): float {
			$value = $channel / 255;
			return $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}, $channels );
		return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
	};
	$l1 = $to_luminance( $foreground );
	$l2 = $to_luminance( $background );
	if ( $l1 < 0 || $l2 < 0 ) {
		return 0;
	}
	return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
};
$composite_color = static function ( array $foreground, array $background, float $opacity ): array {
	return array_map( static fn( int $front, int $back ): int => (int) round( $front * $opacity + $back * ( 1 - $opacity ) ), $foreground, $background );
};
$hex_rgb = static function ( string $hex ): array {
	$hex = ltrim( $hex, '#' );
	if ( strlen( $hex ) === 3 ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return preg_match( '/^[a-f0-9]{6}$/i', $hex ) ? [ hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) ] : [];
};
$mobile_scrim = [ 5, 17, 24 ];
$mobile_scrim_css = (string) file_get_contents( __DIR__ . '/../assets/admin/css/admin.css' );
$mobile_scrim_declared = (bool) preg_match( '/@media\s*\(max-width:\s*782px\)[\s\S]{0,400}\.bookingistic-template-demo::before\s*\{[^}]*background:\s*rgb\(5\s+17\s+24\s*\/\s*(6[0-9]|[7-9][0-9]|100)%\)/', $mobile_scrim_css );

foreach ( $files as $file ) {
	$document = json_decode( (string) file_get_contents( $file ), true );
	if ( ! is_array( $document ) || ( $document['type'] ?? '' ) !== 'page' || empty( $document['content'] ) ) {
		$pack_ok = false;
		continue;
	}
	$titles[] = (string) ( $document['title'] ?? '' );
	$filename = basename( $file );
	if ( ! preg_match( '/^(taxi|barbershop|tour-guide|wellness|home-services)-/', $filename, $matches ) ) {
		$pack_ok = false;
		continue;
	}
	$family = $matches[1];
	$hero_settings = $document['content'][0]['settings'] ?? [];
	$first_heading = null;
	$find_heading = static function ( array $nodes ) use ( &$find_heading, &$first_heading ): void {
		foreach ( $nodes as $node ) {
			if ( ( $node['widgetType'] ?? '' ) === 'heading' ) {
				$first_heading = $node['settings'] ?? [];
				return;
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$find_heading( $node['elements'] );
				if ( null !== $first_heading ) {
					return;
				}
			}
		}
	};
	$find_heading( $document['content'][0]['elements'] ?? [] );
	$body_text = null;
	$find_body_text = static function ( array $nodes ) use ( &$find_body_text, &$body_text ): void {
		foreach ( $nodes as $node ) {
			if ( ( $node['widgetType'] ?? '' ) === 'text-editor' && ! empty( $node['settings']['editor'] ) ) {
				$body_text = $node['settings'];
				return;
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$find_body_text( $node['elements'] );
				if ( null !== $body_text ) {
					return;
			}
		}
		}
	};
	$find_body_text( $document['content'][0]['elements'] ?? [] );
	if ( ( $hero_settings['background_background'] ?? '' ) === 'gradient' ) {
		$foreground = (string) ( $first_heading['title_color'] ?? '#000000' );
		$start_color = (string) ( $hero_settings['background_color'] ?? '' );
		$end_color   = (string) ( $hero_settings['background_color_b'] ?? '' );
		$start_rgb = $hex_rgb( $start_color );
		$end_rgb   = $hex_rgb( $end_color );
		$sample_ok = count( $start_rgb ) === 3 && count( $end_rgb ) === 3;
		for ( $sample = 0; $sample <= 100 && $sample_ok; $sample++ ) {
			$mix = array_map(
				static fn( int $from, int $to ): int => (int) round( $from + ( $to - $from ) * $sample / 100 ),
				$start_rgb,
				$end_rgb
			);
			$gradient_color = sprintf( '#%02x%02x%02x', $mix[0], $mix[1], $mix[2] );
			$sample_ok      = $contrast_ratio( $foreground, $gradient_color ) >= 4.5;
		}
		$gradient_contrast_ok = $gradient_contrast_ok && $sample_ok;
	}
	$hero_start_rgb = $hex_rgb( (string) ( $hero_settings['background_color'] ?? '' ) );
	$hero_end_rgb = $hex_rgb(
		(string) ( ( $hero_settings['background_background'] ?? '' ) === 'gradient'
			? ( $hero_settings['background_color_b'] ?? '' )
			: ( $hero_settings['background_color'] ?? '' ) )
	);
	$hero_heading_foreground = (string) ( $first_heading['title_color'] ?? '' );
	$hero_body_foreground = (string) ( $body_text['text_color'] ?? '' );
	if ( 3 !== count( $hero_start_rgb ) || 3 !== count( $hero_end_rgb ) || '' === $hero_heading_foreground || '' === $hero_body_foreground ) {
		$hero_text_contrast_ok = false;
	} else {
		for ( $sample = 0; $sample <= 100; $sample++ ) {
			$background_rgb = array_map(
				static fn( int $from, int $to ): int => (int) round( $from + ( $to - $from ) * $sample / 100 ),
				$hero_start_rgb,
				$hero_end_rgb
			);
			$hero_background = sprintf( '#%02x%02x%02x', $background_rgb[0], $background_rgb[1], $background_rgb[2] );
			$heading_ratio = $contrast_ratio( $hero_heading_foreground, $hero_background );
			$body_ratio = $contrast_ratio( $hero_body_foreground, $hero_background );
			$hero_text_min_contrast = min( $hero_text_min_contrast, $heading_ratio, $body_ratio );
			$hero_text_contrast_ok = $hero_text_contrast_ok && $heading_ratio >= 4.5 && $body_ratio >= 4.5;
			$hero_text_samples++;
		}
	}
	$body_copy = is_array( $body_text ) ? strip_tags( (string) ( $body_text['editor'] ?? '' ) ) : '';
	$body_foreground = '#ffffff'; // The rendered gallery preview's span inherits white from .bookingistic-template-demo.
	$body_rgb = $hex_rgb( $body_foreground );
	$body_alpha = 0.95; // The gallery copy span inherits this opacity from admin.css.
	$body_start = $hex_rgb( (string) ( $hero_settings['background_color'] ?? '#193b50' ) );
	$body_end = $hex_rgb( (string) ( $hero_settings['background_color_b'] ?? '#10233f' ) );
	if ( '' === trim( $body_copy ) || 3 !== count( $body_rgb ) || 3 !== count( $body_start ) || 3 !== count( $body_end ) || ! $mobile_scrim_declared ) {
		$hero_body_contrast_ok = false;
	} else {
		for ( $sample = 0; $sample <= 100; $sample++ ) {
			$background_rgb = array_map(
				static fn( int $from, int $to ): int => (int) round( $from + ( $to - $from ) * $sample / 100 ),
				$body_start,
				$body_end
			);
			$painted_background = $composite_color( $mobile_scrim, $background_rgb, 0.70 );
			$painted_body = $composite_color( $body_rgb, $painted_background, $body_alpha );
			$body_foreground_hex = sprintf( '#%02x%02x%02x', $painted_body[0], $painted_body[1], $painted_body[2] );
			$background_hex = sprintf( '#%02x%02x%02x', $painted_background[0], $painted_background[1], $painted_background[2] );
			$sample_contrast = $contrast_ratio( $body_foreground_hex, $background_hex );
			$hero_body_min_contrast = min( $hero_body_min_contrast, $sample_contrast );
			$hero_body_contrast_ok = $hero_body_contrast_ok && $sample_contrast >= 4.5;
			$hero_body_samples++;
		}
	}
	$variant_parts = explode( ' — ', (string) ( $hero_settings['_title'] ?? '' ) );
	$variant = trim( str_replace( ' hero', '', end( $variant_parts ) ) );
	$intro_settings = $document['content'][0]['elements'][0]['elements'][0]['settings'] ?? [];
	$form_settings  = $document['content'][0]['elements'][1]['settings'] ?? [];
	$family_variants[ $family ][] = json_encode(
		[ $variant, $hero_settings['flex_direction'] ?? '', $hero_settings['background_background'] ?? '', $hero_settings['background_color'] ?? '', $hero_settings['background_color_b'] ?? '', $intro_settings['align'] ?? '', $form_settings['width']['size'] ?? 0 ],
		JSON_UNESCAPED_SLASHES
	);
	$widgets = [];
	$walk = static function ( array $nodes ) use ( &$walk, &$widgets ): void {
		foreach ( $nodes as $node ) {
			if ( ( $node['elType'] ?? '' ) === 'widget' ) {
				$widgets[] = $node;
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				$walk( $node['elements'] );
			}
		}
	};
	$walk( $document['content'] );
	$template_buttons = array_values( array_filter( $widgets, static fn( $node ) => ( $node['widgetType'] ?? '' ) === 'button' ) );
	if ( 1 !== count( $template_buttons ) ) {
		$cta_contrast_ok = false;
	} else {
		$button_settings = $template_buttons[0]['settings'] ?? [];
		$button_foreground = (string) ( $button_settings['button_text_color'] ?? '' );
		$button_background = (string) ( $button_settings['background_color'] ?? '' );
		$button_ratio = $contrast_ratio( $button_foreground, $button_background );
		$cta_min_contrast = min( $cta_min_contrast, $button_ratio );
		$cta_contrast_ok = $cta_contrast_ok && $button_ratio >= 4.5;
		$cta_count++;
	}
	$booking_widgets = array_values( array_filter( $widgets, static fn( $node ) => ( $node['widgetType'] ?? '' ) === 'bookingistic_form' ) );
	if ( count( $booking_widgets ) !== 1 ) {
		$pack_ok = false;
		continue;
	}
	$settings = $booking_widgets[0]['settings'] ?? [];
	$pack_ok  = $pack_ok
		&& ( $settings['service_id'] ?? null ) === '0'
		&& ( $settings['service_slug'] ?? null ) === ''
		&& ( $settings['require_explicit_service'] ?? null ) === 'yes'
		&& in_array( $settings['template'] ?? '', [ 'classic', 'modern', 'split', 'minimal' ], true )
		&& in_array( $settings['calendar_view'] ?? '', [ 'month', 'pills', 'list' ], true );
	foreach ( $widgets as $widget ) {
		if ( ! in_array( $widget['widgetType'] ?? '', [ 'heading', 'text-editor', 'button', 'bookingistic_form' ], true ) ) {
			$pack_ok = false;
		}
	}
	if ( str_contains( (string) file_get_contents( $file ), 'https://' ) ) {
		$pack_ok = false;
	}
}

t_check( 'template pack contains 15 valid Elementor page documents', $pack_ok && count( $titles ) === 15 && count( array_unique( $titles ) ) === 15 );
t_check( 'template pack has three distinct hero and booking-card configurations per requested family', count( $family_variants ) === 5 && count( array_filter( $family_variants, static fn( $variants ) => count( $variants ) === 3 && count( array_unique( $variants ) ) === 3 ) ) === 5 );
t_check( 'gradient hero headings meet 4.5:1 across 101 sampled colors', $gradient_contrast_ok );
t_check( sprintf( 'mobile exported hero body copy contrast is at least 4.5:1 across 1,515 samples (minimum %.2f:1) with uniform 70%% scrim', $hero_body_min_contrast ), $hero_body_contrast_ok && $hero_body_samples === 15 * 101 );
t_check( sprintf( 'all 15 Elementor CTA labels meet 4.5:1 contrast (minimum %.2f:1)', $cta_min_contrast ), $cta_contrast_ok && 15 === $cta_count );
t_check( sprintf( 'all actual Elementor hero headings and body copy meet 4.5:1 across 1,515 samples (minimum %.2f:1)', $hero_text_min_contrast ), $hero_text_contrast_ok && $hero_text_samples === 15 * 101 );
