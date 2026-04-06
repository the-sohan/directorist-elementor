<?php
/**
 * Listings filters widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use Directorist\Directorist_Listing_Search_Form;
use Directorist\Helper;
use Elementor\Controls_Manager;

class ListingsFiltersWidget extends AbstractLoopUtilityWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listings_filters';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listings Filters', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-filter';
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_filters_content',
			[
				'label' => __( 'Filters', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_text',
			[
				'label'       => __( 'Filters Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Filters', 'directorist-elementor' ),
				'placeholder' => __( 'Filters', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'reset_text',
			[
				'label'       => __( 'Reset Text', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Clear All', 'directorist-elementor' ),
				'placeholder' => __( 'Clear All', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'mobile_floating',
			[
				'label'        => __( 'Mobile Floating Panel', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the filters widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings   = $this->get_settings_for_display();
		$rendered   = false;

		$this->with_active_loop_context(
			function() use ( $settings, &$rendered ) {
				$controller = $this->get_cloned_loop_controller();

				if (
					! $controller ||
					! class_exists( Directorist_Listing_Search_Form::class ) ||
					! class_exists( Helper::class )
				) {
					return;
				}

				$controller->options['sidebar_filter_text'] = '' !== trim( (string) ( $settings['filters_text'] ?? '' ) )
					? (string) $settings['filters_text']
					: (string) ( $controller->options['sidebar_filter_text'] ?? __( 'Filters', 'directorist-elementor' ) );

				$search_field_atts = array_filter(
					(array) ( $controller->atts ?? [] ),
					static function( $key ) {
						return 0 === strpos( (string) $key, 'filter_' );
					},
					ARRAY_FILTER_USE_KEY
				);
				$search_form       = new Directorist_Listing_Search_Form( 'search_result', (int) $controller->current_listing_type, $search_field_atts );

				if ( '' !== trim( (string) ( $settings['reset_text'] ?? '' ) ) ) {
					$search_form->options['reset_sidebar_filters_text'] = (string) $settings['reset_text'];
				}

				$classes = [
					'directorist-elementor-listings-filters',
					'directorist-elementor-listings-archive-filters',
				];

				if ( 'yes' === (string) ( $settings['mobile_floating'] ?? '' ) ) {
					$classes[] = 'directorist-gbi-filters-mobile-floating';
				}

				$attributes = $this->build_loop_utility_attributes( $classes );

				echo '<div ' . $this->format_html_attributes( $attributes ) . '>';

				if ( 'yes' === (string) ( $settings['mobile_floating'] ?? '' ) ) {
					printf(
						'<button type="button" class="directorist-gbi-filters-mobile-overlay" aria-label="%s"></button>',
						esc_attr__( 'Close filters', 'directorist-elementor' )
					);
				}

				Helper::get_template(
					'archive/advance-search-form',
					[
						'listings'   => $controller,
						'searchform' => $search_form,
					]
				);

				echo '</div>';

				$rendered = true;
			}
		);

		if ( ! $rendered ) {
			$this->render_loop_context_placeholder(
				__( 'Listings Filters', 'directorist-elementor' ),
				__( 'Place this widget inside Listings Loop to render the active directory filter panel.', 'directorist-elementor' )
			);
		}
	}
}
