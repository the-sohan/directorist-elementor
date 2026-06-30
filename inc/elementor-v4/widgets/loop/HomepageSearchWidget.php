<?php
/**
 * Homepage search widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\LoopRenderService;
use Elementor\Controls_Manager;

class HomepageSearchWidget extends ListingsSearchWidget {
	/**
	 * Get element type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return 'directorist_homepage_search';
	}

	/**
	 * Get element slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return static::get_type();
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Homepage Search', 'directorist-elementor' );
	}

	/**
	 * Keep Elementor's element cache from freezing template-derived search context.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$directory_options         = DirectoristBridge::get_instance()->get_directory_options();
		$default_directory_options = [ 0 => __( 'Use First Selected Directory', 'directorist-elementor' ) ] + $directory_options;

		$this->start_controls_section(
			'section_homepage_search_settings',
			[
				'label' => __( 'Settings', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'directory_type_ids',
			[
				'label'       => __( 'Directory Types', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => $directory_options,
				'description' => __( 'Select one or more directories this homepage search can submit to the result template.', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'default_directory_type_id',
			[
				'label'       => __( 'Default Directory', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 0,
				'options'     => $default_directory_options,
				'description' => __( 'Controls the initial active directory when multiple directories are selected.', 'directorist-elementor' ),
			]
		);

		$this->end_controls_section();

		parent::register_widget_controls();
	}

	/**
	 * Render the homepage search widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$rendered = false;

		$this->with_active_loop_context(
			function() use ( &$rendered ) {
				$rendered = $this->render_search_markup(
					$this->get_homepage_search_classes(),
					$this->get_homepage_search_attributes()
				);
			}
		);

		if ( $rendered ) {
			return;
		}

		$settings = $this->get_homepage_loop_settings();
		$instance_id = InstanceState::get_instance()->normalize_instance_id( 'direl-home-search-' . $this->get_id() );
		$runtime_state = LoopRenderService::get_instance()->build_runtime_state(
			$settings,
			$instance_id,
			$this->is_editor_context(),
			$this->is_editor_context() ? 1 : null
		);

		LoopRenderService::get_instance()->push_loop_context( $runtime_state );

		try {
			$rendered = $this->render_search_markup(
				$this->get_homepage_search_classes(),
				$this->get_homepage_search_attributes()
			);
		} finally {
			RenderContext::get_instance()->pop_loop_context();
		}

		if ( ! $rendered ) {
			$this->render_loop_context_placeholder(
				__( 'Homepage Search', 'directorist-elementor' ),
				__( 'Unable to render the homepage search form for the selected directory context.', 'directorist-elementor' )
			);
		}
	}

	/**
	 * Build wrapper classes.
	 *
	 * @return array<int,string>
	 */
	protected function get_homepage_search_classes(): array {
		return [
			'directorist-elementor-listings-search',
			'directorist-elementor-listings-archive-search',
			'directorist-elementor-homepage-search',
		];
	}

	/**
	 * Build wrapper attributes consumed by frontend search routing.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_homepage_search_attributes(): array {
		$bridge            = DirectoristBridge::get_instance();
		$directory_settings = $this->get_homepage_search_directory_settings();
		$directory_ids      = $directory_settings['directory_type_ids'];
		$default_id         = $directory_settings['default_directory_type_id'];
		$is_result_context  = $bridge->is_home_search_result_request() || $this->is_homepage_search_loop_context();

		return [
			'data-home-search-result-url'     => $bridge->get_home_search_result_url(),
			'data-home-search-result-context' => $is_result_context ? '1' : '0',
			'data-home-search-contract-status'=> $directory_settings['contract_status'],
			'data-directory-type-ids'         => implode( ',', $directory_ids ),
			'data-default-directory-type-id'  => $default_id > 0 ? (string) $default_id : '',
		];
	}

	/**
	 * Render search UI and omit the submit action inside the instant result template.
	 *
	 * @param array<int,string>   $classes Additional wrapper classes.
	 * @param array<string,mixed> $attributes Additional wrapper attributes.
	 * @return bool
	 */
	protected function render_search_markup( array $classes = [], array $attributes = [] ): bool {
		$is_result_context = '1' === (string) ( $attributes['data-home-search-result-context'] ?? '' );

		return $this->render_search_composition( $classes, $attributes, $is_result_context );
	}

	/**
	 * Build loop settings used by standalone search renders.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_homepage_loop_settings(): array {
		$directory_settings = $this->get_homepage_search_directory_settings();

		return [
			'query_mode'                  => 'default',
			'query_type'                  => 'regular',
			'directory_type_ids'          => $directory_settings['directory_type_ids'],
			'default_directory_type_id'   => $directory_settings['default_directory_type_id'],
			'view_type'                   => 'grid',
			'columns'                     => 3,
			'listings_per_page'           => 1,
			'order_by'                    => 'date',
			'order'                       => 'DESC',
			'pagination_type'             => 'numbered',
			'directorist_elementor_source'=> 'homepage-search',
		];
	}

	/**
	 * Get directory settings for this render.
	 *
	 * @return array{directory_type_ids:array<int,int>,default_directory_type_id:int,contract_status:string}
	 */
	protected function get_homepage_search_directory_settings(): array {
		$settings = $this->get_settings_for_display();

		if ( $this->is_homepage_search_loop_context() ) {
			$directory_ids = $this->normalize_directory_ids( $settings['directory_type_ids'] ?? [] );
			$default_id    = $this->resolve_default_directory_id( $directory_ids, absint( $settings['default_directory_type_id'] ?? 0 ) );

			return [
				'directory_type_ids'        => $directory_ids,
				'default_directory_type_id' => $default_id,
				'contract_status'           => 'inline',
			];
		}

		$contract      = DirectoristBridge::get_instance()->resolve_home_search_contract();
		$directory_ids = $this->normalize_directory_ids( $contract['directory_type_ids'] ?? [] );
		$default_id    = $this->resolve_default_directory_id( $directory_ids, absint( $contract['default_directory_type_id'] ?? 0 ) );

		return [
			'directory_type_ids'        => $directory_ids,
			'default_directory_type_id' => $default_id,
			'contract_status'           => sanitize_key( (string) ( $contract['status'] ?? 'missing_template' ) ),
		];
	}

	/**
	 * Homepage Search submits to the canonical result route.
	 *
	 * @return string
	 */
	protected function get_search_action_url(): string {
		return DirectoristBridge::get_instance()->get_home_search_result_url();
	}

	/**
	 * Standalone Homepage Search mirrors the result template composition.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_render_child_raw_elements(): array {
		if ( $this->is_homepage_search_loop_context() ) {
			return parent::get_render_child_raw_elements();
		}

		$contract = DirectoristBridge::get_instance()->resolve_home_search_contract();
		$settings = is_array( $contract['search_settings'] ?? null ) ? (array) $contract['search_settings'] : [];
		$elements = is_array( $contract['search_elements'] ?? null ) ? (array) $contract['search_elements'] : [];

		if ( empty( $settings ) && empty( $elements ) ) {
			return parent::get_render_child_raw_elements();
		}

		return $this->resolve_search_children_from_payload(
			$settings,
			$elements,
			$this->get_active_search_directory_type_id()
		);
	}

	/**
	 * Check whether this widget is rendering inside Homepage Search Loop.
	 *
	 * @return bool
	 */
	protected function is_homepage_search_loop_context(): bool {
		$loop_context = $this->get_loop_context();
		$loop_source  = (string) (
			$loop_context['query_args']['directorist_elementor_source']
			?? $loop_context['settings']['directorist_elementor_source']
			?? ''
		);

		return 'homepage-search-loop' === $loop_source;
	}

	/**
	 * Normalize selected directory IDs.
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

	/**
	 * Resolve default directory from selected IDs.
	 *
	 * @param array<int,int> $directory_ids Selected IDs.
	 * @param int            $default_id Saved default.
	 * @return int
	 */
	protected function resolve_default_directory_id( array $directory_ids, int $default_id ): int {
		if ( $default_id > 0 && ( empty( $directory_ids ) || in_array( $default_id, $directory_ids, true ) ) ) {
			return $default_id;
		}

		return ! empty( $directory_ids[0] ) ? (int) $directory_ids[0] : 0;
	}
}
