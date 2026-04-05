<?php
/**
 * Container-based listings loop element.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Elements\Loop;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Context\EditorContext;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\LoopRenderService;
use Elementor\Controls_Manager;
use Elementor\Includes\Elements\Container;

class ListingsLoopElement extends Container {

	/**
	 * Cached loop runtime state keyed by instance id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	protected array $runtime_state_cache = [];

	/**
	 * Get element type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return 'directorist_listings_loop';
	}

	/**
	 * Get element name.
	 *
	 * @return string
	 */
	public function get_name() {
		return static::get_type();
	}

	/**
	 * Get element title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Listings Loop', 'directorist-elementor' );
	}

	/**
	 * Get element icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-posts-grid';
	}

	/**
	 * Align the element with optimized markup behavior.
	 *
	 * @return bool
	 */
	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	/**
	 * Initial editor config.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_initial_config() {
		$config = parent::get_initial_config();

		$config['show_in_panel'] = true;
		$config['categories'] = [ CategoryRegistrar::CATEGORY_SLUG ];
		$config['title'] = $this->get_title();
		$config['icon'] = $this->get_icon();
		$config['include_in_widgets_config'] = true;

		return $config;
	}

	/**
	 * Register loop controls and native container controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->register_loop_controls();
		parent::register_controls();
	}

	/**
	 * Register loop-specific controls.
	 *
	 * @return void
	 */
	protected function register_loop_controls(): void {
		$directory_options = DirectoristBridge::get_instance()->get_directory_options();
		$listing_options   = DirectoristBridge::get_instance()->get_recent_listing_options( 50 );

		$this->start_controls_section(
			'section_loop_content',
			[
				'label' => __( 'Loop', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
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
				'type'    => Controls_Manager::HIDDEN,
				'default' => 0,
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
				'type'    => Controls_Manager::HIDDEN,
				'default' => 0,
			]
		);

		$this->add_control(
			'active_view_type',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 'grid',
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
	}

	/**
	 * Extend container wrapper attributes.
	 *
	 * @return void
	 */
	protected function add_render_attributes() {
		parent::add_render_attributes();

		$settings         = $this->get_settings_for_display();
		$instance_id      = InstanceState::get_instance()->normalize_instance_id( 'dgbi-loop-' . $this->get_id() );
		$runtime_state    = $this->get_runtime_state( $settings, $instance_id );
		$query_args       = is_array( $runtime_state['query_args'] ?? null ) ? (array) $runtime_state['query_args'] : [];
		$active_directory = (int) ( $runtime_state['active_directory'] ?? 0 );
		$active_view      = (string) ( $runtime_state['active_view'] ?? 'grid' );
		$listing_ids      = array_values( array_map( 'absint', (array) ( $runtime_state['listing_ids'] ?? [] ) ) );
		$data_atts        = is_array( $runtime_state['data_atts'] ?? null ) ? (array) $runtime_state['data_atts'] : [];

		$this->add_render_attribute(
			'_wrapper',
			[
				'class'               => [
					'directorist-elementor-loop',
					'directorist-elementor-loop--' . sanitize_html_class( $active_view ),
				],
				'style'               => LoopRenderService::get_instance()->build_loop_style( $settings, $active_view ),
				'data-atts'           => ! empty( $data_atts ) ? wp_json_encode( $data_atts ) : null,
				'data-dgbi-view'      => $active_view,
				'data-dgbi-directory' => (string) $active_directory,
				'data-pagination-type'=> (string) ( $query_args['pagination_type'] ?? 'numbered' ),
				'data-listings-count' => (string) count( $listing_ids ),
				'data-dgbi-instance'  => $instance_id,
			]
		);
	}

	/**
	 * Print element content.
	 *
	 * @return void
	 */
	protected function print_content() {
		$instance_id      = InstanceState::get_instance()->normalize_instance_id( 'dgbi-loop-' . $this->get_id() );
		$settings         = $this->get_settings_for_display();
		$children         = array_values( $this->get_children() );
		$has_composition  = $this->has_composition_children( $children );
		$runtime_state    = $this->get_runtime_state( $settings, $instance_id );

		LoopRenderService::get_instance()->push_loop_context( $runtime_state );

		try {
			if ( $this->is_editor_context() ) {
				echo LoopRenderService::get_instance()->render_editor_state_markup( $runtime_state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
						__( 'Loop Composition Missing', 'directorist-elementor' ),
						__( 'Add child widgets directly inside Listings Loop. Insert Listing Card Template where repeated listings should appear.', 'directorist-elementor' )
					)
				);
			}

			echo '</div>';
		} finally {
			RenderContext::get_instance()->pop_loop_context();
		}
	}

	/**
	 * Editor template.
	 *
	 * @return void
	 */
	protected function content_template() {
		?>
		<#
		const editorConfig = window.directoristElementorV4Editor || {};
		const directoryOptions = editorConfig.directoryOptions || {};
		const viewLabels = editorConfig.viewLabels || { grid: 'Grid', list: 'List', map: 'Map' };
		const selectedDirectoryIds = Array.isArray( settings.directory_type_ids ) ? settings.directory_type_ids : [];
		const previewView = settings.active_view_type || settings.view_type || 'grid';
		const seenDirectories = {};
		const directoryTabs = [];
		const viewIcons = {
			grid: 'eicon-gallery-grid',
			list: 'eicon-post-list',
			map: 'eicon-google-maps',
		};

		const pushDirectoryTab = ( directoryId ) => {
			const normalizedId = String( directoryId || '0' );

			if ( '0' === normalizedId || seenDirectories[ normalizedId ] ) {
				return;
			}

			seenDirectories[ normalizedId ] = true;

			if ( undefined === directoryOptions[ normalizedId ] ) {
				return;
			}

			directoryTabs.push( {
				id: normalizedId,
				label: directoryOptions[ normalizedId ],
			} );
		};

		if ( selectedDirectoryIds.length ) {
			_.each( selectedDirectoryIds, function( directoryId ) {
				pushDirectoryTab( directoryId );
			} );
		} else {
			_.each( Object.keys( directoryOptions ), function( directoryId ) {
				pushDirectoryTab( directoryId );
			} );
		}

		pushDirectoryTab( settings.default_directory_type_id || 0 );
		pushDirectoryTab( settings.active_directory_type_id || 0 );
		const activeDirectoryId = String(
			settings.active_directory_type_id ||
			settings.default_directory_type_id ||
			( directoryTabs.length ? directoryTabs[ 0 ].id : 0 )
		);
		#>
		<# if ( 'boxed' === settings.content_width ) { #>
			<div class="e-con-inner">
		<# } #>
		<div class="directorist-elementor-loop__state">
			<p class="directorist-elementor-loop__notice"><?php echo esc_html__( 'Compose your loop with child widgets such as search, header, filters, pagination, and card template.', 'directorist-elementor' ); ?></p>
			<div class="directorist-elementor-loop__scope" role="group" aria-label="<?php echo esc_attr__( 'Listing branch scope', 'directorist-elementor' ); ?>">
				<div class="directorist-elementor-loop__directory-tabs">
					<# _.each( directoryTabs, function( tab ) { #>
						<button type="button" class="directorist-elementor-loop__scope-button directorist-elementor-loop__scope-button--directory {{ tab.id === activeDirectoryId ? 'is-active' : '' }}" data-dgbi-loop-directory="{{ tab.id }}">{{{ tab.label }}}</button>
					<# } ); #>
				</div>
				<div class="directorist-elementor-loop__view-tabs">
					<# _.each( [ 'grid', 'list', 'map' ], function( viewType ) { #>
						<button
							type="button"
							class="directorist-elementor-loop__scope-button directorist-elementor-loop__scope-button--view {{ viewType === previewView ? 'is-active' : '' }}"
							data-dgbi-loop-view="{{ viewType }}"
							aria-label="{{ viewLabels[ viewType ] || viewType }}"
							title="{{ viewLabels[ viewType ] || viewType }}"
						>
							<i class="{{ viewIcons[ viewType ] || '' }}" aria-hidden="true"></i>
						</button>
					<# } ); #>
				</div>
			</div>
		</div>
		<div class="directorist-elementor-loop__inner"></div>
		<# if ( 'boxed' === settings.content_width ) { #>
			</div>
		<# } #>
		<?php
	}

	/**
	 * Resolve and cache loop runtime state for the current element instance.
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $instance_id Instance id.
	 * @return array<string,mixed>
	 */
	protected function get_runtime_state( array $settings, string $instance_id ): array {
		if ( isset( $this->runtime_state_cache[ $instance_id ] ) ) {
			return $this->runtime_state_cache[ $instance_id ];
		}

		$this->runtime_state_cache[ $instance_id ] = LoopRenderService::get_instance()->build_runtime_state(
			$settings,
			$instance_id,
			$this->is_editor_context(),
			null
		);

		return $this->runtime_state_cache[ $instance_id ];
	}

	/**
	 * Check editor request.
	 *
	 * @return bool
	 */
	protected function is_editor_context(): bool {
		return EditorContext::get_instance()->is_editor_request();
	}

	/**
	 * Format attribute array.
	 *
	 * @param array<string,mixed> $attributes Attributes.
	 * @return string
	 */
	protected function format_html_attributes( array $attributes ): string {
		$pairs = [];

		foreach ( $attributes as $attribute_name => $attribute_value ) {
			if ( null === $attribute_value || false === $attribute_value ) {
				continue;
			}

			if ( is_array( $attribute_value ) ) {
				$attribute_value = implode( ' ', array_filter( array_map( 'strval', $attribute_value ) ) );
			}

			$pairs[] = sprintf(
				'%1$s="%2$s"',
				esc_attr( $attribute_name ),
				esc_attr( (string) $attribute_value )
			);
		}

		return implode( ' ', $pairs );
	}

	/**
	 * Render placeholder markup.
	 *
	 * @param string $title Title.
	 * @param string $description Description.
	 * @param string $meta Meta.
	 * @return string
	 */
	protected function render_placeholder( string $title, string $description, string $meta = '' ): string {
		$meta_markup = '' !== $meta
			? sprintf( '<p class="directorist-elementor-placeholder__meta">%s</p>', esc_html( $meta ) )
			: '';

		return sprintf(
			'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">%1$s</p><p>%2$s</p>%3$s</div>',
			esc_html( $title ),
			esc_html( $description ),
			$meta_markup
		);
	}

	/**
	 * Determine whether child elements contain meaningful composition.
	 *
	 * @param array<int,mixed> $children Child elements.
	 * @return bool
	 */
	protected function has_composition_children( array $children ): bool {
		foreach ( $children as $child ) {
			if ( $this->has_composition_content( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determine whether an element has real composition content.
	 *
	 * @param mixed $element Element instance.
	 * @return bool
	 */
	protected function has_composition_content( $element ): bool {
		if ( ! is_object( $element ) ) {
			return false;
		}

		if ( ! $this->is_container_element( $element ) ) {
			return true;
		}

		if ( ! method_exists( $element, 'get_children' ) ) {
			return false;
		}

		foreach ( (array) $element->get_children() as $child ) {
			if ( $this->has_composition_content( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if an element is a container node.
	 *
	 * @param mixed $element Element instance.
	 * @return bool
	 */
	protected function is_container_element( $element ): bool {
		if ( ! is_object( $element ) || ! method_exists( $element, 'get_data' ) ) {
			return false;
		}

		$data = (array) $element->get_data();

		return 'container' === (string) ( $data['elType'] ?? '' ) || static::get_type() === (string) ( $data['elType'] ?? '' );
	}
}
