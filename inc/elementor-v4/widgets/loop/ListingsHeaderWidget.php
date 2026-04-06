<?php
/**
 * Listings header widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use Elementor\Controls_Manager;

class ListingsHeaderWidget extends AbstractLoopUtilityWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listings_header';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listings Header', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-posts-ticker';
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_header_content',
			[
				'label' => __( 'Header', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'show_listings_count',
			[
				'label'        => __( 'Show Listings Count', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->add_control(
			'listings_count_text',
			[
				'label'       => __( 'Listings Count Text', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Listings Found', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'show_view_switcher',
			[
				'label'        => __( 'Show View Switcher', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->add_control(
			'view_type',
			[
				'label'       => __( 'Available Views', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => [ 'grid', 'list', 'map' ],
				'options'     => [
					'grid' => __( 'Grid', 'directorist-elementor' ),
					'list' => __( 'List', 'directorist-elementor' ),
					'map'  => __( 'Map', 'directorist-elementor' ),
				],
				'condition'   => [
					'show_view_switcher' => 'yes',
				],
			]
		);

		$this->add_control(
			'enable_sorting',
			[
				'label'        => __( 'Enable Sorting', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->add_control(
			'sort_by_label',
			[
				'label'       => __( 'Sort By Label', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Sort By', 'directorist-elementor' ),
				'condition'   => [
					'enable_sorting' => 'yes',
				],
			]
		);

		$this->add_control(
			'sort_by',
			[
				'label'       => __( 'Sort Options', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => [ 'a_z', 'z_a', 'latest', 'oldest', 'popular', 'price_low_high', 'price_high_low', 'random' ],
				'options'     => [
					'a_z'             => __( 'Title A-Z', 'directorist-elementor' ),
					'z_a'             => __( 'Title Z-A', 'directorist-elementor' ),
					'latest'          => __( 'Latest', 'directorist-elementor' ),
					'oldest'          => __( 'Oldest', 'directorist-elementor' ),
					'popular'         => __( 'Popular', 'directorist-elementor' ),
					'price_low_high'  => __( 'Price Low-High', 'directorist-elementor' ),
					'price_high_low'  => __( 'Price High-Low', 'directorist-elementor' ),
					'random'          => __( 'Random', 'directorist-elementor' ),
				],
				'condition'   => [
					'enable_sorting' => 'yes',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the header widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings   = $this->get_settings_for_display();
		$rendered   = false;

		$this->with_active_loop_context(
			function() use ( $settings, &$rendered ) {
				$controller = $this->get_cloned_loop_controller();

				if ( ! $controller || ! method_exists( $controller, 'header_bar_template' ) ) {
					return;
				}

				if ( 'yes' !== (string) ( $settings['show_listings_count'] ?? 'yes' ) ) {
					$controller->header_title = '';
				} elseif ( '' !== trim( (string) ( $settings['listings_count_text'] ?? '' ) ) ) {
					$controller->header_title = (string) $settings['listings_count_text'];
				}

				$controller->display_viewas_dropdown = 'yes' === (string) ( $settings['show_view_switcher'] ?? 'yes' );
				$controller->display_sortby_dropdown = 'yes' === (string) ( $settings['enable_sorting'] ?? 'yes' );

				if ( $controller->display_viewas_dropdown ) {
					$view_types = array_values(
						array_filter(
							array_map(
								static fn( $view_type ): string => sanitize_key( (string) $view_type ),
								(array) ( $settings['view_type'] ?? [ 'grid', 'list', 'map' ] )
							),
							static fn( string $view_type ): bool => in_array( $view_type, [ 'grid', 'list', 'map' ], true )
						)
					);

					if ( empty( $view_types ) ) {
						$view_types = [ 'grid', 'list', 'map' ];
					}

					if ( function_exists( 'atbdp_get_listings_view_options' ) ) {
						$controller->views = atbdp_get_listings_view_options( $view_types );
					} else {
						$controller->views = array_combine(
							$view_types,
							array_map( 'ucfirst', $view_types )
						);
					}
				} else {
					$controller->views = [];
				}

				if ( $controller->display_sortby_dropdown ) {
					$sort_items = array_values(
						array_filter(
							array_map(
								static fn( $sort_key ): string => sanitize_key( (string) $sort_key ),
								(array) ( $settings['sort_by'] ?? [] )
							)
						)
					);

					if ( ! empty( $sort_items ) ) {
						$controller->sort_by_items = $sort_items;
					}

					if ( '' !== trim( (string) ( $settings['sort_by_label'] ?? '' ) ) ) {
						$controller->sort_by_text = (string) $settings['sort_by_label'];
					}
				}

				$attributes = $this->build_loop_utility_attributes(
					[
						'directorist-elementor-listings-header',
						'directorist-elementor-listings-archive-header',
					]
				);

				echo '<div ' . $this->format_html_attributes( $attributes ) . '>';
				$controller->header_bar_template();
				echo '</div>';

				$rendered = true;
			}
		);

		if ( ! $rendered ) {
			$this->render_loop_context_placeholder(
				__( 'Listings Header', 'directorist-elementor' ),
				__( 'Place this widget inside Listings Loop to render listing count, view switcher, and sorting.', 'directorist-elementor' )
			);
		}
	}
}
