<?php
/**
 * Elementor page-template gallery and draft preview importer.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Admin;

use Bookingistic\Database\Service_Repository;

defined( 'ABSPATH' ) || exit;

class Template_Library_Page {

	/**
	 * Curated templates shipped inside the plugin. Filenames are never accepted
	 * directly from a request; the submitted key must match this fixed catalog.
	 */
	private const TEMPLATES = [
		'taxi-airport-transfer'     => [ 'Taxi', 'Airport transfer' ],
		'taxi-city-ride'             => [ 'Taxi', 'City ride' ],
		'taxi-hourly-driver'         => [ 'Taxi', 'Hourly driver' ],
		'barbershop-classic-barber'  => [ 'Barbershop', 'Classic barber' ],
		'barbershop-modern-barber'   => [ 'Barbershop', 'Modern barber' ],
		'barbershop-quick-cut'       => [ 'Barbershop', 'Quick cuts' ],
		'tour-guide-city-walk'       => [ 'Tour guide', 'City walk' ],
		'tour-guide-nature-tour'     => [ 'Tour guide', 'Nature tour' ],
		'tour-guide-private-tour'    => [ 'Tour guide', 'Private tour' ],
		'wellness-massage'           => [ 'Wellness', 'Massage' ],
		'wellness-spa-session'       => [ 'Wellness', 'Spa session' ],
		'wellness-yoga-class'        => [ 'Wellness', 'Yoga class' ],
		'home-services-home-cleaning'=> [ 'Home services', 'Home cleaning' ],
		'home-services-handyman'     => [ 'Home services', 'Handyman' ],
		'home-services-consultation' => [ 'Home services', 'Home consultation' ],
	];

	public static function render(): void {
		$elementor_ready     = did_action( 'elementor/loaded' ) > 0;
		$integration_enabled = 'no' !== get_option( 'bookingistic_elementor_enabled', 'yes' );
		$can_import          = $elementor_ready && $integration_enabled;
		$services            = $can_import ? Service_Repository::all( [ 'status' => 'active' ] ) : [];
		$created_id          = isset( $_GET['template_draft'] ) ? absint( wp_unslash( $_GET['template_draft'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success notice.

		Admin_Assets::page_header(
			__( 'Page Templates', 'bookingistic' ),
			__( 'Start with a landing page for your business. Create a private draft, preview it, then make it yours in Elementor.', 'bookingistic' )
		);

		if ( $created_id && 'draft' === get_post_status( $created_id ) && 'page' === get_post_type( $created_id ) && current_user_can( 'edit_post', $created_id ) ) {
			$elementor_edit_url = add_query_arg( [ 'post' => $created_id, 'action' => 'elementor' ], admin_url( 'post.php' ) );
			echo '<div class="notice notice-success" role="status" aria-live="polite" aria-atomic="true"><p>' . esc_html__( 'Your Elementor landing page draft is ready.', 'bookingistic' ) . ' <a href="' . esc_url( get_preview_post_link( $created_id ) ) . '">' . esc_html__( 'Preview the landing page', 'bookingistic' ) . '</a> · <a href="' . esc_url( $elementor_edit_url ) . '">' . esc_html__( 'Edit with Elementor', 'bookingistic' ) . '</a></p></div>';
		}

		$groups = [];
		foreach ( self::TEMPLATES as $key => $meta ) {
			$path = BOOKINGISTIC_DIR . 'assets/elementor-templates/' . $key . '.json';
			$raw  = is_readable( $path ) ? file_get_contents( $path ) : false;
			$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( ! is_array( $data ) || empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
				continue;
			}
			$copy   = self::preview_copy( $data['content'] );
			$colors = self::preview_colors( $data['content'] );
			$groups[ $meta[0] ][] = [
				'key'     => $key,
				'name'    => $meta[1],
				'title'   => $copy['title'] ?: $meta[1],
				'copy'    => $copy['copy'],
				'button'  => $copy['button'],
				'color'   => $colors[0],
				'color_b' => $colors[1],
			];
		}

		echo '<div class="bookingistic-template-gallery">';
		if ( ! $groups ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No page templates could be loaded. Check that the bundled Elementor templates are present in your Bookingistic installation.', 'bookingistic' ) . '</p></div></div>';
			return;
		}

		$template_count = array_sum( array_map( 'count', $groups ) );
		echo '<section class="bookingistic-template-intro" aria-labelledby="bookingistic-template-intro-title"><div><h2 id="bookingistic-template-intro-title">' . esc_html__( 'Find a starting design', 'bookingistic' ) . '</h2>';
		/* translators: %s: number of available templates. */
		echo '<p>' . esc_html( sprintf( _n( '%s starter layout. The preview shows the design, not live availability.', '%s starter layouts. The previews show the designs, not live availability.', $template_count, 'bookingistic' ), number_format_i18n( $template_count ) ) ) . '</p></div>';
		echo '<ol class="bookingistic-template-steps"><li>' . esc_html__( 'Choose a design', 'bookingistic' ) . '</li><li>' . esc_html__( 'Link a service if you want', 'bookingistic' ) . '</li><li>' . esc_html__( 'Create and review the draft', 'bookingistic' ) . '</li></ol></section>';
		$appearance_url = add_query_arg( 'page', Appearance_Page::PAGE_SLUG, admin_url( 'admin.php' ) );
		echo '<p class="bookingistic-template-alternative"><a href="' . esc_url( $appearance_url ) . '">' . esc_html__( 'Looking for form designs?', 'bookingistic' ) . '</a> ' . esc_html__( 'Appearance changes the booking form and calendar styles. Page Templates create separate draft pages.', 'bookingistic' ) . '</p>';

		echo '<div class="bookingistic-template-setup">';
		if ( ! $elementor_ready ) {
			echo '<p><strong>' . esc_html__( 'Elementor Free required', 'bookingistic' ) . '</strong> ' . esc_html__( 'You can browse layouts now. Activate Elementor Free to create a landing page draft. Elementor Pro is not required.', 'bookingistic' ) . '</p>';
			if ( current_user_can( 'install_plugins' ) ) {
				echo '<a class="button button-secondary" href="' . esc_url( admin_url( 'plugin-install.php?s=Elementor&tab=search&type=term' ) ) . '">' . esc_html__( 'Get Elementor Free', 'bookingistic' ) . '</a>';
			}
		} elseif ( ! $integration_enabled ) {
			$integrations_url = add_query_arg( 'page', 'bookingistic-integrations', admin_url( 'admin.php' ) );
			echo '<p><strong>' . esc_html__( 'Elementor integration off', 'bookingistic' ) . '</strong> ' . esc_html__( 'Enable the Bookingistic Elementor integration to create drafts.', 'bookingistic' ) . '</p><a class="button button-secondary" href="' . esc_url( $integrations_url ) . '">' . esc_html__( 'Open Integrations', 'bookingistic' ) . '</a>';
		} elseif ( ! $services ) {
			$services_url = add_query_arg( 'page', 'bookingistic-services', admin_url( 'admin.php' ) );
			echo '<p id="bookingistic-template-service-help"><strong>' . esc_html__( 'No active services', 'bookingistic' ) . '</strong> ' . esc_html__( 'You can still create a draft. Add or activate a service, then select it in the Bookingistic form widget before publishing.', 'bookingistic' ) . '</p><a class="button button-secondary" href="' . esc_url( $services_url ) . '">' . esc_html__( 'Open Services', 'bookingistic' ) . '</a>';
		} else {
			echo '<p id="bookingistic-template-service-help"><strong>' . esc_html__( 'Ready to create drafts', 'bookingistic' ) . '</strong> ' . esc_html__( 'Linking an active service configures the form in this draft only. It does not create or change a service. If you skip this, configure the form in Elementor before publishing.', 'bookingistic' ) . '</p>';
		}
		echo '</div>';

		echo '<nav class="bookingistic-template-nav" aria-label="' . esc_attr__( 'Jump to a template category', 'bookingistic' ) . '"><ul>';
		foreach ( $groups as $family => $templates ) {
			$id = 'bookingistic-template-category-' . sanitize_title( $family );
			echo '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( $family ) . ' <span aria-hidden="true">' . esc_html( number_format_i18n( count( $templates ) ) ) . '</span></a></li>';
		}
		echo '</ul></nav>';

		foreach ( $groups as $family => $templates ) {
			$id = 'bookingistic-template-category-' . sanitize_title( $family );
			echo '<section class="bookingistic-template-family" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '" tabindex="-1">' . esc_html( $family ) . '</h2><div class="bookingistic-template-grid">';
			foreach ( $templates as $template ) {
				self::render_card( $template, $services, $can_import );
			}
			echo '</div></section>';
		}
		echo '</div>';
	}

	private static function render_card( array $template, array $services, bool $can_import ): void {
		$id = 'bookingistic-template-' . $template['key'];
		echo '<article class="bookingistic-template-card" aria-labelledby="' . esc_attr( $id ) . '">';
		echo '<div class="bookingistic-template-demo" aria-hidden="true" style="--template-color:' . esc_attr( $template['color'] ) . ';--template-color-b:' . esc_attr( $template['color_b'] ) . '">';
		echo '<div class="bookingistic-template-demo__inner"><strong>' . esc_html( $template['title'] ) . '</strong><span>' . esc_html( $template['copy'] ) . '</span><em>' . esc_html( $template['button'] ?: __( 'Choose a time', 'bookingistic' ) ) . '</em></div>';
		echo '<div class="bookingistic-template-demo__form"><b>' . esc_html__( 'Booking form', 'bookingistic' ) . '</b><span>' . esc_html__( 'Choose a date', 'bookingistic' ) . '</span><span>' . esc_html__( 'Pick a time', 'bookingistic' ) . '</span></div></div>';
		echo '<div class="bookingistic-template-card__body"><div class="bookingistic-template-card__meta">' . esc_html__( 'Landing page · Elementor Free', 'bookingistic' ) . '</div>';
		echo '<h3 id="' . esc_attr( $id ) . '">' . esc_html( $template['name'] ) . '</h3><p>' . esc_html( $template['title'] ) . '</p>';

		if ( $can_import ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=bookingistic-templates' ) ) . '">';
			wp_nonce_field( 'bookingistic_template_import', '_bookingistic_template_nonce' );
			echo '<input type="hidden" name="bookingistic_admin_action" value="bookingistic_template_import"><input type="hidden" name="template_key" value="' . esc_attr( $template['key'] ) . '">';
			if ( $services ) {
				echo '<label for="' . esc_attr( $id . '-service' ) . '">' . esc_html__( 'Link an active service (optional)', 'bookingistic' ) . '</label><select id="' . esc_attr( $id . '-service' ) . '" name="service_slug" aria-describedby="bookingistic-template-service-help"><option value="">' . esc_html__( 'Configure the form later', 'bookingistic' ) . '</option>';
				foreach ( $services as $service ) {
					echo '<option value="' . esc_attr( $service['slug'] ) . '">' . esc_html( $service['name'] ) . '</option>';
				}
				echo '</select>';
			}
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Create preview draft', 'bookingistic' ) . '<span class="screen-reader-text">: ' . esc_html( $template['name'] ) . '</span></button></form>';
		} else {
			echo '<span class="bookingistic-template-card__status">' . esc_html__( 'Design preview only', 'bookingistic' ) . '</span>';
		}
		echo '</div></article>';
	}

	public static function maybe_import(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified before processing the form.
		if ( 'bookingistic_template_import' !== sanitize_key( wp_unslash( $_POST['bookingistic_admin_action'] ?? '' ) ) ) {
			return;
		}
		\Bookingistic\Core\Capabilities::verify( \Bookingistic\Core\Capabilities::MANAGE );
		check_admin_referer( 'bookingistic_template_import', '_bookingistic_template_nonce' );
		if ( ! did_action( 'elementor/loaded' ) || 'no' === get_option( 'bookingistic_elementor_enabled', 'yes' ) ) {
			wp_die( esc_html__( 'Activate Elementor Free and enable the Bookingistic Elementor integration before importing a page template.', 'bookingistic' ) );
		}
		$key = sanitize_key( wp_unslash( $_POST['template_key'] ?? '' ) );
		$service_slug = sanitize_title( wp_unslash( $_POST['service_slug'] ?? '' ) );
		$post_id = self::create_draft( $key, $service_slug );
		if ( is_wp_error( $post_id ) ) {
			wp_die( esc_html( $post_id->get_error_message() ) );
		}
		wp_safe_redirect( add_query_arg( 'template_draft', (int) $post_id, admin_url( 'admin.php?page=bookingistic-templates' ) ) );
		exit;
	}

	/** Create a WordPress draft populated with Elementor data from the local pack. */
	public static function create_draft( string $key, string $service_slug = '' ) {
		if ( ! isset( self::TEMPLATES[ $key ] ) ) {
			return new \WP_Error( 'bookingistic_template_missing', __( 'That page template is not available.', 'bookingistic' ) );
		}
		$path = BOOKINGISTIC_DIR . 'assets/elementor-templates/' . $key . '.json';
		$raw  = is_readable( $path ) ? file_get_contents( $path ) : false;
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) || empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
			return new \WP_Error( 'bookingistic_template_invalid', __( 'The selected template could not be read.', 'bookingistic' ) );
		}
		if ( $service_slug ) {
			$service = Service_Repository::find_by_slug( sanitize_title( $service_slug ) );
			if ( ! $service || 'active' !== $service['status'] ) {
				return new \WP_Error( 'bookingistic_template_service_invalid', __( 'Choose an active service from this site.', 'bookingistic' ) );
			}
			self::map_service( $data['content'], $service['slug'] );
		}

		$post_id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => sanitize_text_field( self::TEMPLATES[ $key ][1] ),
				'post_content' => '',
			],
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data['content'] ) ) );
		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $post_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' );
		update_post_meta( $post_id, '_elementor_page_settings', $data['page_settings'] ?? [] );
		update_post_meta( $post_id, '_wp_page_template', 'elementor_canvas' );
		// Generate this draft's Elementor styles immediately so its preview
		// shows the imported design before the owner opens the editor.
		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			$css_file      = new \Elementor\Core\Files\CSS\Post( $post_id );
			$css_directory = dirname( $css_file->get_path() );
			if ( ! is_dir( $css_directory ) ) {
				wp_mkdir_p( $css_directory );
			}
			if ( is_dir( $css_directory ) && wp_is_writable( $css_directory ) ) {
				$css_file->update();
			}
		}
		return (int) $post_id;
	}

	private static function map_service( array &$elements, string $service_slug ): void {
		foreach ( $elements as &$element ) {
			if ( 'bookingistic_form' === ( $element['widgetType'] ?? '' ) ) {
				$element['settings']['service_slug'] = $service_slug;
				$element['settings']['require_explicit_service'] = 'yes';
				$element['settings']['service_id'] = '0';
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::map_service( $element['elements'], $service_slug );
			}
		}
		unset( $element );
	}

	private static function preview_colors( array $elements ): array {
		foreach ( $elements as $element ) {
			$color_a = $element['settings']['background_color'] ?? '';
			$color_b = $element['settings']['background_color_b'] ?? '';
			if ( is_string( $color_a ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $color_a ) ) {
				if ( ! is_string( $color_b ) || ! preg_match( '/^#[0-9a-fA-F]{6}$/', $color_b ) ) {
					$color_b = '#10233f';
				}
				return [ $color_a, $color_b ];
			}
		}
		return [ '#193b50', '#10233f' ];
	}

	private static function preview_copy( array $elements ): array {
		$copy = [ 'title' => '', 'copy' => '', 'button' => '' ];
		foreach ( $elements as $element ) {
			if ( 'heading' === ( $element['widgetType'] ?? '' ) && ! empty( $element['settings']['title'] ) ) {
				$copy['title'] = sanitize_text_field( $element['settings']['title'] );
			} elseif ( 'text-editor' === ( $element['widgetType'] ?? '' ) && ! empty( $element['settings']['editor'] ) && ! $copy['copy'] ) {
				$copy['copy'] = sanitize_text_field( wp_strip_all_tags( $element['settings']['editor'] ) );
			} elseif ( 'button' === ( $element['widgetType'] ?? '' ) && ! empty( $element['settings']['text'] ) && ! $copy['button'] ) {
				$copy['button'] = sanitize_text_field( $element['settings']['text'] );
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$child_copy = self::preview_copy( $element['elements'] );
				foreach ( $copy as $key => $value ) {
					if ( ! $value && ! empty( $child_copy[ $key ] ) ) {
						$copy[ $key ] = $child_copy[ $key ];
					}
				}
			}
		}
		return $copy;
	}
}
