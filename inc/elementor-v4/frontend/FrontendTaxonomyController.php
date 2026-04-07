<?php
/**
 * Frontend taxonomy AJAX controller.
 *
 * Handles AJAX directory-type tab switching and pagination
 * for All Categories / All Locations widgets.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Frontend;

use DirectoristElementor\Traits\Singleton;

class FrontendTaxonomyController {
	use Singleton;

	protected function __construct() {
		add_action( 'wp_ajax_directorist_elementor_v4_taxonomy_switch', [ $this, 'handle_taxonomy_switch' ] );
		add_action( 'wp_ajax_nopriv_directorist_elementor_v4_taxonomy_switch', [ $this, 'handle_taxonomy_switch' ] );
	}

	/**
	 * Re-render a taxonomy shortcode for the requested directory type / page.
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

		$shortcode = sanitize_key( (string) ( $payload['shortcode'] ?? '' ) );
		$allowed   = [ 'directorist_all_categories', 'directorist_all_locations' ];

		if ( ! in_array( $shortcode, $allowed, true ) ) {
			wp_send_json_error( [ 'message' => 'Invalid shortcode.' ], 400 );
		}

		$atts            = is_array( $payload['atts'] ?? null ) ? (array) $payload['atts'] : [];
		$active_type     = sanitize_text_field( (string) ( $payload['activeDirectoryType'] ?? '' ) );
		$show_all_tab    = ! empty( $payload['showAllTab'] );
		$all_tab_icon    = is_array( $payload['allTabIcon'] ?? null ) ? (array) $payload['allTabIcon'] : [];
		$slider_settings = is_array( $payload['slider'] ?? null ) ? (array) $payload['slider'] : [];

		// Render the All tab icon server-side from icon data.
		$all_tab_icon_html = '';
		if ( $show_all_tab && ! empty( $all_tab_icon['value'] ) && class_exists( '\Elementor\Icons_Manager' ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon(
				$all_tab_icon,
				[ 'aria-hidden' => 'true', 'style' => 'width:1em;height:1em;vertical-align:middle;fill:currentColor;' ]
			);
			$all_tab_icon_html = ob_get_clean();
		}

		// Set default_directory_type to filter items for the active tab.
		if ( '' !== $active_type && 'all' !== $active_type ) {
			$atts['default_directory_type'] = $active_type;
		} elseif ( 'all' === $active_type ) {
			unset( $atts['default_directory_type'] );
		}

		// Handle pagination.
		$paged = absint( $atts['paged'] ?? 1 );
		unset( $atts['paged'] );

		// Slider mode: load all items.
		$is_slider = ! empty( $slider_settings ) && 'slider' === ( $slider_settings['display_mode'] ?? '' );
		if ( $is_slider ) {
			foreach ( [ 'cat_per_page', 'loc_per_page' ] as $per_page_key ) {
				if ( isset( $atts[ $per_page_key ] ) ) {
					$atts[ $per_page_key ] = 9999;
				}
			}
		}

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

		// Build shortcode string.
		$pairs = [];
		foreach ( $sanitized_atts as $attr_name => $attr_value ) {
			$pairs[] = sprintf( '%s="%s"', esc_attr( $attr_name ), esc_attr( $attr_value ) );
		}

		$shortcode_string = sprintf(
			'[%s%s]',
			$shortcode,
			empty( $pairs ) ? '' : ' ' . implode( ' ', $pairs )
		);

		// Set up globals for the shortcode render.
		$previous_get   = $_GET;
		$previous_paged = get_query_var( 'paged', 0 );

		if ( 'all' === $active_type ) {
			$_GET['directory_type'] = 'all';
		} elseif ( '' !== $active_type ) {
			$_GET['directory_type'] = $active_type;
		}

		if ( $paged > 1 ) {
			$_GET['paged'] = $paged;
			set_query_var( 'paged', $paged );
		}

		$html = do_shortcode( $shortcode_string );

		// Restore globals.
		$_GET = $previous_get;
		set_query_var( 'paged', $previous_paged );

		// --- Post-processing ---

		// All tab: remove or replace icon.
		if ( ! $show_all_tab ) {
			$html = preg_replace(
				'/<li[^>]*class="[^"]*list-inline-item[^"]*"[^>]*>\s*<a[^>]*href="[^"]*directory_type=all[^"]*"[^>]*>.*?<\/a>\s*<\/li>/si',
				'',
				$html
			);
		} elseif ( '' !== $all_tab_icon_html ) {
			$html = preg_replace_callback(
				'/(<a[^>]*href="[^"]*directory_type=all[^"]*"[^>]*>)\s*(<i[^>]*>(?:<\/i>)?)\s*/si',
				static function ( array $matches ) use ( $all_tab_icon_html ): string {
					return $matches[1] . $all_tab_icon_html . ' ';
				},
				$html
			);
		}

		// Neutralize tab link hrefs and ensure all tabs have data-listing_type.
		$html = preg_replace_callback(
			'/(<a[^>]*class="[^"]*directorist-type-nav__link[^"]*"[^>]*)href="([^"]*)"/si',
			static function ( array $matches ): string {
				$attrs = $matches[1];
				$href  = $matches[2];

				if ( false !== strpos( $href, 'directory_type=all' ) && false === strpos( $attrs, 'data-listing_type' ) ) {
					$attrs .= ' data-listing_type="all" ';
				}

				return $attrs . 'href="#"';
			},
			$html
		);

		// Neutralize pagination links.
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

		// Apply slider transformation if in slider mode.
		if ( $is_slider && class_exists( 'DOMDocument' ) ) {
			$html = $this->convert_to_slider_static( $html, $slider_settings, $shortcode );
		}

		wp_send_json_success( [ 'html' => $html ] );
	}

	/**
	 * Static version of the slider conversion for AJAX context.
	 *
	 * @param string              $content  HTML content.
	 * @param array<string,mixed> $settings Slider settings.
	 * @param string              $shortcode Shortcode tag for type detection.
	 * @return string
	 */
	protected function convert_to_slider_static( string $content, array $settings, string $shortcode ): string {
		if ( '' === trim( $content ) ) {
			return $content;
		}

		$slides_per_view_desktop = max( 1, min( 12, (int) ( $settings['slides_per_view'] ?? 3 ) ) );
		$slides_per_view_tablet  = max( 1, min( 12, (int) ( $settings['slides_per_view_tablet'] ?? 2 ) ) );
		$slides_per_view_mobile  = max( 1, min( 12, (int) ( $settings['slides_per_view_mobile'] ?? 1 ) ) );
		$show_arrows             = ! empty( $settings['show_arrow_navigation'] );
		$show_dots               = ! empty( $settings['show_dot_navigation'] );
		$autoplay                = ! empty( $settings['slider_autoplay'] );
		$transition_speed        = max( 100, (int) ( $settings['transition_speed'] ?? 500 ) );
		$slider_effect           = sanitize_key( (string) ( $settings['slider_effect'] ?? 'slide' ) );
		$grid_rows               = max( 1, min( 6, (int) ( $settings['slider_grid_rows'] ?? 2 ) ) );
		$pause_on_hover          = isset( $settings['pause_on_hover'] ) ? ! empty( $settings['pause_on_hover'] ) : true;
		$autoplay_delay          = max( 100, (int) ( $settings['autoplay_delay'] ?? 3000 ) );

		$valid_effects = [ 'slide', 'fade', 'grid', 'thumb', 'creative', 'cards', 'cube', 'flip', 'coverflow' ];
		if ( ! in_array( $slider_effect, $valid_effects, true ) ) {
			$slider_effect = 'slide';
		}

		$space_between    = 16;
		$breakpoints      = [
			0    => [ 'slidesPerView' => $slides_per_view_mobile, 'spaceBetween' => 10 ],
			768  => [ 'slidesPerView' => $slides_per_view_tablet, 'spaceBetween' => 14 ],
			1200 => [ 'slidesPerView' => $slides_per_view_desktop, 'spaceBetween' => 16 ],
		];
		$breakpoints_json = wp_json_encode( $breakpoints );

		$taxonomy_type = 'directorist_all_categories' === $shortcode ? 'categories' : 'locations';
		$slider_suffix = '--' . $taxonomy_type;

		$previous_libxml_state = libxml_use_internal_errors( true );
		$document              = new \DOMDocument( '1.0', 'UTF-8' );
		$wrapper_id            = 'directorist-taxonomy-slider-root-' . wp_rand( 1000, 999999 );
		$load_options          = ( defined( 'LIBXML_HTML_NOIMPLIED' ) ? LIBXML_HTML_NOIMPLIED : 0 )
			| ( defined( 'LIBXML_HTML_NODEFDTD' ) ? LIBXML_HTML_NODEFDTD : 0 );

		$loaded = $document->loadHTML(
			sprintf( '<?xml encoding="utf-8" ?><div id="%1$s">%2$s</div>', esc_attr( $wrapper_id ), $content ),
			$load_options
		);

		libxml_clear_errors();
		libxml_use_internal_errors( $previous_libxml_state );

		if ( ! $loaded ) {
			return $content;
		}

		$xpath  = new \DOMXPath( $document );
		$tracks = $xpath->query(
			'//*[contains(concat(" ", normalize-space(@class), " "), " taxonomy-category-wrapper ") or contains(concat(" ", normalize-space(@class), " "), " taxonomy-location-wrapper ") or contains(concat(" ", normalize-space(@class), " "), " atbdp-no-margin ")]'
		);

		if ( ! ( $tracks instanceof \DOMNodeList ) || 0 === $tracks->length ) {
			return $content;
		}

		$track_elements = [];
		foreach ( $tracks as $track ) {
			if ( $track instanceof \DOMElement ) {
				$track_elements[] = $track;
			}
		}

		foreach ( $track_elements as $track ) {
			$track_class_name = trim( (string) $track->getAttribute( 'class' ) );
			$child_nodes      = [];
			foreach ( $track->childNodes as $cn ) {
				$child_nodes[] = $cn;
			}

			$slide_nodes = [];
			$fixed_nodes = [];

			foreach ( $child_nodes as $cn ) {
				if ( ! ( $cn instanceof \DOMElement ) ) {
					continue;
				}
				$cc      = trim( (string) $cn->getAttribute( 'class' ) );
				$is_col  = 1 === preg_match( '/(^|\s)(directorist-col-[^\s]+|col-[^\s]+)/', $cc );
				$is_fix  = false !== strpos( ' ' . preg_replace( '/\s+/', ' ', $track_class_name ) . ' ', ' atbdp-no-margin ' )
					&& false !== strpos( ' ' . preg_replace( '/\s+/', ' ', $cc ) . ' ', ' directorist-col-12 ' );

				if ( $is_col && ! $is_fix ) {
					$slide_nodes[] = $cn;
				} else {
					$fixed_nodes[] = $cn;
				}
			}

			if ( empty( $slide_nodes ) ) {
				continue;
			}

			$parent_node = $track->parentNode;
			if ( ! $parent_node ) {
				continue;
			}

			$slider_class = 'directorist-swiper directorist-swiper-listing directorist-gbi-taxonomy-slider directorist-gbi-taxonomy-slider' . $slider_suffix;
			$slider_node  = $document->createElement( 'div' );
			$slider_node->setAttribute( 'class', $slider_class );
			$slider_node->setAttribute( 'data-gbi-slides-per-view', (string) $slides_per_view_desktop );
			$slider_node->setAttribute( 'data-gbi-space-between', (string) $space_between );
			$slider_node->setAttribute( 'data-gbi-show-arrows', $show_arrows ? 'true' : 'false' );
			$slider_node->setAttribute( 'data-gbi-show-dots', $show_dots ? 'true' : 'false' );
			$slider_node->setAttribute( 'data-gbi-transition-speed', (string) $transition_speed );
			$slider_node->setAttribute( 'data-gbi-autoplay', $autoplay ? 'true' : 'false' );
			$slider_node->setAttribute( 'data-gbi-effect', $slider_effect );
			$slider_node->setAttribute( 'data-gbi-grid-rows', (string) $grid_rows );
			$slider_node->setAttribute( 'data-gbi-pause-on-hover', $pause_on_hover ? 'true' : 'false' );
			$slider_node->setAttribute( 'data-gbi-delay', (string) $autoplay_delay );
			$slider_node->setAttribute( 'data-sw-items', (string) $slides_per_view_desktop );
			$slider_node->setAttribute( 'data-sw-margin', (string) $space_between );
			$slider_node->setAttribute( 'data-sw-loop', 'true' );
			$slider_node->setAttribute( 'data-sw-perslide', '1' );
			$slider_node->setAttribute( 'data-sw-speed', (string) $transition_speed );
			$slider_node->setAttribute( 'data-sw-delay', (string) $autoplay_delay );
			$slider_node->setAttribute( 'data-sw-autoplay', $autoplay ? 'true' : 'false' );
			$slider_node->setAttribute( 'data-sw-effect', $slider_effect );
			$slider_node->setAttribute( 'data-sw-grid-rows', (string) $grid_rows );
			$slider_node->setAttribute( 'data-sw-pause-on-hover', $pause_on_hover ? 'true' : 'false' );

			if ( is_string( $breakpoints_json ) && '' !== $breakpoints_json ) {
				$slider_node->setAttribute( 'data-gbi-breakpoints', $breakpoints_json );
				$slider_node->setAttribute( 'data-sw-responsive', $breakpoints_json );
			}

			$swiper_wrapper = $document->createElement( 'div' );
			$swiper_wrapper->setAttribute( 'class', 'swiper-wrapper directorist-gbi-taxonomy-slider__wrapper' );

			foreach ( $slide_nodes as $sn ) {
				$ec = trim( (string) $sn->getAttribute( 'class' ) );
				$nc = ( false === strpos( ' ' . preg_replace( '/\s+/', ' ', $ec ) . ' ', ' swiper-slide ' ) )
					? ( '' === $ec ? 'swiper-slide' : $ec . ' swiper-slide' )
					: $ec;
				$sn->setAttribute( 'class', $nc );
				$swiper_wrapper->appendChild( $sn );
			}

			$slider_node->appendChild( $swiper_wrapper );

			if ( $show_arrows ) {
				$nav_node = $document->createElement( 'div' );
				$nav_node->setAttribute( 'class', 'directorist-swiper__navigation directorist-gbi-taxonomy-slider__navigation' );

				$prev = $document->createElement( 'div' );
				$prev->setAttribute( 'class', 'directorist-swiper__nav directorist-swiper__nav--prev directorist-swiper__nav--prev-listing directorist-gbi-taxonomy-slider__arrow directorist-gbi-taxonomy-slider__arrow--prev' );
				$ps = $document->createElement( 'span' );
				$ps->setAttribute( 'aria-hidden', 'true' );
				$ps->appendChild( $document->createTextNode( "\xE2\x80\xB9" ) );
				$prev->appendChild( $ps );

				$next = $document->createElement( 'div' );
				$next->setAttribute( 'class', 'directorist-swiper__nav directorist-swiper__nav--next directorist-swiper__nav--next-listing directorist-gbi-taxonomy-slider__arrow directorist-gbi-taxonomy-slider__arrow--next' );
				$ns = $document->createElement( 'span' );
				$ns->setAttribute( 'aria-hidden', 'true' );
				$ns->appendChild( $document->createTextNode( "\xE2\x80\xBA" ) );
				$next->appendChild( $ns );

				$nav_node->appendChild( $prev );
				$nav_node->appendChild( $next );
				$slider_node->appendChild( $nav_node );
			}

			if ( $show_dots ) {
				$pag_node = $document->createElement( 'div' );
				$pag_node->setAttribute( 'class', 'directorist-swiper__pagination directorist-swiper__pagination--listing directorist-gbi-taxonomy-slider__pagination' );
				$slider_node->appendChild( $pag_node );
			}

			foreach ( $fixed_nodes as $fn ) {
				$parent_node->insertBefore( $fn, $track );
			}

			$parent_node->replaceChild( $slider_node, $track );
		}

		$root_wrapper = $document->getElementById( $wrapper_id );
		if ( ! ( $root_wrapper instanceof \DOMElement ) ) {
			return $content;
		}

		$updated = '';
		foreach ( $root_wrapper->childNodes as $cn ) {
			$updated .= $document->saveHTML( $cn );
		}

		return '' !== trim( $updated ) ? $updated : $content;
	}
}
