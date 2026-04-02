<?php
/**
 * Listings loop widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Composition\StructureDefaults;
use DirectoristElementor\ElementorV4\Context\EditorContext;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Query\ListingsQueryService;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractDirectoristNestedWidget;
use Elementor\Controls_Manager;
use Elementor\Plugin as ElementorPlugin;

class ListingsLoopWidget extends AbstractDirectoristNestedWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listings_loop';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listings Loop', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'loop', 'archive', 'search' ] );
	}

	/**
	 * Resolve child elements for loop composition.
	 *
	 * The loop owns a single internal slot container. This override keeps runtime
	 * compatibility with saved data that may contain direct widget children.
	 *
	 * @param array<string,mixed> $element_data Child element data.
	 * @return \Elementor\Element_Base|\Elementor\Widget_Base|null
	 */
	protected function _get_default_child_type( array $element_data ) {
		$element_type = (string) ( $element_data['elType'] ?? '' );
		$widget_type  = (string) ( $element_data['widgetType'] ?? '' );

		if ( '' !== $element_type ) {
			$element = ElementorPlugin::$instance->elements_manager->get_element_types( $element_type );

			if ( $element ) {
				return $element;
			}
		}

		if ( '' !== $widget_type ) {
			return ElementorPlugin::$instance->widgets_manager->get_widget_types( $widget_type );
		}

		return null;
	}

	/**
	 * Get default nested children.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_default_children_elements() {
		return StructureDefaults::get_instance()->get_default_loop_children_elements();
	}

	/**
	 * Get repeater title key.
	 *
	 * @return string
	 */
	protected function get_default_repeater_title_setting_key() {
		return 'label';
	}

	/**
	 * Get default child title.
	 *
	 * @return string
	 */
	protected function get_default_children_title() {
		/* translators: %d: Content area number. */
		return esc_html__( 'Loop Content #%d', 'directorist-elementor' );
	}

	/**
	 * Get child placeholder selector.
	 *
	 * @return string
	 */
	protected function get_default_children_placeholder_selector() {
		return '.directorist-elementor-loop__inner';
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$directory_options     = DirectoristBridge::get_instance()->get_directory_options();
		$directory_options_all = DirectoristBridge::get_instance()->get_directory_options( true );
		$listing_options       = DirectoristBridge::get_instance()->get_recent_listing_options( 50 );

		$this->start_controls_section(
			'section_loop_content',
			[
				'label' => __( 'Loop', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'query_mode',
			[
				'label'   => __( 'Query Mode', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'default',
				'options' => [
					'default' => __( 'Default', 'directorist-elementor' ),
					'custom'  => __( 'Custom', 'directorist-elementor' ),
				],
			]
		);

		$this->add_control(
			'query_type',
			[
				'label'   => __( 'Query Type', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'regular',
				'options' => [
					'regular'   => __( 'Regular', 'directorist-elementor' ),
					'selective' => __( 'Selective', 'directorist-elementor' ),
				],
				'condition' => [
					'query_mode' => 'custom',
				],
			]
		);

		$this->add_control(
			'listing_ids',
			[
				'label'       => __( 'Listings', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => $listing_options,
				'condition'   => [
					'query_mode' => 'custom',
					'query_type' => 'selective',
				],
			]
		);

		$this->add_control(
			'directory_type_ids',
			[
				'label'       => __( 'Directories', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => $directory_options,
				'condition'   => [
					'query_mode' => 'custom',
				],
			]
		);

		$this->add_control(
			'default_directory_type_id',
			[
				'label'     => __( 'Default Directory', 'directorist-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 0,
				'options'   => $directory_options_all,
				'condition' => [
					'query_mode' => 'custom',
				],
			]
		);

		$this->add_control(
			'view_type',
			[
				'label'   => __( 'Frontend View', 'directorist-elementor' ),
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
					'date'  => __( 'Date', 'directorist-elementor' ),
					'title' => __( 'Title', 'directorist-elementor' ),
					'rand'  => __( 'Random', 'directorist-elementor' ),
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
					'DESC' => __( 'Descending', 'directorist-elementor' ),
					'ASC'  => __( 'Ascending', 'directorist-elementor' ),
				],
			]
		);

		$this->add_control(
			'columns',
			[
				'label'   => __( 'Grid Columns', 'directorist-elementor' ),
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
			'card_gap',
			[
				'label'   => __( 'Card Gap', 'directorist-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 20,
				'min'     => 0,
			]
		);

		$this->add_control(
			'empty_state_message',
			[
				'label'       => __( 'Empty State Message', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => __( 'No listings matched the current settings.', 'directorist-elementor' ),
				'rows'        => 2,
				'placeholder' => __( 'No listings matched the current settings.', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'active_directory_type_id',
			[
				'label'   => __( 'Preview Directory', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 0,
				'options' => $directory_options_all,
			]
		);

		$this->add_control(
			'active_view_type',
			[
				'label'   => __( 'Preview View', 'directorist-elementor' ),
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
			'editor_preview_mode',
			[
				'label'   => __( 'Editor Preview', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'structure',
				'options' => [
					'structure' => __( 'Structure', 'directorist-elementor' ),
					'results'   => __( 'Results Preview', 'directorist-elementor' ),
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$instance_id      = InstanceState::get_instance()->normalize_instance_id( 'dgbi-loop-' . $this->get_id() );
		$settings         = $this->get_settings_for_display();
		$children         = array_values( $this->get_children() );
		$has_composition  = $this->has_composition_children( $children );
		$query_result     = ListingsQueryService::get_instance()->query_listings( $settings, $this->is_editor_context() ? 3 : null, $instance_id );
		$directorist_args = $query_result['query_args'];
		$active_directory = $this->is_editor_context()
			? EditorContext::get_instance()->resolve_preview_directory_type_id( $settings )
			: absint( $query_result['active_directory_type_id'] ?? $directorist_args['default_directory_type'] ?? 0 );
		$active_view      = $this->is_editor_context()
			? EditorContext::get_instance()->resolve_preview_view_type( $settings )
			: (string) ( $query_result['active_view'] ?? $directorist_args['view'] ?? 'grid' );
		$listing_ids      = array_values( array_map( 'absint', (array) ( $query_result['ids'] ?? [] ) ) );
		$total            = (int) ( $query_result['total'] ?? 0 );
		$max_pages        = (int) ( $query_result['max_pages'] ?? 1 );
		$empty_message    = trim( (string) ( $settings['empty_state_message'] ?? '' ) );
		$empty_message    = '' !== $empty_message ? $empty_message : __( 'No listings matched the current settings.', 'directorist-elementor' );
		$data_atts        = is_array( $query_result['data_atts'] ?? null ) ? (array) $query_result['data_atts'] : [];
		$editor_preview_mode = $this->is_editor_context()
			? $this->resolve_editor_preview_mode( $settings )
			: '';
		$root_attributes  = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'listings-loop',
			[
				'class'               => [
					'directorist-elementor-loop',
					'directorist-elementor-loop--' . sanitize_html_class( $active_view ),
				],
				'style'               => $this->build_loop_style( $settings, $active_view ),
				'data-atts'           => ! empty( $data_atts ) ? wp_json_encode( $data_atts ) : null,
				'data-dgbi-view'      => $active_view,
				'data-dgbi-directory' => (string) $active_directory,
				'data-pagination-type'=> (string) ( $directorist_args['pagination_type'] ?? 'numbered' ),
				'data-listings-count' => (string) count( $listing_ids ),
			]
		);

		RenderContext::get_instance()->push_loop_context(
			$instance_id,
			$directorist_args,
			$active_view,
			$active_directory,
			[
				'controller'      => $query_result['controller'] ?? null,
				'data_atts'       => $data_atts,
				'query_state'     => is_array( $query_result['query_state'] ?? null ) ? (array) $query_result['query_state'] : [],
				'listing_ids'    => $listing_ids,
				'total'          => $total,
				'max_pages'      => $max_pages,
				'current_page'   => (int) ( $query_result['current_page'] ?? 1 ),
				'empty_message'  => $empty_message,
				'pagination_type'=> (string) ( $directorist_args['pagination_type'] ?? 'numbered' ),
				'listings_columns' => (int) ( $directorist_args['columns'] ?? 3 ),
				'directory_type_ids' => array_values( array_map( 'absint', (array) ( $directorist_args['directory_type_ids'] ?? [] ) ) ),
				'default_directory_type_id' => $active_directory,
				'editor_preview_mode' => $editor_preview_mode,
			]
		);

		try {
			echo '<div ' . $this->format_html_attributes( $root_attributes ) . '>';

			if ( $this->is_editor_context() ) {
				printf(
					'<div class="directorist-elementor-loop__state"><p class="directorist-elementor-loop__state-title">%1$s</p><p>%2$s</p><p class="directorist-elementor-loop__state-meta">%3$s</p></div>',
					esc_html__( 'Listings Loop', 'directorist-elementor' ),
					esc_html(
						'results' === $editor_preview_mode
							? __( 'Previewing repeated loop results. Switch Editor Preview back to Structure when you want to edit the branch canvases directly.', 'directorist-elementor' )
							: __( 'Use the loop canvas to add child widgets. The internal slot container is handled automatically so inserted widgets still use native Elementor controls and styles.', 'directorist-elementor' )
					),
					esc_html(
						sprintf(
							/* translators: 1: listing count, 2: active view, 3: page count. */
							__( '%1$d preview listings resolved, active view: %2$s, total pages: %3$d.', 'directorist-elementor' ),
							$total,
							$active_view,
							max( 1, $max_pages )
						)
					)
				);
			}

			echo '<div class="directorist-elementor-loop__inner">';

			foreach ( $children as $child ) {
				if ( is_object( $child ) && method_exists( $child, 'print_element' ) ) {
					$child->print_element();
				}
			}

			if ( ! $has_composition ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Loop Content Missing', 'directorist-elementor' ),
						__( 'Add child widgets directly inside Listings Loop. Insert Listing Card Template where repeated listings should appear.', 'directorist-elementor' )
					)
				);
			}

			echo '</div>';
			echo '</div>';
		} finally {
			RenderContext::get_instance()->pop_loop_context();
		}
	}

	/**
	 * Build CSS custom properties for the loop wrapper.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param string              $active_view Active view.
	 * @return string
	 */
	protected function build_loop_style( array $settings, string $active_view ): string {
		$columns = 'grid' === $active_view ? max( 1, min( 4, absint( $settings['columns'] ?? 3 ) ) ) : 1;
		$gap     = max( 0, absint( $settings['card_gap'] ?? 20 ) );

		return sprintf(
			'--dgbi-loop-columns:%1$d;--dgbi-loop-gap:%2$dpx;',
			$columns,
			$gap
		);
	}

	/**
	 * Resolve the editor rendering mode.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @return string
	 */
	protected function resolve_editor_preview_mode( array $settings ): string {
		$preview_mode = sanitize_key( (string) ( $settings['editor_preview_mode'] ?? 'structure' ) );

		return in_array( $preview_mode, [ 'structure', 'results' ], true ) ? $preview_mode : 'structure';
	}

	/**
	 * Editor template for nested host behavior.
	 *
	 * @return void
	 */
	protected function content_template() {
		?>
		<#
		const previewView = settings.active_view_type || settings.view_type || 'grid';
		#>
		<div class="directorist-elementor-loop directorist-elementor-loop--{{ previewView }}">
			<div class="directorist-elementor-loop__state">
				<p class="directorist-elementor-loop__state-title"><?php echo esc_html__( 'Listings Loop', 'directorist-elementor' ); ?></p>
				<p><?php echo esc_html__( 'Add child widgets through the loop canvas. Listings Loop routes insertion into its internal slot automatically.', 'directorist-elementor' ); ?></p>
			</div>
			<div class="directorist-elementor-loop__inner"></div>
		</div>
		<?php
	}
}
