<?php
/**
 * Container-based homepage search loop element.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Elements\Loop;

use Elementor\Controls_Manager;

class HomepageSearchLoopElement extends ListingsLoopElement {
	/**
	 * Get element type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return 'directorist_homepage_search_loop';
	}

	/**
	 * Get element title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Homepage Search Loop', 'directorist-elementor' );
	}

	/**
	 * Get element icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-search-results';
	}

	/**
	 * Source identifier stored in Directorist data attributes.
	 *
	 * @return string
	 */
	protected function get_loop_source(): string {
		return 'homepage-search-loop';
	}

	/**
	 * Build wrapper classes for this loop element.
	 *
	 * @param string $active_view Active view type.
	 * @param string $display_mode Active display mode.
	 * @return array<int,string>
	 */
	protected function get_loop_wrapper_classes( string $active_view, string $display_mode = 'default' ): array {
		$classes   = parent::get_loop_wrapper_classes( $active_view, $display_mode );
		$classes[] = 'directorist-elementor-homepage-search-loop';

		return $classes;
	}

	/**
	 * Build the loop notice shown in the editor.
	 *
	 * @return string
	 */
	protected function get_editor_notice(): string {
		return __( 'Compose this result template with Directory Types, Homepage Search, header, filters, pagination, and card template.', 'directorist-elementor' );
	}

	/**
	 * Get the default child widget structure for newly inserted loops.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_default_children_elements(): array {
		return [
			$this->get_default_child_widget( 'directorist_search_directory_types', __( 'Directory Types', 'directorist-elementor' ) ),
			$this->get_default_search_element( 'directorist_homepage_search', __( 'Homepage Search', 'directorist-elementor' ) ),
			$this->get_default_child_widget( 'directorist_listings_header', __( 'Listings Header', 'directorist-elementor' ) ),
			$this->get_default_card_template_element(),
			$this->get_default_child_widget( 'directorist_listings_pagination', __( 'Listings Pagination', 'directorist-elementor' ) ),
		];
	}

	/**
	 * Register home-search-loop controls.
	 *
	 * @return void
	 */
	protected function register_loop_controls(): void {
		$this->start_controls_section(
			'section_loop_settings',
			[
				'label' => __( 'Settings', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'home_search_loop_notice',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Homepage Search Loop always uses the submitted Homepage Search context. Configure directory types on the Homepage Search widget.', 'directorist-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
			]
		);

		$this->add_control(
			'view_type',
			[
				'label'   => __( 'Default View', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => [
					'grid' => __( 'Grid', 'directorist-elementor' ),
					'list' => __( 'List', 'directorist-elementor' ),
					'map'  => __( 'Map', 'directorist-elementor' ),
				],
			]
		);

		$this->add_responsive_control(
			'columns',
			[
				'label'          => __( 'Columns', 'directorist-elementor' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => [
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'6' => '6',
				],
				'description' => __( 'Applied to grid view.', 'directorist-elementor' ),
				'conditions'  => [
					'relation' => 'and',
					'terms'    => [
						[
							'relation' => 'or',
							'terms'    => [
								[
									'name'     => 'active_view_type',
									'operator' => '===',
									'value'    => 'grid',
								],
								[
									'relation' => 'and',
									'terms'    => [
										[
											'name'     => 'active_view_type',
											'operator' => '===',
											'value'    => '',
										],
										[
											'name'     => 'view_type',
											'operator' => '===',
											'value'    => 'grid',
										],
									],
								],
							],
						],
					],
				],
			]
		);

		$this->add_control(
			'listings_per_page',
			[
				'label'   => __( 'Listings Per Page', 'directorist-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 6,
				'min'     => 1,
			]
		);

		$this->add_control(
			'order_by',
			[
				'label'   => __( 'Order By', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'date',
				'options' => [
					'title' => __( 'Title', 'directorist-elementor' ),
					'date'  => __( 'Date', 'directorist-elementor' ),
					'rand'  => __( 'Random', 'directorist-elementor' ),
					'price' => __( 'Price', 'directorist-elementor' ),
				],
			]
		);

		$this->add_control(
			'order',
			[
				'label'   => __( 'Order', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => [
					'ASC'  => __( 'ASC', 'directorist-elementor' ),
					'DESC' => __( 'DESC', 'directorist-elementor' ),
				],
			]
		);

		$this->add_control(
			'pagination_type',
			[
				'label'   => __( 'Pagination Type', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'numbered',
				'options' => [
					'numbered'        => __( 'Numbered', 'directorist-elementor' ),
					'infinite_scroll' => __( 'Infinite Scroll', 'directorist-elementor' ),
				],
			]
		);

		$this->add_control(
			'featured_only',
			[
				'label'        => __( 'Featured Listings Only', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
			]
		);

		$this->add_control(
			'popular_only',
			[
				'label'        => __( 'Popular Listings Only', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
			]
		);

		$this->add_control(
			'logged_in_user_only',
			[
				'label'        => __( 'Logged-In Users Only', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
			]
		);

		$this->add_control(
			'query_mode',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 'default',
			]
		);

		$this->add_control(
			'query_type',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 'regular',
			]
		);

		$this->add_control(
			'directorist_elementor_source',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => $this->get_loop_source(),
			]
		);

		$this->add_control(
			'card_gap',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 20,
			]
		);

		$this->add_control(
			'active_directory_type_id',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 0,
			]
		);

		$this->add_control(
			'active_view_type',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => '',
			]
		);

		$this->add_control(
			'editor_preview_mode',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 'results',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_loop_advanced',
			[
				'label' => __( 'Advanced', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'empty_state_message',
			[
				'label'       => __( 'Empty State Message', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => __( 'No listings matched the current search.', 'directorist-elementor' ),
				'rows'        => 2,
				'placeholder' => __( 'No listings matched the current search.', 'directorist-elementor' ),
				'render_type' => 'none',
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Normalize settings before querying/rendering.
	 *
	 * @param array<string,mixed> $settings Raw display settings.
	 * @return array<string,mixed>
	 */
	protected function normalize_loop_settings( array $settings ): array {
		$settings = parent::normalize_loop_settings( $settings );

		$settings['query_mode'] = 'default';
		$settings['query_type'] = 'regular';
		$settings['directorist_elementor_source'] = $this->get_loop_source();
		$settings = $this->apply_homepage_search_child_settings( $settings );

		return $settings;
	}

	/**
	 * Apply directory behavior from the nested Homepage Search widget.
	 *
	 * @param array<string,mixed> $settings Loop settings.
	 * @return array<string,mixed>
	 */
	protected function apply_homepage_search_child_settings( array $settings ): array {
		$raw_data = $this->get_raw_data();
		$children = is_array( $raw_data['elements'] ?? null ) ? (array) $raw_data['elements'] : [];
		$search_settings = $this->find_homepage_search_settings( $children );

		if ( empty( $search_settings ) ) {
			return $settings;
		}

		$directory_ids = $this->normalize_directory_ids( $search_settings['directory_type_ids'] ?? [] );
		$default_id    = absint( $search_settings['default_directory_type_id'] ?? 0 );

		if ( $default_id > 0 && ! empty( $directory_ids ) && ! in_array( $default_id, $directory_ids, true ) ) {
			$default_id = (int) $directory_ids[0];
		}

		if ( $default_id <= 0 && ! empty( $directory_ids ) ) {
			$default_id = (int) $directory_ids[0];
		}

		$settings['directory_type_ids']        = $directory_ids;
		$settings['default_directory_type_id'] = $default_id;

		return $settings;
	}

	/**
	 * Find nested Homepage Search widget settings.
	 *
	 * @param array<int,mixed> $elements Raw Elementor child elements.
	 * @return array<string,mixed>
	 */
	protected function find_homepage_search_settings( array $elements ): array {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$element_type = sanitize_key( (string) ( $element['widgetType'] ?? $element['elType'] ?? '' ) );

			if ( 'directorist_homepage_search' === $element_type ) {
				return is_array( $element['settings'] ?? null ) ? (array) $element['settings'] : [];
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$settings = $this->find_homepage_search_settings( $element['elements'] );
				if ( ! empty( $settings ) ) {
					return $settings;
				}
			}
		}

		return [];
	}

	/**
	 * Normalize directory IDs.
	 *
	 * @param mixed $value Raw setting.
	 * @return array<int,int>
	 */
	protected function normalize_directory_ids( $value ): array {
		if ( is_string( $value ) ) {
			$value = array_filter( array_map( 'trim', explode( ',', $value ) ) );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}
}
