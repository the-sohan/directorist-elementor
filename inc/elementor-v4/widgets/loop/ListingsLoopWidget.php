<?php
/**
 * Listings loop widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Context\EditorContext;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Query\ListingsQueryService;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractDirectoristWidget;
use Elementor\Controls_Manager;

class ListingsLoopWidget extends AbstractDirectoristWidget {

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
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$directory_options     = DirectoristBridge::get_instance()->get_directory_options();
		$directory_options_all = DirectoristBridge::get_instance()->get_directory_options( true );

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

		$this->end_controls_section();
	}

	/**
	 * Render the widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings           = $this->get_settings_for_display();
		$query_result       = ListingsQueryService::get_instance()->query_listings( $settings, $this->is_editor_context() ? 3 : null );
		$directorist_args   = $query_result['query_args'];
		$instance_id        = InstanceState::get_instance()->normalize_instance_id( 'dgbi-loop-' . $this->get_id() );
		$active_directory   = $this->is_editor_context()
			? EditorContext::get_instance()->resolve_preview_directory_type_id( $settings )
			: absint( $directorist_args['default_directory_type'] ?? 0 );
		$active_view        = $this->is_editor_context()
			? EditorContext::get_instance()->resolve_preview_view_type( $settings )
			: (string) ( $directorist_args['view'] ?? 'grid' );
		$root_attributes    = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'listings-loop',
			[
				'class' => 'directorist-elementor-loop directorist-elementor-loop--' . sanitize_html_class( $active_view ),
			]
		);
		$listing_ids        = (array) ( $query_result['ids'] ?? [] );
		$total              = (int) ( $query_result['total'] ?? 0 );

		RenderContext::get_instance()->push_loop_context( $instance_id, $directorist_args, $active_view, $active_directory );

		try {
			echo '<div ' . $this->format_html_attributes( $root_attributes ) . '>';

			if ( empty( $listing_ids ) ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Listings Loop', 'directorist-elementor' ),
						__( 'No listings matched the current settings.', 'directorist-elementor' ),
						__( 'The query service is wired and ready for the next composition phase.', 'directorist-elementor' )
					)
				);
				echo '</div>';

				return;
			}

			printf(
				'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">%1$s</p><p>%2$s</p><p class="directorist-elementor-placeholder__meta">%3$s</p></div>',
				esc_html__( 'Listings Loop', 'directorist-elementor' ),
				esc_html__( 'Phase 0 scaffold: query, instance state, and runtime context are active.', 'directorist-elementor' ),
				esc_html(
					sprintf(
						/* translators: 1: listing count, 2: active view. */
						__( '%1$d listings resolved, active view: %2$s.', 'directorist-elementor' ),
						$total,
						$active_view
					)
				)
			);

			echo '<ul class="directorist-elementor-loop-list">';

			foreach ( $listing_ids as $index => $listing_id ) {
				$directory_type_id = DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );
				$directory_label   = DirectoristBridge::get_instance()->get_directory_label( $directory_type_id );
				$permalink         = get_permalink( $listing_id );

				RenderContext::get_instance()->push_listing_context( $listing_id, $index, $directory_type_id );

				try {
					printf(
						'<li class="directorist-elementor-loop-list__item"><a href="%1$s">%2$s</a>%3$s</li>',
						esc_url( $permalink ?: '#' ),
						esc_html( get_the_title( $listing_id ) ?: sprintf( __( 'Listing #%d', 'directorist-elementor' ), $listing_id ) ),
						'' !== $directory_label ? ' <span class="directorist-elementor-placeholder__meta">(' . esc_html( $directory_label ) . ')</span>' : ''
					);
				} finally {
					RenderContext::get_instance()->pop_listing_context();
				}
			}

			echo '</ul>';
			echo '</div>';
		} finally {
			RenderContext::get_instance()->pop_loop_context();
		}
	}
}
