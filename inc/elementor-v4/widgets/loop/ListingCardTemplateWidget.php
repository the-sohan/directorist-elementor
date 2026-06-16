<?php
/**
 * Listing card template widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Composition\BranchResolver;
use DirectoristElementor\ElementorV4\Composition\StructureDefaults;
use DirectoristElementor\ElementorV4\Composition\StructureSerializer;
use DirectoristElementor\ElementorV4\Context\EditorContext;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\ElementTreeRenderService;
use DirectoristElementor\ElementorV4\Render\MapCardTemplateContext;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractDirectoristNestedWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Modules\NestedElements\Controls\Control_Nested_Repeater;
use Elementor\Repeater;

class ListingCardTemplateWidget extends AbstractDirectoristNestedWidget {

	/**
	 * Cached raw branch child elements from the widget payload.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	protected $render_child_raw_elements = null;

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listing_card_template';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listing Card Template', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-container-grid';
	}

	/**
	 * Get keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return [ 'directorist', 'listing', 'card', 'template', 'branch' ];
	}

	/**
	 * Get default children elements.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_default_children_elements() {
		return StructureDefaults::get_instance()->get_default_children_elements();
	}

	/**
	 * Get repeater title setting key.
	 *
	 * @return string
	 */
	protected function get_default_repeater_title_setting_key() {
		return 'label';
	}

	/**
	 * Get default children title.
	 *
	 * @return string
	 */
	protected function get_default_children_title() {
		/* translators: %d: Branch number. */
		return esc_html__( 'Branch #%d', 'directorist-elementor' );
	}

	/**
	 * Get children placeholder selector.
	 *
	 * @return string
	 */
	protected function get_default_children_placeholder_selector() {
		return '.directorist-elementor-card-template__branches';
	}

	/**
	 * Get child container placeholder selector.
	 *
	 * @return string
	 */
	protected function get_default_children_container_placeholder_selector() {
		return '.directorist-elementor-card-template__branch-canvas';
	}

	/**
	 * Initial config for improved nested repeaters.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_initial_config(): array {
		return array_merge(
			parent::get_initial_config(),
			[
				'support_improved_repeaters'           => true,
				'target_container'                     => [ '.directorist-elementor-card-template__branches' ],
				'node'                                 => 'div',
				'is_interlaced'                        => true,
				'directorist_default_branch_elements'  => StructureDefaults::get_instance()->get_default_card_field_elements(),
			]
		);
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_template_status',
			[
				'label' => __( 'Status', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'_direl_show_branch_manager',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => '',
			]
		);

		$this->add_control(
			'template_status',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'This widget renders the active directory and view card from Listings Loop. Add field and layout widgets here and Directorist will keep them isolated per directory and view.', 'directorist-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_branches',
			[
				'label'     => __( 'Manage Branches', 'directorist-elementor' ),
				'condition' => [
					'_direl_show_branch_manager' => 'yes',
				],
			]
		);

		$this->add_control(
			'branches_status',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Directory and view branches are generated automatically from Listings Loop. This section is only for low-level branch inspection while the normal editing surface stays on the active card preview.', 'directorist-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
			]
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'label',
			[
				'label'       => __( 'Label', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Branch', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$repeater->add_control(
			'directory_type_id',
			[
				'label'   => __( 'Directory', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => DirectoristBridge::get_instance()->get_directory_options(),
			]
		);

		$repeater->add_control(
			'view_type',
			[
				'label'   => __( 'View', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => [
					'grid' => __( 'Grid', 'directorist-elementor' ),
					'list' => __( 'List', 'directorist-elementor' ),
					'map'  => __( 'Map', 'directorist-elementor' ),
				],
			]
		);

		$repeater->add_control(
			'wrapper_design',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => '',
			]
		);

		$this->add_control(
			'branches',
			[
				'label'       => __( 'Branch Definitions', 'directorist-elementor' ),
				'type'        => Control_Nested_Repeater::CONTROL_TYPE,
				'fields'      => $repeater->get_controls(),
				'default'     => [],
				'title_field' => '{{{ label }}}',
				'button_text' => __( 'Add Branch', 'directorist-elementor' ),
			]
		);

		$this->end_controls_section();

		$this->register_card_wrapper_style_controls();
	}

	/**
	 * Register card wrapper style controls for the active branch.
	 *
	 * @return void
	 */
	protected function register_card_wrapper_style_controls(): void {
		$selector = '{{WRAPPER}} .directorist-elementor-card-template__branch-style-proxy';

		$this->start_controls_section(
			'section_template_style_container',
			[
				'label' => __( 'Card Wrapper', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'template_container_background',
				'types'    => [ 'classic', 'gradient' ],
				'selector' => $selector,
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'template_container_border',
				'selector' => $selector,
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'template_container_box_shadow',
				'selector' => $selector,
			]
		);

		$this->add_responsive_control(
			'template_container_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					$selector => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'template_container_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					$selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'template_container_min_height',
			[
				'label'      => __( 'Min Height', 'directorist-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em', 'rem', '%', 'vh' ],
				'range'      => [
					'px'  => [
						'min' => 0,
						'max' => 1000,
					],
					'em'  => [
						'min' => 0,
						'max' => 80,
					],
					'rem' => [
						'min' => 0,
						'max' => 80,
					],
					'%'   => [
						'min' => 0,
						'max' => 100,
					],
					'vh'  => [
						'min' => 0,
						'max' => 100,
					],
				],
				'selectors'  => [
					$selector => 'min-height: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->add_control(
			'template_container_overflow',
			[
				'label'     => __( 'Overflow', 'directorist-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => [
					''        => __( 'Default', 'directorist-elementor' ),
					'visible' => __( 'Visible', 'directorist-elementor' ),
					'hidden'  => __( 'Hidden', 'directorist-elementor' ),
					'clip'    => __( 'Clip', 'directorist-elementor' ),
				],
				'selectors' => [
					$selector => 'overflow: {{VALUE}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget.
	 *
	 * @return void
	 */
	protected function render() {
		$settings                  = $this->get_settings_for_display();
		$children                  = array_values( $this->get_children() );
		$branches                  = $this->get_resolved_branches( $settings );
		$loop_context              = RenderContext::get_instance()->current_loop_context();
		$listing_context           = RenderContext::get_instance()->current_listing_context();
		$has_runtime_context       = ! empty( $loop_context ) || ! empty( $listing_context );

		if ( $this->is_editor_context() ) {
			if ( ! empty( $loop_context ) ) {
				$this->render_editor_results_preview( $children, $branches, $settings, $loop_context );

				return;
			}

			$this->render_standalone_preview( $children, $branches, $settings );

			return;
		}

		if ( ! $has_runtime_context && ! $this->is_editor_context() ) {
			return;
		}

		$selected                  = $this->resolve_selected_branch( $branches, $settings, $loop_context, $listing_context );
		$selected_idx              = isset( $selected['_index'] ) ? (int) $selected['_index'] : 0;
		$active_view               = (string) ( $selected['_view'] ?? EditorContext::get_instance()->resolve_preview_view_type( $settings ) );
		$active_dir                = (int) ( $selected['_directory_type_id'] ?? EditorContext::get_instance()->resolve_preview_directory_type_id( $settings ) );
		$instance_id               = InstanceState::get_instance()->normalize_instance_id( 'direl-card-template-' . $this->get_id() );
		$attributes                = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'listing-card-template',
			[
				'class'               => [
					'directorist-elementor-card-template',
					'directorist-elementor-card-template--' . sanitize_html_class( $active_view ),
				],
				'data-direl-branch'    => (string) ( $selected['branch_key'] ?? '' ),
				'data-direl-view'      => $active_view,
				'data-direl-directory' => (string) $active_dir,
			]
		);

		echo '<div ' . $this->format_html_attributes( $attributes ) . '>';

		if ( $listing_context ) {
			$this->render_single_listing_card( $children, $selected );
		} elseif ( ! empty( $loop_context ) ) {
			$this->render_loop_cards( $children, $branches, $settings, $loop_context );
		} else {
			$this->render_standalone_preview( $children, $branches, $settings );
		}

		echo '</div>';
	}

	/**
	 * Render editor preview cards for the active loop scope.
	 *
	 * @param array<int,mixed>               $children Child elements.
	 * @param array<int,array<string,mixed>> $branches Branch definitions.
	 * @param array<string,mixed>            $settings Widget settings.
	 * @param array<string,mixed>            $loop_context Active loop context.
	 * @return void
	 */
	protected function render_editor_results_preview( array $children, array $branches, array $settings, array $loop_context ): void {
		$selected            = $this->resolve_selected_branch( $branches, $settings, $loop_context );
		$active_view         = (string) ( $selected['_view'] ?? EditorContext::get_instance()->resolve_preview_view_type( $settings ) );
		$active_directory_id = (int) ( $selected['_directory_type_id'] ?? EditorContext::get_instance()->resolve_preview_directory_type_id( $settings ) );
		$preview_listing_ids = $this->resolve_editor_preview_listing_ids( $loop_context, $active_directory_id, $active_view );
		$instance_id         = InstanceState::get_instance()->normalize_instance_id( 'direl-card-template-' . $this->get_id() );
		$attributes          = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'listing-card-template',
			[
				'class'                    => [
					'directorist-elementor-card-template',
					'directorist-elementor-card-template--editor',
					'directorist-elementor-card-template--preview',
					'directorist-elementor-card-template--' . sanitize_html_class( $active_view ),
				],
				'data-direl-view'           => $active_view,
				'data-direl-active-branch'  => (string) ( $selected['_index'] ?? 0 ),
				'data-direl-active-branch-id' => (string) ( $selected['branch_key'] ?? '' ),
			]
		);

		echo '<div ' . $this->format_html_attributes( $attributes ) . '>';
		printf(
			'<div class="directorist-elementor-card-template__state"><p class="directorist-elementor-card-template__notice">%1$s</p><p class="directorist-elementor-card-template__active-view">%2$s</p></div>',
			esc_html(
				__( 'Compose grid, list, and map card templates separately. Card wrapper design controls apply only to their matching view.', 'directorist-elementor' )
			),
			esc_html( $this->get_editor_active_view_label( $active_view ) )
		);

		if ( 1 === count( $preview_listing_ids ) && 0 === (int) $preview_listing_ids[0] ) {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Listing Card Template', 'directorist-elementor' ),
					__( 'No listings matched the current loop query. You can still compose the shared card template below.', 'directorist-elementor' )
				)
			);
		}

		printf(
			'<div class="directorist-elementor-card-template__preview-cards directorist-elementor-card-template__preview-cards--%s">',
			esc_attr( $active_view )
		);

		foreach ( $preview_listing_ids as $index => $listing_id ) {
			$listing_id         = absint( $listing_id );
			$directory_type_id  = DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );

			RenderContext::get_instance()->push_listing_context( $listing_id, $index, $directory_type_id );

			try {
				$this->render_editor_preview_card(
					$children,
					$selected,
					$listing_id,
					$active_view
				);
			} finally {
				RenderContext::get_instance()->pop_listing_context();
			}
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render editable branch canvases in Elementor editor mode.
	 *
	 * @param array<int,mixed>            $children Child elements.
	 * @param array<int,array<string,mixed>> $branches Branch definitions.
	 * @param array<string,mixed>         $settings Widget settings.
	 * @return void
	 */
	protected function render_editor_composition( array $children, array $branches, array $settings, array $loop_context = [] ): void {
		$selected             = $this->resolve_selected_branch( $branches, $settings, $loop_context );
		$selected_idx         = isset( $selected['_index'] ) ? (int) $selected['_index'] : 0;
		$active_view          = (string) ( $selected['_view'] ?? EditorContext::get_instance()->resolve_preview_view_type( $settings ) );
		$active_branch_title  = $this->get_branch_display_title( $selected );
		$preview_listing_id   = $this->resolve_editor_preview_listing_id( $settings, $loop_context );
		$preview_directory_id = DirectoristBridge::get_instance()->get_listing_directory_type_id( $preview_listing_id );
		$instance_id          = InstanceState::get_instance()->normalize_instance_id( 'direl-card-template-' . $this->get_id() );
		$attributes           = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'listing-card-template',
			[
				'class'               => [
					'directorist-elementor-card-template',
					'directorist-elementor-card-template--editor',
					'directorist-elementor-card-template--' . sanitize_html_class( $active_view ),
				],
				'data-direl-view'             => $active_view,
				'data-direl-active-branch'    => (string) $selected_idx,
				'data-direl-active-branch-id' => (string) ( $selected['branch_key'] ?? '' ),
			]
		);

		echo '<div ' . $this->format_html_attributes( $attributes ) . '>';
		printf(
			'<div class="directorist-elementor-card-template__state"><p class="directorist-elementor-card-template__notice">%1$s</p><p class="directorist-elementor-card-template__active-view">%2$s</p></div>',
			esc_html(
				__( 'Each directory and view combination has its own isolated card composition. Switch the parent Listings Loop scope to edit another card.', 'directorist-elementor' )
			),
			esc_html( $this->get_editor_active_view_label( $active_view ) )
		);
		echo '<div class="directorist-elementor-card-template__branches">';

		if ( $preview_listing_id > 0 ) {
			RenderContext::get_instance()->push_listing_context( $preview_listing_id, 0, $preview_directory_id );
		}

		try {
			foreach ( $branches as $index => $branch ) {
				$this->render_editor_branch_canvas(
					$children,
					$index,
					$branch,
					$index === $selected_idx,
					$index === $selected_idx ? $active_branch_title : ''
				);
			}

			if ( empty( $branches ) ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Listing Card Template', 'directorist-elementor' ),
						__( 'Select a directory in Listings Loop to generate isolated card canvases for each directory and view combination.', 'directorist-elementor' )
					)
				);
			}
		} finally {
			if ( $preview_listing_id > 0 ) {
				RenderContext::get_instance()->pop_listing_context();
			}
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render a single branch canvas in editor mode.
	 *
	 * @param array<int,mixed>       $children Child elements.
	 * @param int                    $index Branch index.
	 * @param array<string,mixed>    $branch Branch metadata.
	 * @param bool                   $is_active Whether this is the active branch.
	 * @param string                 $scope_title Scope title inherited from the parent loop.
	 * @return void
	 */
	protected function render_editor_branch_canvas(
		array $children,
		int $index,
		array $branch,
		bool $is_active = false,
		string $scope_title = ''
	): void {
		$directory_type_id = absint( $branch['directory_type_id'] ?? 0 );
		$view_type         = (string) ( $branch['view_type'] ?? 'grid' );
		$label             = (string) ( $branch['label'] ?? sprintf( __( 'Branch %d', 'directorist-elementor' ), $index + 1 ) );
		$display_title     = $this->get_branch_display_title( $branch );
		$meta_title        = $is_active && '' !== $scope_title ? $scope_title : $display_title;
		$branch_classes    = [ 'directorist-elementor-card-template__branch' ];

		if ( $is_active ) {
			$branch_classes[] = 'is-active';
		} else {
			$branch_classes[] = 'is-inactive';
		}

		printf(
			'<div class="%1$s" data-direl-branch-index="%2$d" data-direl-branch-view="%3$s" data-direl-branch-directory="%4$d" data-direl-branch-title="%5$s" data-direl-branch-active="%6$s">',
			esc_attr( implode( ' ', $branch_classes ) ),
			(int) $index,
			esc_attr( $view_type ),
			(int) $directory_type_id,
			esc_attr( $meta_title ),
			$is_active ? 'true' : 'false'
		);
		echo '<div class="directorist-elementor-card-template__branch-header">';
		printf(
			'<span class="directorist-elementor-card-template__branch-label">%s</span>',
			esc_html( $label )
		);
		printf(
			'<span class="directorist-elementor-card-template__branch-meta">%s</span>',
			esc_html( $meta_title )
		);
		echo '</div>';
		echo '<div class="directorist-elementor-card-template__branch-canvas">';

		if ( isset( $children[ $index ] ) && is_object( $children[ $index ] ) ) {
			$children[ $index ]->print_element();
		}

		if ( ! isset( $children[ $index ] ) || ! $this->has_composition_content( $children[ $index ] ) ) {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Empty Branch', 'directorist-elementor' ),
					__( 'Insert Directorist field widgets into this branch canvas.', 'directorist-elementor' )
				)
			);
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render a single listing card when listing context is already set.
	 *
	 * @param array<int,mixed> $children Child elements.
	 * @param array<string,mixed> $selected Selected branch metadata.
	 * @return void
	 */
	protected function render_single_listing_card( array $children, array $selected ): void {
		$selected_idx = isset( $selected['_index'] ) ? (int) $selected['_index'] : 0;
		$attributes   = [
			'class'               => 'directorist-elementor-card-template__content',
			'data-direl-branch'    => (string) ( $selected['branch_key'] ?? '' ),
			'data-direl-view'      => (string) ( $selected['_view'] ?? 'grid' ),
			'data-direl-directory' => (string) ( $selected['_directory_type_id'] ?? 0 ),
		];
		$wrapper_style = $this->build_card_wrapper_style( $selected );

		if ( '' !== $wrapper_style ) {
			$attributes['style'] = $wrapper_style;
		}

		$selected_child = $children[ $selected_idx ] ?? null;
		$selected_raw   = $this->get_selected_child_raw_data( $selected );

		echo '<div ' . $this->format_html_attributes( $attributes ) . '>';

		if ( ! empty( $selected['_matched'] ) && is_array( $selected_raw ) && $this->has_raw_composition_content( $selected_raw ) ) {
			$this->render_selected_child_raw_data( $selected_raw );
		} elseif ( ! empty( $selected['_matched'] ) && is_object( $selected_child ) && $this->has_composition_content( $selected_child ) ) {
			$this->render_selected_child_live_element( $selected_child );
		} else {
			echo wp_kses_post( StructureDefaults::get_instance()->get_fallback_card_markup() );
		}

		echo '</div>';
	}

	/**
	 * Build inline CSS variables for the selected branch wrapper design.
	 *
	 * @param array<string,mixed> $selected Selected branch metadata.
	 * @return string
	 */
	protected function build_card_wrapper_style( array $selected ): string {
		$design = $this->decode_card_wrapper_design( $selected['wrapper_design'] ?? '' );

		if ( empty( $design ) ) {
			return '';
		}

		$styles = [];

		$this->append_css_variable( $styles, '--direl-card-template-bg', $this->build_design_background( $design ) );
		$this->append_css_variable( $styles, '--direl-card-template-border-color', $this->get_design_color( $design, 'template_container_border_color' ) );
		$this->append_css_variable( $styles, '--direl-card-template-border-style', $this->get_design_keyword( $design, 'template_container_border_border', [ 'solid', 'double', 'dotted', 'dashed', 'groove' ] ) );
		$this->append_css_variable( $styles, '--direl-card-template-overflow', $this->get_design_keyword( $design, 'template_container_overflow', [ 'visible', 'hidden', 'clip' ] ) );
		$this->append_css_variable( $styles, '--direl-card-template-box-shadow', $this->build_design_box_shadow( $design ) );

		foreach ( [ 'desktop' => '', 'tablet' => '_tablet', 'mobile' => '_mobile' ] as $device => $suffix ) {
			$this->append_css_variable(
				$styles,
				'--direl-card-template-padding' . ( 'desktop' === $device ? '' : '-' . $device ),
				$this->build_design_dimensions( $design[ 'template_container_padding' . $suffix ] ?? null )
			);
			$this->append_css_variable(
				$styles,
				'--direl-card-template-radius' . ( 'desktop' === $device ? '' : '-' . $device ),
				$this->build_design_dimensions( $design[ 'template_container_border_radius' . $suffix ] ?? null )
			);
			$this->append_css_variable(
				$styles,
				'--direl-card-template-min-height' . ( 'desktop' === $device ? '' : '-' . $device ),
				$this->build_design_size( $design[ 'template_container_min_height' . $suffix ] ?? null )
			);
			$this->append_css_variable(
				$styles,
				'--direl-card-template-border-width' . ( 'desktop' === $device ? '' : '-' . $device ),
				$this->build_design_dimensions( $design[ 'template_container_border_width' . $suffix ] ?? null )
			);
		}

		return implode( '', $styles );
	}

	/**
	 * Decode wrapper design payload from a branch row.
	 *
	 * @param mixed $value Raw design value.
	 * @return array<string,mixed>
	 */
	protected function decode_card_wrapper_design( $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return [];
		}

		$decoded = json_decode( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ), true );

		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Append a CSS variable declaration.
	 *
	 * @param array<int,string> $styles Style declarations.
	 * @param string            $name Variable name.
	 * @param string            $value Variable value.
	 * @return void
	 */
	protected function append_css_variable( array &$styles, string $name, string $value ): void {
		if ( '' === $value ) {
			return;
		}

		$styles[] = $name . ':' . esc_attr( $value ) . ';';
	}

	/**
	 * Get a sanitized color from branch design data.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @param string              $key Key.
	 * @return string
	 */
	protected function get_design_color( array $design, string $key ): string {
		$global_color = $this->get_design_global_color( $design, $key );

		if ( '' !== $global_color ) {
			return $global_color;
		}

		$value = (string) ( $design[ $key ] ?? '' );

		return preg_match( '/^(#[0-9a-fA-F]{3,8}|rgba?\\([^)]+\\)|hsla?\\([^)]+\\)|var\\([^)]+\\))$/', $value )
			? $value
			: '';
	}

	/**
	 * Resolve an Elementor global color reference to its CSS variable.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @param string              $key Control key.
	 * @return string
	 */
	protected function get_design_global_color( array $design, string $key ): string {
		$globals = is_array( $design['__globals__'] ?? null ) ? (array) $design['__globals__'] : [];
		$value   = (string) ( $globals[ $key ] ?? '' );

		if ( '' === $value || 0 !== strpos( $value, 'globals/colors?id=' ) ) {
			return '';
		}

		$id = sanitize_key( rawurldecode( substr( $value, strlen( 'globals/colors?id=' ) ) ) );

		return '' !== $id ? 'var(--e-global-color-' . $id . ')' : '';
	}

	/**
	 * Get a whitelisted keyword from branch design data.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @param string              $key Key.
	 * @param array<int,string>   $allowed Allowed values.
	 * @return string
	 */
	protected function get_design_keyword( array $design, string $key, array $allowed ): string {
		$value = sanitize_key( (string) ( $design[ $key ] ?? '' ) );

		return in_array( $value, $allowed, true ) ? $value : '';
	}

	/**
	 * Build a CSS background value from Elementor background data.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @return string
	 */
	protected function build_design_background( array $design ): string {
		$type = sanitize_key( (string) ( $design['template_container_background_background'] ?? '' ) );

		if ( 'gradient' === $type ) {
			return $this->build_design_gradient_background( $design );
		}

		$color = $this->get_design_color( $design, 'template_container_background_color' );
		$image = $this->get_design_image_url( $design['template_container_background_image'] ?? null );

		if ( '' === $image ) {
			return $color;
		}

		$position   = $this->get_design_background_position( $design );
		$size       = $this->get_design_background_size( $design );
		$repeat     = $this->get_design_keyword( $design, 'template_container_background_repeat', [ 'repeat', 'repeat-x', 'repeat-y', 'no-repeat' ] );
		$attachment = $this->get_design_keyword( $design, 'template_container_background_attachment', [ 'scroll', 'fixed' ] );
		$parts      = [];

		if ( '' !== $color ) {
			$parts[] = $color;
		}

		$parts[] = 'url("' . esc_url_raw( $image ) . '")';

		if ( '' !== $position ) {
			$parts[] = $position;
		}

		if ( '' !== $size ) {
			$parts[] = '/ ' . $size;
		}

		if ( '' !== $repeat ) {
			$parts[] = $repeat;
		}

		if ( '' !== $attachment ) {
			$parts[] = $attachment;
		}

		return implode( ' ', $parts );
	}

	/**
	 * Build a CSS gradient background value.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @return string
	 */
	protected function build_design_gradient_background( array $design ): string {
		$color_a = $this->get_design_color( $design, 'template_container_background_color' );
		$color_b = $this->get_design_color( $design, 'template_container_background_color_b' );

		if ( '' === $color_a || '' === $color_b ) {
			return '' !== $color_a ? $color_a : $color_b;
		}

		$stop_a = $this->sanitize_design_number( $design['template_container_background_color_stop']['size'] ?? $design['template_container_background_color_stop'] ?? 0 );
		$stop_b = $this->sanitize_design_number( $design['template_container_background_color_b_stop']['size'] ?? $design['template_container_background_color_b_stop'] ?? 100 );

		if ( 'radial' === sanitize_key( (string) ( $design['template_container_background_gradient_type'] ?? '' ) ) ) {
			$position = $this->normalize_design_position( (string) ( $design['template_container_background_gradient_position'] ?? '' ) );

			return sprintf(
				'radial-gradient(at %s, %s %s%%, %s %s%%)',
				'' !== $position ? $position : 'center center',
				$color_a,
				$stop_a,
				$color_b,
				$stop_b
			);
		}

		$angle = $this->sanitize_design_number( $design['template_container_background_gradient_angle']['size'] ?? $design['template_container_background_gradient_angle'] ?? 180 );

		return sprintf(
			'linear-gradient(%sdeg, %s %s%%, %s %s%%)',
			$angle,
			$color_a,
			$stop_a,
			$color_b,
			$stop_b
		);
	}

	/**
	 * Get a background image URL from Elementor media data.
	 *
	 * @param mixed $value Media value.
	 * @return string
	 */
	protected function get_design_image_url( $value ): string {
		if ( is_array( $value ) && ! empty( $value['url'] ) ) {
			return esc_url_raw( (string) $value['url'] );
		}

		return '';
	}

	/**
	 * Get a CSS background position.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @return string
	 */
	protected function get_design_background_position( array $design ): string {
		return $this->normalize_design_position( (string) ( $design['template_container_background_position'] ?? '' ) );
	}

	/**
	 * Normalize a CSS background/gradient position.
	 *
	 * @param string $value Raw position.
	 * @return string
	 */
	protected function normalize_design_position( string $value ): string {
		$value = strtolower( trim( str_replace( [ '_', '-' ], ' ', $value ) ) );
		$allowed = [
			'center center',
			'center left',
			'center right',
			'top center',
			'top left',
			'top right',
			'bottom center',
			'bottom left',
			'bottom right',
		];

		return in_array( $value, $allowed, true ) ? $value : '';
	}

	/**
	 * Get a CSS background size.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @return string
	 */
	protected function get_design_background_size( array $design ): string {
		$value = sanitize_key( (string) ( $design['template_container_background_size'] ?? '' ) );

		return in_array( $value, [ 'auto', 'cover', 'contain' ], true ) ? $value : '';
	}

	/**
	 * Build a CSS dimensions value from Elementor dimensions data.
	 *
	 * @param mixed $value Dimensions value.
	 * @return string
	 */
	protected function build_design_dimensions( $value ): string {
		if ( ! is_array( $value ) ) {
			return '';
		}

		$unit = $this->sanitize_design_unit( (string) ( $value['unit'] ?? 'px' ), [ 'px', 'em', 'rem', '%' ] );

		if ( '' === $unit ) {
			return '';
		}

		$parts = [];

		foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
			$raw = $value[ $side ] ?? '';

			if ( '' === $raw && '0' !== (string) $raw ) {
				return '';
			}

			$parts[] = $this->sanitize_design_number( $raw ) . $unit;
		}

		return implode( ' ', $parts );
	}

	/**
	 * Build a CSS size value from Elementor slider data.
	 *
	 * @param mixed $value Slider value.
	 * @return string
	 */
	protected function build_design_size( $value ): string {
		if ( ! is_array( $value ) || ! isset( $value['size'] ) || '' === (string) $value['size'] ) {
			return '';
		}

		$unit = $this->sanitize_design_unit( (string) ( $value['unit'] ?? 'px' ), [ 'px', 'em', 'rem', '%', 'vh' ] );

		if ( '' === $unit ) {
			return '';
		}

		return $this->sanitize_design_number( $value['size'] ) . $unit;
	}

	/**
	 * Build a CSS box-shadow value from Elementor shadow data.
	 *
	 * @param array<string,mixed> $design Design data.
	 * @return string
	 */
	protected function build_design_box_shadow( array $design ): string {
		if ( 'yes' !== (string) ( $design['template_container_box_shadow_box_shadow_type'] ?? '' ) ) {
			return '';
		}

		$color = $this->get_design_color( $design, 'template_container_box_shadow_box_shadow_color' );

		if ( '' === $color ) {
			$color = 'rgba(0,0,0,.15)';
		}

		$horizontal = $this->sanitize_design_number( $design['template_container_box_shadow_box_shadow_horizontal'] ?? 0 ) . 'px';
		$vertical   = $this->sanitize_design_number( $design['template_container_box_shadow_box_shadow_vertical'] ?? 0 ) . 'px';
		$blur       = $this->sanitize_design_number( $design['template_container_box_shadow_box_shadow_blur'] ?? 0 ) . 'px';
		$spread     = $this->sanitize_design_number( $design['template_container_box_shadow_box_shadow_spread'] ?? 0 ) . 'px';
		$position   = 'inset' === (string) ( $design['template_container_box_shadow_box_shadow_position'] ?? '' ) ? ' inset' : '';

		return $horizontal . ' ' . $vertical . ' ' . $blur . ' ' . $spread . ' ' . $color . $position;
	}

	/**
	 * Sanitize a CSS numeric value.
	 *
	 * @param mixed $value Raw number.
	 * @return string
	 */
	protected function sanitize_design_number( $value ): string {
		return (string) (float) $value;
	}

	/**
	 * Sanitize a CSS unit.
	 *
	 * @param string            $unit Raw unit.
	 * @param array<int,string> $allowed Allowed units.
	 * @return string
	 */
	protected function sanitize_design_unit( string $unit, array $allowed ): string {
		return in_array( $unit, $allowed, true ) ? $unit : '';
	}

	/**
	 * Render the current listing with the widget's map branch composition.
	 *
	 * Directorist core map views build marker/popup payloads outside the normal
	 * repeated card loop. This method lets the temporary map template overrides
	 * reuse the same Elementor branch-resolution and child-render pipeline used
	 * by grid/list cards.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function render_map_card_markup_for_listing( int $listing_id = 0 ): string {
		$listing_id = absint( $listing_id );

		if ( $listing_id <= 0 ) {
			return '';
		}

		$settings         = $this->get_settings_for_display();
		$children         = array_values( $this->get_children() );
		$branches         = $this->get_resolved_branches( $settings );
		$loop_context     = RenderContext::get_instance()->current_loop_context();
		$listing_ids      = array_values( array_map( 'absint', (array) ( $loop_context['listing_ids'] ?? [] ) ) );
		$listing_index    = array_search( $listing_id, $listing_ids, true );
		$directory_type_id = DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );

		if ( empty( $loop_context ) ) {
			return '';
		}

		RenderContext::get_instance()->push_listing_context(
			$listing_id,
			false !== $listing_index ? (int) $listing_index : 0,
			$directory_type_id
		);

		ob_start();

		try {
			$selected = $this->resolve_selected_branch(
				$branches,
				$settings,
				$loop_context,
				RenderContext::get_instance()->current_listing_context()
			);

			$this->render_single_listing_card( $children, $selected );
		} finally {
			RenderContext::get_instance()->pop_listing_context();
		}

		return trim( (string) ob_get_clean() );
	}

	/**
	 * Resolve the raw child payload for the selected branch.
	 *
	 * @param array<string,mixed> $selected Selected branch metadata.
	 * @return array<string,mixed>|null
	 */
	protected function get_selected_child_raw_data( array $selected ): ?array {
		$selected_idx = isset( $selected['_index'] ) ? (int) $selected['_index'] : 0;
		$raw_children = $this->get_render_child_raw_elements();

		if ( ! isset( $raw_children[ $selected_idx ] ) || ! is_array( $raw_children[ $selected_idx ] ) ) {
			return null;
		}

		return $raw_children[ $selected_idx ];
	}

	/**
	 * Get cached raw child elements from the widget payload.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_render_child_raw_elements(): array {
		if ( is_array( $this->render_child_raw_elements ) ) {
			return $this->render_child_raw_elements;
		}

		$raw_data = $this->get_current_widget_raw_data();

		if ( null === $raw_data ) {
			$raw_data = $this->get_raw_data();
		}

		$raw_children  = array_values( (array) ( $raw_data['elements'] ?? [] ) );
		$normalized    = [];

		foreach ( $raw_children as $raw_child ) {
			if ( is_array( $raw_child ) ) {
				$normalized[] = $raw_child;
			}
		}

		$this->render_child_raw_elements = $normalized;

		return $this->render_child_raw_elements;
	}

	/**
	 * Resolve branch settings from normalized widget settings or raw element data.
	 *
	 * Elementor preview instances can drop nested repeater values from
	 * `get_settings_for_display()` while still preserving them in the raw payload.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_resolved_branches( array $settings ): array {
		$branches = $settings['branches'] ?? [];

		if ( empty( $branches ) ) {
			$raw_data = $this->get_current_widget_raw_data();

			if ( null === $raw_data ) {
				$raw_data = $this->get_raw_data();
			}

			$raw_settings = is_array( $raw_data['settings'] ?? null ) ? (array) $raw_data['settings'] : [];
			$branches     = $raw_settings['branches'] ?? [];
		}

		return StructureSerializer::get_instance()->normalize_branches(
			is_array( $branches ) ? $branches : []
		);
	}

	/**
	 * Resolve the current widget raw data from the active Elementor document.
	 *
	 * Frontend repeated rendering needs the saved document payload because the live
	 * nested widget tree can lose branch descendants while still keeping the top
	 * branch containers attached to the widget instance.
	 *
	 * @return array<string,mixed>|null
	 */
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

	/**
	 * Recursively find a raw Elementor element by id.
	 *
	 * @param array<int,array<string,mixed>> $elements Raw element collection.
	 * @param string                         $target_id Target element id.
	 * @return array<string,mixed>|null
	 */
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

	/**
	 * Determine whether raw branch data contains meaningful composition.
	 *
	 * @param array<string,mixed> $element_data Raw element data.
	 * @return bool
	 */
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

	/**
	 * Render a fresh Elementor element instance for the selected raw branch child.
	 *
	 * The same saved branch container is reused across many listings, so the
	 * runtime must render from raw branch payload rather than the live nested
	 * element tree bound to the parent widget instance.
	 *
	 * @param array<string,mixed> $selected_raw Selected branch raw element data.
	 * @return void
	 */
	protected function render_selected_child_raw_data( array $selected_raw ): void {
		$fresh_element = ElementTreeRenderService::get_instance()->create_element_instance( $selected_raw );

		if ( $fresh_element && method_exists( $fresh_element, 'print_element' ) ) {
			$fresh_element->print_element();
		}
	}

	/**
	 * Fallback renderer for the live nested child element.
	 *
	 * @param mixed $selected_child Selected branch child element.
	 * @return void
	 */
	protected function render_selected_child_live_element( $selected_child ): void {
		if ( method_exists( $selected_child, 'print_element' ) ) {
			$selected_child->print_element();
		}
	}

	/**
	 * Render repeated cards at the template position inside Listings Loop.
	 *
	 * @param array<int,mixed>       $children Child elements.
	 * @param array<int,array<string,mixed>> $branches Branch definitions.
	 * @param array<string,mixed>    $settings Widget settings.
	 * @param array<string,mixed>    $loop_context Loop context.
	 * @return void
	 */
	protected function render_loop_cards( array $children, array $branches, array $settings, array $loop_context ): void {
		$active_view = sanitize_key( (string) ( $loop_context['active_view'] ?? 'grid' ) );

		if ( 'map' === $active_view ) {
			$this->render_loop_map_view( $loop_context );

			return;
		}

		$listing_ids    = array_values( array_map( 'absint', (array) ( $loop_context['listing_ids'] ?? [] ) ) );
		$empty_message  = trim( (string) ( $loop_context['empty_message'] ?? '' ) );
		$empty_message  = '' !== $empty_message ? $empty_message : __( 'No listings matched the current settings.', 'directorist-elementor' );
		$pagination_type = sanitize_key( (string) ( $loop_context['pagination_type'] ?? 'numbered' ) );
		$cards_classes   = [
			'directorist-elementor-loop__cards',
			'directorist-archive-items',
			'directorist-archive-' . sanitize_html_class( $active_view ) . '-view',
		];

		if ( 'infinite_scroll' === $pagination_type ) {
			$cards_classes[] = 'directorist-infinite-scroll';
		}

		if ( empty( $listing_ids ) ) {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Listing Card Template', 'directorist-elementor' ),
					$empty_message,
					$empty_message
				)
			);

			return;
		}

		printf(
			'<div class="%s">',
			esc_attr( implode( ' ', $cards_classes ) )
		);

		$controller     = is_object( $loop_context['controller'] ?? null ) ? $loop_context['controller'] : null;
		$previous_post  = $GLOBALS['post'] ?? null;

		foreach ( $listing_ids as $index => $listing_id ) {
			$listing_id = absint( $listing_id );

			if ( $listing_id <= 0 ) {
				continue;
			}

			$listing_post = get_post( $listing_id );

			if ( $listing_post instanceof \WP_Post ) {
				$GLOBALS['post'] = $listing_post;
				setup_postdata( $listing_post );
			}

			if ( $controller && method_exists( $controller, 'set_loop_data' ) ) {
				$controller->set_loop_data();
			}

			$directory_type_id = DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );

			RenderContext::get_instance()->push_listing_context( $listing_id, $index, $directory_type_id );

			try {
				$selected = $this->resolve_selected_branch(
					$branches,
					$settings,
					$loop_context,
					RenderContext::get_instance()->current_listing_context()
				);

				echo '<article class="directorist-elementor-loop__item">';
				$this->render_single_listing_card( $children, $selected );
				echo '</article>';
			} finally {
				RenderContext::get_instance()->pop_listing_context();
			}
		}

		if ( $previous_post instanceof \WP_Post ) {
			$GLOBALS['post'] = $previous_post;
			setup_postdata( $previous_post );
		} else {
			unset( $GLOBALS['post'] );
			wp_reset_postdata();
		}

		echo '</div>';
	}

	/**
	 * Render frontend map output through the active Directorist listings controller.
	 *
	 * @param array<string,mixed> $loop_context Active loop context.
	 * @return void
	 */
	protected function render_loop_map_view( array $loop_context ): void {
		$controller          = $loop_context['controller'] ?? null;
		$asset_loader_class = null;
		$map_template_context = MapCardTemplateContext::get_instance();

		if ( class_exists( '\\Directorist\\Asset_Loader\\Asset_Loader' ) ) {
			$asset_loader_class = '\\Directorist\\Asset_Loader\\Asset_Loader';
		} elseif ( class_exists( '\\Directorist_Asset_Loader' ) ) {
			$asset_loader_class = '\\Directorist_Asset_Loader';
		}

		echo '<div class="directorist-elementor-loop__map">';

		if ( null !== $asset_loader_class ) {
			if ( method_exists( $asset_loader_class, 'enqueue_map_styles' ) ) {
				$asset_loader_class::enqueue_map_styles();
			}

			if ( method_exists( $asset_loader_class, 'enqueue_map_scripts' ) ) {
				$asset_loader_class::enqueue_map_scripts();
			}
		}

		if ( is_object( $controller ) && method_exists( $controller, 'render_map' ) ) {
			$map_template_context->push( $this );

			try {
				ob_start();
				$controller->render_map();
				$map_markup = trim( (string) ob_get_clean() );

				if ( '' !== $map_markup ) {
					echo $map_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} else {
					echo wp_kses_post(
						$this->render_placeholder(
							__( 'Map Preview', 'directorist-elementor' ),
							__( 'The current loop scope did not return any map output.', 'directorist-elementor' )
						)
					);
				}

				if ( ! empty( $controller->show_pagination ) && method_exists( $controller, 'pagination' ) ) {
					$controller->pagination();
				}
			} finally {
				$map_template_context->pop();
			}
		} else {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Map Preview', 'directorist-elementor' ),
					__( 'Map rendering is unavailable for the current loop context.', 'directorist-elementor' )
				)
			);
		}

		echo '</div>';
	}

	/**
	 * Render standalone editor preview when used outside loop context.
	 *
	 * @param array<int,mixed>            $children Child elements.
	 * @param array<int,array<string,mixed>> $branches Branch definitions.
	 * @param array<string,mixed>         $settings Widget settings.
	 * @return void
	 */
	protected function render_standalone_preview( array $children, array $branches, array $settings ): void {
		$preview_listing_id   = $this->resolve_preview_listing_id( $settings );
		$preview_directory_id = DirectoristBridge::get_instance()->get_listing_directory_type_id( $preview_listing_id );
		$preview_title        = $preview_listing_id > 0
			? DirectoristBridge::get_instance()->get_listing_title( $preview_listing_id )
			: __( 'No preview listing selected', 'directorist-elementor' );

		if ( $preview_listing_id > 0 ) {
			RenderContext::get_instance()->push_listing_context( $preview_listing_id, 0, $preview_directory_id );
		}

		try {
			$selected = $this->resolve_selected_branch(
				$branches,
				$settings,
				RenderContext::get_instance()->current_loop_context(),
				RenderContext::get_instance()->current_listing_context()
			);

			if ( $this->is_editor_context() ) {
				printf(
					'<div class="directorist-elementor-card-template__state"><p class="directorist-elementor-card-template__state-title">%1$s</p><p class="directorist-elementor-card-template__state-meta">%2$s</p></div>',
					esc_html__( 'Active Branch', 'directorist-elementor' ),
					esc_html(
						sprintf(
							/* translators: 1: branch label, 2: preview listing title. */
							__( '%1$s. Preview listing: %2$s.', 'directorist-elementor' ),
							(string) ( $selected['label'] ?? __( 'Default branch', 'directorist-elementor' ) ),
							$preview_title
						)
					)
				);
			}

			$this->render_single_listing_card( $children, $selected );
		} finally {
			if ( $preview_listing_id > 0 ) {
				RenderContext::get_instance()->pop_listing_context();
			}
		}
	}

	/**
	 * Resolve the active branch for the current listing or preview state.
	 *
	 * @param array<int,array<string,mixed>> $branches Branch definitions.
	 * @param array<string,mixed>            $settings Widget settings.
	 * @param array<string,mixed>            $loop_context Loop context.
	 * @param array<string,mixed>            $listing_context Listing context.
	 * @return array<string,mixed>
	 */
	protected function resolve_selected_branch(
		array $branches,
		array $settings = [],
		array $loop_context = [],
		array $listing_context = []
	): array {
		$active_view = ! empty( $loop_context['active_view'] )
			? (string) $loop_context['active_view']
			: EditorContext::get_instance()->resolve_preview_view_type( $settings );
		$active_dir  = ! empty( $listing_context['directory_type_id'] )
			? absint( $listing_context['directory_type_id'] )
			: (
				! empty( $loop_context['active_directory'] )
					? absint( $loop_context['active_directory'] )
					: EditorContext::get_instance()->resolve_preview_directory_type_id( $settings )
			);
		$selected    = BranchResolver::get_instance()->resolve( $branches, $active_dir, $active_view );
		$selected['_matched'] = ! empty( $selected );

		$selected['_view']              = $active_view;
		$selected['_directory_type_id'] = $active_dir;

		return $selected;
	}

	/**
	 * Resolve preview listing id for editor mode.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @return int
	 */
	protected function resolve_preview_listing_id( array $settings ): int {
		$preview_listing_id = absint( $settings['preview_listing_id'] ?? 0 );

		if ( $preview_listing_id > 0 ) {
			return $preview_listing_id;
		}

		return DirectoristBridge::get_instance()->get_default_preview_listing_id();
	}

	/**
	 * Resolve preview listing id in editor composition mode.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param array<string,mixed> $loop_context Active loop context.
	 * @return int
	 */
	protected function resolve_editor_preview_listing_id( array $settings, array $loop_context = [] ): int {
		$listing_ids = array_values( array_map( 'absint', (array) ( $loop_context['listing_ids'] ?? [] ) ) );

		if ( ! empty( $listing_ids[0] ) ) {
			return (int) $listing_ids[0];
		}

		return $this->resolve_preview_listing_id( $settings );
	}

	/**
	 * Resolve preview listing ids for the active editor scope.
	 *
	 * @param array<string,mixed> $loop_context Active loop context.
	 * @param int                 $active_directory_id Active directory type id.
	 * @return array<int,int>
	 */
	protected function resolve_editor_preview_listing_ids( array $loop_context, int $active_directory_id, string $active_view = 'grid' ): array {
		$listing_ids = array_values( array_filter( array_map( 'absint', (array) ( $loop_context['listing_ids'] ?? [] ) ) ) );
		$preview_limit = 'map' === sanitize_key( $active_view )
			? 1
			: max( 1, absint( $loop_context['query_args']['listings_per_page'] ?? $loop_context['query_state']['listingsPerPage'] ?? count( $listing_ids ) ) );

		if ( $active_directory_id > 0 ) {
			$matching_listing_ids = array_values(
				array_filter(
					$listing_ids,
					static function( int $listing_id ) use ( $active_directory_id ): bool {
						return $active_directory_id === DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );
					}
				)
			);

			if ( ! empty( $matching_listing_ids ) ) {
				$listing_ids = $matching_listing_ids;
			} else {
				$listing_ids = DirectoristBridge::get_instance()->get_recent_listing_ids( $preview_limit, $active_directory_id );
			}
		}

		if ( empty( $listing_ids ) ) {
			return [ 0 ];
		}

		return array_slice( $listing_ids, 0, $preview_limit );
	}

	/**
	 * Decide whether the editor should render runtime results instead of branch canvases.
	 *
	 * @param array<string,mixed> $loop_context Active loop context.
	 * @return bool
	 */
	protected function should_render_results_preview_in_editor( array $loop_context ): bool {
		if ( ! $this->is_editor_context() ) {
			return false;
		}

		return 'results' === (string) ( $loop_context['editor_preview_mode'] ?? '' );
	}

	/**
	 * Render the active editable card inside the editor preview.
	 *
	 * @param array<int,mixed>    $children Child elements.
	 * @param array<string,mixed> $selected Selected branch metadata.
	 * @param int                 $listing_id Preview listing id.
	 * @param string              $active_view Active loop view.
	 * @return void
	 */
	protected function render_editor_preview_card( array $children, array $selected, int $listing_id, string $active_view ): void {
		printf(
			'<article class="directorist-elementor-card-template__preview-card directorist-elementor-card-template__preview-card--%1$s">',
			esc_attr( sanitize_html_class( $active_view ) )
		);

		if ( $listing_id > 0 ) {
			$this->render_single_listing_card( $children, $selected );
		} else {
			echo wp_kses_post(
				$this->render_placeholder(
					__( 'Listing Preview', 'directorist-elementor' ),
					__( 'Add listing field widgets to compose the current directory and view card template.', 'directorist-elementor' )
				)
			);
		}

		echo '</article>';
	}

	/**
	 * Template for a newly inserted repeater branch.
	 *
	 * @return void
	 */
	protected function content_template_single_repeater_item() {
		?>
		<#
		const branchIndex = view.collection.length;
		const item = data;
		const branchLabel = item.label || '<?php echo esc_js( __( 'Branch', 'directorist-elementor' ) ); ?> ' + ( branchIndex + 1 );
		const branchView = item.view_type || 'grid';
		const branchDirectoryId = String( item.directory_type_id || '0' );
		const branchMetaLabel = branchLabel;
		const branchKey = 'directorist-card-branch-' + branchIndex;

		view.addRenderAttribute( branchKey, {
			'class': [ 'directorist-elementor-card-template__branch' ],
			'data-direl-branch-index': branchIndex,
			'data-direl-branch-view': branchView,
			'data-direl-branch-directory': branchDirectoryId,
			'data-direl-branch-title': branchMetaLabel,
		}, null, true );
		#>
		<div {{{ view.getRenderAttributeString( branchKey ) }}}>
			<div class="directorist-elementor-card-template__branch-header">
				<span
					class="directorist-elementor-card-template__branch-label"
					data-binding-index="{{ branchIndex + 1 }}"
					data-binding-type="repeater-item"
					data-binding-repeater-name="branches"
					data-binding-setting="label"
					data-binding-config='{"label":{"editType":"text"}}'
				>{{{ branchLabel }}}</span>
				<span class="directorist-elementor-card-template__branch-meta">{{{ branchMetaLabel }}}</span>
			</div>
			<div class="directorist-elementor-card-template__branch-canvas"></div>
		</div>
		<?php
	}

	/**
	 * Editor template.
	 *
	 * @return void
	 */
	protected function content_template() {
		?>
		<#
		const activeDirectoryId = String( settings.active_directory_type_id || '0' );
		const previewView = settings.active_view_type || 'grid';
		let activeBranchIndex = 0;

		if ( settings['branches'] ) {
			const exactMatchIndex = settings['branches'].findIndex( ( item ) => String( item.directory_type_id || '0' ) === activeDirectoryId && ( item.view_type || 'grid' ) === previewView );
			activeBranchIndex = -1 !== exactMatchIndex ? exactMatchIndex : 0;
		}
		#>
		<div class="directorist-elementor-card-template directorist-elementor-card-template--editor directorist-elementor-card-template--{{ previewView }}" data-direl-active-branch="{{ activeBranchIndex }}">
			<div class="directorist-elementor-card-template__preview-surface">
				<div class="directorist-elementor-placeholder directorist-elementor-card-template__preview-loading">
					<p class="directorist-elementor-placeholder__title"><?php echo esc_html__( 'Loading Preview', 'directorist-elementor' ); ?></p>
					<p><?php echo esc_html__( 'Rendering the active listing card for the current directory and view scope.', 'directorist-elementor' ); ?></p>
				</div>
			</div>
			<div class="directorist-elementor-card-template__branches directorist-elementor-card-template__branches--storage" aria-hidden="true">
				<# if ( settings['branches'] ) { #>
					<# _.each( settings['branches'], function( item, index ) {
						const branchLabel = item.label || '<?php echo esc_js( __( 'Branch', 'directorist-elementor' ) ); ?> ' + ( index + 1 );
						const branchDirectoryId = String( item.directory_type_id || '0' );
						const branchView = item.view_type || 'grid';
						const branchMetaLabel = branchLabel;
						const branchKey = 'directorist-card-branch-' + index;

						view.addRenderAttribute( branchKey, {
							'class': [ 'directorist-elementor-card-template__branch', index === activeBranchIndex ? 'is-active' : 'is-inactive' ],
							'data-direl-branch-index': index,
							'data-direl-branch-view': branchView,
							'data-direl-branch-directory': branchDirectoryId,
							'data-direl-branch-active': index === activeBranchIndex ? 'true' : 'false',
							'data-direl-branch-title': branchMetaLabel,
						} );
					#>
						<div {{{ view.getRenderAttributeString( branchKey ) }}}>
							<div class="directorist-elementor-card-template__branch-header">
								<span
									class="directorist-elementor-card-template__branch-label"
									data-binding-index="{{ index + 1 }}"
									data-binding-type="repeater-item"
									data-binding-repeater-name="branches"
									data-binding-setting="label"
									data-binding-config='{"label":{"editType":"text"}}'
								>{{{ branchLabel }}}</span>
								<span class="directorist-elementor-card-template__branch-meta">{{{ branchMetaLabel }}}</span>
							</div>
							<div class="directorist-elementor-card-template__branch-canvas"></div>
						</div>
					<# } ); #>
				<# } #>
			</div>
		</div>
		<?php
	}

	/**
	 * Get the editor-facing branch title.
	 *
	 * @param array<string,mixed> $branch Branch metadata.
	 * @return string
	 */
	protected function get_branch_display_title( array $branch ): string {
		$directory_type_id = absint( $branch['_directory_type_id'] ?? $branch['directory_type_id'] ?? 0 );
		$directory_label   = DirectoristBridge::get_instance()->get_directory_label( $directory_type_id );
		$view_type         = sanitize_key( (string) ( $branch['_view'] ?? $branch['view_type'] ?? 'grid' ) );

		return sprintf(
			'%1$s / %2$s',
			$directory_label,
			ucfirst( $view_type )
		);
	}

	/**
	 * Get the active editor view label.
	 *
	 * @param string $view_type Active view type.
	 * @return string
	 */
	protected function get_editor_active_view_label( string $view_type ): string {
		switch ( sanitize_key( $view_type ) ) {
			case 'list':
				return __( 'Editing List Card', 'directorist-elementor' );

			case 'map':
				return __( 'Editing Map Card', 'directorist-elementor' );

			case 'grid':
			default:
				return __( 'Editing Grid Card', 'directorist-elementor' );
		}
	}
}
