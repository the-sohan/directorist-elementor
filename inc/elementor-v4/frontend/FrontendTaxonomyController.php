<?php
/**
 * Frontend taxonomy AJAX controller.
 *
 * Handles AJAX directory-type tab switching for All Categories / All Locations widgets.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Frontend;

use DirectoristElementor\Traits\Singleton;

class FrontendTaxonomyController {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'wp_ajax_directorist_elementor_v4_taxonomy_switch', [ $this, 'handle_taxonomy_switch' ] );
		add_action( 'wp_ajax_nopriv_directorist_elementor_v4_taxonomy_switch', [ $this, 'handle_taxonomy_switch' ] );
	}

	/**
	 * Re-render a taxonomy shortcode for the requested directory type.
	 *
	 * @return void
	 */
	public function handle_taxonomy_switch(): void {
		check_ajax_referer( 'directorist_elementor_v4_frontend', 'nonce' );

		$raw_payload = wp_unslash( (string) ( $_POST['payload'] ?? '' ) );
		$payload     = '' !== $raw_payload ? json_decode( $raw_payload, true ) : null;

		if ( ! is_array( $payload ) ) {
			wp_send_json_error( [ 'message' => 'Invalid payload.' ], 400 );
		}

		$shortcode       = sanitize_key( (string) ( $payload['shortcode'] ?? '' ) );
		$allowed          = [ 'directorist_all_categories', 'directorist_all_locations' ];

		if ( ! in_array( $shortcode, $allowed, true ) ) {
			wp_send_json_error( [ 'message' => 'Invalid shortcode.' ], 400 );
		}

		$atts              = is_array( $payload['atts'] ?? null ) ? (array) $payload['atts'] : [];
		$active_type       = sanitize_text_field( (string) ( $payload['activeDirectoryType'] ?? '' ) );
		$show_all_tab      = ! empty( $payload['showAllTab'] );
		$all_tab_icon_html = wp_kses_post( (string) ( $payload['allTabIconHtml'] ?? '' ) );

		// Keep all directory_type slugs in the shortcode so the nav tabs persist.
		// Only change default_directory_type to the clicked tab so items filter correctly.
		if ( '' !== $active_type && 'all' !== $active_type ) {
			$atts['default_directory_type'] = $active_type;
		} elseif ( 'all' === $active_type ) {
			// For "All" tab, remove the default so all items show.
			unset( $atts['default_directory_type'] );
		}

		// Inject directory_type into $_GET so the core template marks the correct tab as active.
		if ( 'all' === $active_type ) {
			$_GET['directory_type'] = 'all';
		} elseif ( '' !== $active_type ) {
			$_GET['directory_type'] = $active_type;
		}

		// Handle pagination.
		$paged = absint( $atts['paged'] ?? 1 );
		if ( $paged > 1 ) {
			$_GET['paged'] = $paged;
			set_query_var( 'paged', $paged );
		}
		unset( $atts['paged'] );

		// Sanitize attributes.
		$sanitized_atts = [];
		foreach ( $atts as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( is_array( $value ) ) {
				$value = implode( ',', array_filter( array_map( 'sanitize_text_field', $value ) ) );
			} else {
				$value = sanitize_text_field( (string) $value );
			}
			if ( '' !== $value ) {
				$sanitized_atts[ $key ] = $value;
			}
		}

		// Build and render shortcode.
		$pairs = [];
		foreach ( $sanitized_atts as $attr_name => $attr_value ) {
			$pairs[] = sprintf( '%s="%s"', esc_attr( $attr_name ), esc_attr( $attr_value ) );
		}

		$shortcode_string = sprintf(
			'[%s%s]',
			$shortcode,
			empty( $pairs ) ? '' : ' ' . implode( ' ', $pairs )
		);

		$previous_get   = $_GET;
		$previous_paged = get_query_var( 'paged', 0 );
		$html           = do_shortcode( $shortcode_string );
		$_GET           = $previous_get;
		set_query_var( 'paged', $previous_paged );

		// Process All tab: remove or replace icon.
		if ( ! $show_all_tab ) {
			$html = preg_replace(
				'/<li[^>]*class="[^"]*list-inline-item[^"]*"[^>]*>\s*<a[^>]*href="[^"]*directory_type=all[^"]*"[^>]*>.*?<\/a>\s*<\/li>/si',
				'',
				$html
			);
		} elseif ( '' !== $all_tab_icon_html ) {
			$html = preg_replace_callback(
				'/(<a[^>]*href="[^"]*directory_type=all[^"]*"[^>]*>)\s*(?:<(?:i|span)[^>]*>.*?<\/(?:i|span)>)\s*/si',
				static function ( array $matches ) use ( $all_tab_icon_html ): string {
					return $matches[1] . $all_tab_icon_html . ' ';
				},
				$html
			);
		}

		// Neutralize all tab link hrefs to prevent query-arg navigation.
		// The frontend JS handles clicks via AJAX instead.
		$html = preg_replace(
			'/(<a[^>]*class="[^"]*directorist-type-nav__link[^"]*"[^>]*)href="[^"]*"/si',
			'$1href="#"',
			$html
		);

		// Neutralize pagination links — replace hrefs with # and add data-page attribute.
		// Matches ?page=N, ?paged=N, and /page/N/ patterns.
		$html = preg_replace_callback(
			'/(<a[^>]*)href="([^"]*)"([^>]*class="[^"]*page-numbers[^"]*")/si',
			static function ( array $matches ): string {
				$href = $matches[2];
				$page = 1;
				if ( preg_match( '/[?&](?:paged|page)=(\d+)/', $href, $pm ) ) {
					$page = (int) $pm[1];
				} elseif ( preg_match( '/\/page\/(\d+)/', $href, $pm ) ) {
					$page = (int) $pm[1];
				}
				return $matches[1] . 'href="#" data-page="' . esc_attr( (string) $page ) . '"' . $matches[3];
			},
			$html
		);

		wp_send_json_success( [ 'html' => $html ] );
	}
}
