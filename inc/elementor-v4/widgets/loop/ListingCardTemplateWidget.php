<?php
/**
 * Listing card template widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use DirectoristElementor\ElementorV4\Composition\BranchResolver;
use DirectoristElementor\ElementorV4\Composition\StructureDefaults;
use DirectoristElementor\ElementorV4\Composition\StructureSerializer;
use DirectoristElementor\ElementorV4\Context\EditorContext;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use Elementor\Controls_Manager;
use Elementor\Modules\NestedElements\Base\Widget_Nested_Base;
use Elementor\Modules\NestedElements\Controls\Control_Nested_Repeater;
use Elementor\Repeater;

class ListingCardTemplateWidget extends Widget_Nested_Base {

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
		return 'eicon-nested-tabs';
	}

	/**
	 * Get categories.
	 *
	 * @return array<int,string>
	 */
	public function get_categories(): array {
		return [ \DirectoristElementor\ElementorV4\CategoryRegistrar::CATEGORY_SLUG ];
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
		return '.directorist-elementor-card-template__content';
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
			'template_status',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'This nested widget owns directory/view composition branches. Child containers are the branch trees.', 'directorist-elementor' ),
				'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_branches',
			[
				'label' => __( 'Branches', 'directorist-elementor' ),
			]
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'label',
			[
				'label'       => __( 'Label', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'All / Grid', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$repeater->add_control(
			'directory_type_id',
			[
				'label'   => __( 'Directory', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '0',
				'options' => \DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance()->get_directory_options( true ),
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

		$this->add_control(
			'branches',
			[
				'label'       => __( 'Branch Definitions', 'directorist-elementor' ),
				'type'        => Control_Nested_Repeater::CONTROL_TYPE,
				'fields'      => $repeater->get_controls(),
				'default'     => StructureDefaults::get_instance()->get_default_branches(),
				'title_field' => '{{{ label }}}',
				'button_text' => __( 'Add Branch', 'directorist-elementor' ),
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
		$settings      = $this->get_settings_for_display();
		$children      = $this->get_children();
		$branches      = StructureSerializer::get_instance()->normalize_branches( $settings['branches'] ?? [] );
		$loop_context  = RenderContext::get_instance()->current_loop_context();
		$active_view   = ! empty( $loop_context['active_view'] )
			? (string) $loop_context['active_view']
			: EditorContext::get_instance()->resolve_preview_view_type( $settings );
		$active_dir    = ! empty( $loop_context['active_directory'] )
			? absint( $loop_context['active_directory'] )
			: EditorContext::get_instance()->resolve_preview_directory_type_id( $settings );
		$selected      = BranchResolver::get_instance()->resolve( $branches, $active_dir, $active_view );
		$selected_idx  = isset( $selected['_index'] ) ? (int) $selected['_index'] : 0;
		$instance_id   = InstanceState::get_instance()->normalize_instance_id( 'dgbi-card-template-' . $this->get_id() );
		$attributes    = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'listing-card-template',
			[
				'class' => 'directorist-elementor-card-template',
			]
		);

		echo '<div';

		foreach ( $attributes as $attribute_name => $attribute_value ) {
			printf( ' %1$s="%2$s"', esc_attr( $attribute_name ), esc_attr( $attribute_value ) );
		}

		echo '>';

		if ( EditorContext::get_instance()->is_editor_request() ) {
			printf(
				'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">%1$s</p><p class="directorist-elementor-placeholder__meta">%2$s</p></div>',
				esc_html__( 'Active Branch', 'directorist-elementor' ),
				esc_html(
					sprintf(
						/* translators: 1: branch label, 2: active view. */
						__( '%1$s selected for %2$s view.', 'directorist-elementor' ),
						(string) ( $selected['label'] ?? __( 'Default branch', 'directorist-elementor' ) ),
						$active_view
					)
				)
			);
		}

		echo '<div class="directorist-elementor-card-template__content">';

		if ( isset( $children[ $selected_idx ] ) ) {
			$children[ $selected_idx ]->print_element();
		} else {
			echo wp_kses_post( StructureDefaults::get_instance()->get_fallback_card_markup() );
		}

		echo '</div>';
		echo '</div>';
	}
}
