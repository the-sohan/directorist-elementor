<?php
/**
 * Single listing related listings widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\ElementTreeRenderService;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractDirectoristNestedWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;

class SingleListingRelatedListingsWidget extends AbstractDirectoristNestedWidget {

	/**
	 * Cached raw child payloads.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	protected $render_child_raw_elements = null;

	public function get_name(): string {
		return 'directorist_single_listing_related_listings';
	}

	public function get_title(): string {
		return __( 'Related Listings', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'related', 'similar' ] );
	}

	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_OTHERS;
	}

	protected function get_default_children_elements() {
		return [
			[
				'elType'   => 'container',
				'isInner'  => true,
				'settings' => [
					'_title' => __( 'Related Card Template', 'directorist-elementor' ),
				],
				'elements' => [],
			],
		];
	}

	protected function get_default_repeater_title_setting_key() {
		return '_title';
	}

	protected function get_default_children_title() {
		return __( 'Related Card Template', 'directorist-elementor' );
	}

	protected function get_default_children_placeholder_selector() {
		return '.directorist-elementor-related-listings__template-storage';
	}

	protected function get_default_children_container_placeholder_selector() {
		return '.directorist-elementor-related-listings__template-canvas';
	}

	protected function get_initial_config(): array {
		return array_merge(
			parent::get_initial_config(),
			[
				'target_container' => [ '.directorist-elementor-related-listings__template-storage' ],
				'node'             => 'div',
				'is_interlaced'    => true,
			]
		);
	}

	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();

		$this->start_controls_section(
			'section_related_listings_content',
			[
				'label' => __( 'Related Listings', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'template_status',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Compose one related listing card template here. Every related listing item reuses the same Elementor structure.', 'directorist-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
			]
		);

		$this->add_control(
			'section_title',
			[
				'label'       => __( 'Section Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Related Listings', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->add_control(
			'similar_listings_number_of_listings_to_show',
			[
				'label'   => __( 'Listings To Show', 'directorist-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 3,
				'min'     => 1,
				'max'     => 12,
			]
		);

		$this->add_control(
			'similar_listings_number_of_columns',
			[
				'label'   => __( 'Columns', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '3',
				'options' => [
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				],
			]
		);

		$this->add_control(
			'listing_from_same_author',
			[
				'label'        => __( 'Same Author Only', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => '1',
				'default'      => '',
			]
		);

		$this->add_control(
			'similar_listings_logics',
			[
				'label'   => __( 'Match Logic', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'OR',
				'options' => [
					'OR'  => __( 'Any Matching Category or Tag', 'directorist-elementor' ),
					'AND' => __( 'Match Category and Tag', 'directorist-elementor' ),
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_related_listings_style',
			[
				'label' => __( 'Related Listings', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'section_background',
				'selector' => '{{WRAPPER}} .directorist-related-listing',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'section_border',
				'selector' => '{{WRAPPER}} .directorist-related-listing',
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'section_box_shadow',
				'selector' => '{{WRAPPER}} .directorist-related-listing',
			]
		);

		$this->add_responsive_control(
			'section_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-related-listing' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'section_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-related-listing' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_control(
			'section_title_color',
			[
				'label'     => __( 'Title Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-related-listing .directorist-related-listing-header__title' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'section_title_typography',
				'selector' => '{{WRAPPER}} .directorist-related-listing .directorist-related-listing-header__title',
			]
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Related Listings', 'directorist-elementor' ),
					__( 'Place this widget inside a Directorist single listing template to render related listings.', 'directorist-elementor' )
				)
			);
			return;
		}

		$bridge = DirectoristBridge::get_instance();
		$bridge->ensure_single_listing_assets( 'single/section-related_listings' );

		$settings      = $this->get_settings_for_display();
		$children      = array_values( $this->get_children() );
		$section_data  = $this->get_related_section_data( $listing_id, $settings );
		$related_ids   = $bridge->get_related_listing_ids( $listing_id, $section_data );

		if ( empty( $related_ids ) && ! $this->is_editor_context() ) {
			return;
		}

		$this->render_related_listings_section(
			$children,
			$section_data,
			$related_ids
		);
	}

	protected function render_related_listings_section( array $children, array $section_data, array $related_ids ): void {
		$columns     = max( 1, min( 4, absint( $section_data['similar_listings_number_of_columns'] ?? 3 ) ) );
		$title       = sanitize_text_field( (string) ( $section_data['label'] ?? __( 'Related Listings', 'directorist-elementor' ) ) );
		$instance_id = InstanceState::get_instance()->normalize_instance_id( 'dgbi-related-listings-' . $this->get_id() );
		$attributes  = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'related-listings',
			[
				'class'                    => [
					'directorist-related-listing',
					'directorist-elementor-related-listings',
					$this->is_editor_context() ? 'directorist-elementor-related-listings--editor-preview' : 'directorist-elementor-related-listings--frontend',
				],
				'style'                    => '--dgbi-related-columns:' . $columns . ';',
				'data-dgbi-related-count'  => (string) count( $related_ids ),
			]
		);

		echo '<section ' . $this->format_html_attributes( $attributes ) . '>';

		if ( '' !== $title ) {
			echo '<div class="directorist-related-listing-header">';
			printf(
				'<h3 class="directorist-related-listing-header__title">%s</h3>',
				esc_html( $title )
			);
			echo '</div>';
		}

		printf(
			'<div class="directorist-elementor-related-listings__state"><p class="directorist-elementor-card-template__notice">%s</p></div>',
			esc_html__(
				'Compose one related listing card template. Every visible related item reuses the same Elementor structure.',
				'directorist-elementor'
			)
		);

		if ( empty( $related_ids ) ) {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Related Listings', 'directorist-elementor' ),
					__( 'No related listings were found for the current preview listing.', 'directorist-elementor' )
				)
			);
			echo '</section>';

			return;
		}

		echo '<div class="directorist-elementor-related-listings__preview-items">';

		foreach ( $related_ids as $index => $related_listing_id ) {
			$related_listing_id = absint( $related_listing_id );

			if ( $related_listing_id <= 0 ) {
				continue;
			}

			$directory_type_id = DirectoristBridge::get_instance()->get_listing_directory_type_id( $related_listing_id );

			RenderContext::get_instance()->push_listing_context( $related_listing_id, $index, $directory_type_id );

			try {
				printf(
					'<article class="directorist-elementor-related-listings__preview-item" data-dgbi-related-listing-id="%d">',
					$related_listing_id
				);
				$this->render_related_listing_card( $children, $related_listing_id );
				echo '</article>';
			} finally {
				RenderContext::get_instance()->pop_listing_context();
			}
		}

		echo '</div>';
		echo '</section>';
	}

	protected function render_related_listing_card( array $children, int $related_listing_id ): void {
		$template_child = $children[0] ?? null;
		$template_raw   = $this->get_template_raw_data();

		echo '<div class="directorist-elementor-related-listings__content">';

		if ( is_array( $template_raw ) && $this->has_raw_composition_content( $template_raw ) ) {
			$this->render_template_raw_data( $template_raw );
		} elseif ( is_object( $template_child ) && $this->has_composition_content( $template_child ) ) {
			$this->render_template_live_element( $template_child );
		} else {
			$this->render_default_related_listing_card( $related_listing_id );
		}

		echo '</div>';
	}

	protected function get_template_raw_data(): ?array {
		$raw_children = $this->get_render_child_raw_elements();

		if ( empty( $raw_children[0] ) || ! is_array( $raw_children[0] ) ) {
			return null;
		}

		return $raw_children[0];
	}

	protected function get_render_child_raw_elements(): array {
		if ( is_array( $this->render_child_raw_elements ) ) {
			return $this->render_child_raw_elements;
		}

		$raw_data = $this->get_current_widget_raw_data();

		if ( null === $raw_data ) {
			$raw_data = $this->get_raw_data();
		}

		$normalized = [];

		foreach ( array_values( (array) ( $raw_data['elements'] ?? [] ) ) as $raw_child ) {
			if ( is_array( $raw_child ) ) {
				$normalized[] = $raw_child;
			}
		}

		$this->render_child_raw_elements = $normalized;

		return $this->render_child_raw_elements;
	}

	protected function get_current_widget_raw_data(): ?array {
		if ( $this->is_editor_context() || ! class_exists( '\\Elementor\\Plugin' ) ) {
			return null;
		}

		$current_document = \Elementor\Plugin::$instance->documents->get_current();

		if ( ! $current_document || ! method_exists( $current_document, 'get_elements_data' ) ) {
			return null;
		}

		$element_data = $this->find_raw_element_by_id(
			(array) $current_document->get_elements_data(),
			(string) $this->get_id()
		);

		return is_array( $element_data ) ? $element_data : null;
	}

	protected function find_raw_element_by_id( array $elements, string $target_id ): ?array {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			if ( $target_id === (string) ( $element['id'] ?? '' ) ) {
				return $element;
			}

			$children = (array) ( $element['elements'] ?? [] );

			if ( empty( $children ) ) {
				continue;
			}

			$found = $this->find_raw_element_by_id( $children, $target_id );

			if ( is_array( $found ) ) {
				return $found;
			}
		}

		return null;
	}

	protected function has_raw_composition_content( array $element_data ): bool {
		$el_type  = (string) ( $element_data['elType'] ?? '' );
		$children = (array) ( $element_data['elements'] ?? [] );

		if ( 'container' !== $el_type ) {
			return true;
		}

		foreach ( $children as $child ) {
			if ( is_array( $child ) && $this->has_raw_composition_content( $child ) ) {
				return true;
			}
		}

		return false;
	}

	protected function render_template_raw_data( array $template_raw ): void {
		$fresh_element = ElementTreeRenderService::get_instance()->create_element_instance( $template_raw );

		if ( $fresh_element && method_exists( $fresh_element, 'print_element' ) ) {
			$fresh_element->print_element();
		}
	}

	protected function render_template_live_element( $template_child ): void {
		if ( method_exists( $template_child, 'print_element' ) ) {
			$template_child->print_element();
		}
	}

	protected function render_default_related_listing_card( int $listing_id ): void {
		$bridge    = DirectoristBridge::get_instance();
		$title     = $bridge->get_listing_title( $listing_id );
		$permalink = $bridge->get_listing_permalink( $listing_id );
		$image_url = $bridge->get_listing_image_url( $listing_id, 'large' );

		echo '<div class="directorist-elementor-related-listings__fallback-card">';

		if ( '' !== $image_url ) {
			printf(
				'<a class="directorist-elementor-listing-card-thumbnail__link" href="%1$s"><img class="directorist-elementor-listing-card-thumbnail__image" src="%2$s" alt="%3$s" /></a>',
				esc_url( $permalink ),
				esc_url( $image_url ),
				esc_attr( $title )
			);
		}

		if ( '' !== $title ) {
			printf(
				'<h3 class="directorist-elementor-listing-card-title directorist-elementor-listing-card-title__text"><a class="directorist-elementor-listing-card-title__link" href="%1$s">%2$s</a></h3>',
				esc_url( $permalink ),
				esc_html( $title )
			);
		}

		echo '</div>';
	}

	protected function get_related_section_data( int $listing_id, array $settings ): array {
		$existing     = DirectoristBridge::get_instance()->get_single_listing_section_data( $listing_id, 'related_listings' );
		$section_data = wp_parse_args(
			$existing,
			[
				'type'                                        => 'other_widgets',
				'widget_name'                                 => 'related_listings',
				'label'                                       => __( 'Related Listings', 'directorist-elementor' ),
				'similar_listings_number_of_listings_to_show' => 3,
				'similar_listings_number_of_columns'          => 3,
				'listing_from_same_author'                    => false,
				'similar_listings_logics'                     => 'OR',
			]
		);

		$section_data['label'] = '' !== trim( (string) ( $settings['section_title'] ?? '' ) )
			? sanitize_text_field( (string) $settings['section_title'] )
			: (string) $section_data['label'];
		$section_data['similar_listings_number_of_listings_to_show'] = max( 1, absint( $settings['similar_listings_number_of_listings_to_show'] ?? $section_data['similar_listings_number_of_listings_to_show'] ) );
		$section_data['similar_listings_number_of_columns']          = max( 1, min( 4, absint( $settings['similar_listings_number_of_columns'] ?? $section_data['similar_listings_number_of_columns'] ) ) );
		$section_data['listing_from_same_author']                    = ! empty( $settings['listing_from_same_author'] );

		$logic = strtoupper( sanitize_key( (string) ( $settings['similar_listings_logics'] ?? $section_data['similar_listings_logics'] ?? 'OR' ) ) );
		$section_data['similar_listings_logics'] = in_array( $logic, [ 'AND', 'OR' ], true ) ? $logic : 'OR';

		return $section_data;
	}

	protected function register_single_listing_preview_controls(): void {
		$options = DirectoristBridge::get_instance()->get_recent_listing_options( 20 );

		$this->start_controls_section(
			'section_single_listing_preview',
			[
				'label' => __( 'Preview', 'directorist-elementor' ),
			]
		);

		if ( empty( $options ) ) {
			$this->add_control(
				'preview_listing_notice',
				[
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'No published Directorist listings were found for editor preview.', 'directorist-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				]
			);
		} else {
			$this->add_control(
				'preview_listing_id',
				[
					'label'       => __( 'Preview Listing', 'directorist-elementor' ),
					'type'        => Controls_Manager::SELECT2,
					'label_block' => true,
					'options'     => $options,
				]
			);
		}

		$this->end_controls_section();
	}

	protected function resolve_listing_id(): int {
		$post_type = DirectoristBridge::get_instance()->get_listing_post_type();

		if ( is_singular( $post_type ) ) {
			return absint( get_queried_object_id() );
		}

		if ( class_exists( '\\Elementor\\Plugin' ) ) {
			$current_document = \Elementor\Plugin::$instance->documents->get_current();

			if ( $current_document && method_exists( $current_document, 'get_settings' ) ) {
				$preview_type = (string) $current_document->get_settings( 'preview_type' );

				if ( 'single/' . $post_type === $preview_type ) {
					$preview_id = absint( $current_document->get_settings( 'preview_id' ) );

					if ( $preview_id > 0 ) {
						return $preview_id;
					}
				}
			}
		}

		if ( $this->is_editor_context() ) {
			$settings           = $this->get_settings_for_display();
			$preview_listing_id = absint( $settings['preview_listing_id'] ?? 0 );

			if ( $preview_listing_id > 0 ) {
				return $preview_listing_id;
			}
		}

		return 0;
	}

	protected function content_template() {
		?>
		<div class="directorist-related-listing directorist-elementor-related-listings directorist-elementor-related-listings--editor">
			<div class="directorist-elementor-related-listings__preview-surface">
				<div class="directorist-elementor-placeholder directorist-elementor-related-listings__preview-loading">
					<p class="directorist-elementor-placeholder__title"><?php echo esc_html__( 'Loading Preview', 'directorist-elementor' ); ?></p>
					<p><?php echo esc_html__( 'Rendering the related listings preview for the current single listing context.', 'directorist-elementor' ); ?></p>
				</div>
			</div>
			<div class="directorist-elementor-related-listings__template-storage" aria-hidden="true">
				<div class="directorist-elementor-related-listings__template">
					<div class="directorist-elementor-related-listings__template-canvas"></div>
				</div>
			</div>
		</div>
		<?php
	}
}
