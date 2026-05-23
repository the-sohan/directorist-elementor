<?php
/**
 * Pricing plans composer widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Pricing;

use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\ElementTreeRenderService;
use DirectoristElementor\ElementorV4\Render\PricingPlanRenderService;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractDirectoristNestedWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Modules\NestedElements\Controls\Control_Nested_Repeater;
use Elementor\Repeater;

class PricingPlansWidget extends AbstractDirectoristNestedWidget {

	/**
	 * Cached raw child payloads.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	protected $render_child_raw_elements = null;

	public function get_name(): string {
		return 'directorist_pricing_plans';
	}

	public function get_title(): string {
		return __( 'Pricing Plans', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'directorist-eicon directorist-eicon--pricing';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'pricing', 'plans', 'package', 'membership' ] );
	}

	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_PRICING_PLAN;
	}

	protected function get_default_children_elements() {
		$rows = $this->get_default_plan_rows();

		if ( empty( $rows ) ) {
			$rows = [
				[
					'plan_id' => 0,
					'label'   => __( 'Pricing Plan', 'directorist-elementor' ),
				],
			];
		}

		return array_map(
			function( array $row ): array {
				return [
					'elType'   => 'container',
					'isInner'  => true,
					'settings' => [
						'_title' => (string) ( $row['label'] ?? __( 'Pricing Plan', 'directorist-elementor' ) ),
					],
					'elements' => $this->get_default_pricing_field_elements( absint( $row['plan_id'] ?? 0 ) ),
				];
			},
			$rows
		);
	}

	protected function get_default_repeater_title_setting_key() {
		return 'label';
	}

	protected function get_default_children_title() {
		return __( 'Pricing Plan', 'directorist-elementor' );
	}

	protected function get_default_children_placeholder_selector() {
		return '.directorist-elementor-pricing-plans__storage';
	}

	protected function get_default_children_container_placeholder_selector() {
		return '.directorist-elementor-pricing-plans__card-canvas';
	}

	protected function get_initial_config(): array {
		return array_merge(
			parent::get_initial_config(),
			[
				'support_improved_repeaters'          => true,
				'target_container'                    => [ '.directorist-elementor-pricing-plans__storage' ],
				'node'                                => 'div',
				'is_interlaced'                       => true,
				'directorist_default_plan_elements'   => $this->get_default_pricing_field_elements(),
				'directorist_pricing_plan_meta'       => $this->get_editor_plan_meta(),
			]
		);
	}

	protected function register_widget_controls(): void {
		$plan_options = PricingPlanRenderService::get_instance()->get_plan_options();

		$this->start_controls_section(
			'section_pricing_plans_content',
			[
				'label' => __( 'Pricing Plans', 'directorist-elementor' ),
			]
		);

		if ( ! PricingPlanRenderService::get_instance()->is_active() ) {
			$this->add_control(
				'pricing_plans_inactive_notice',
				[
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'Directorist Pricing Plans must be installed and active to render this widget.', 'directorist-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				]
			);
		} elseif ( empty( $plan_options ) ) {
			$this->add_control(
				'pricing_plans_empty_notice',
				[
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'No published pricing plans were found. Create plans before composing this widget.', 'directorist-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				]
			);
		}

		$repeater = new Repeater();

		$repeater->add_control(
			'plan_id',
			[
				'label'       => __( 'Plan', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'label_block' => true,
				'options'     => $plan_options,
			]
		);

		$repeater->add_control(
			'label',
			[
				'label'       => __( 'Canvas Label', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Pricing Plan', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->add_control(
			'plans',
			[
				'label'       => __( 'Plan Templates', 'directorist-elementor' ),
				'type'        => Control_Nested_Repeater::CONTROL_TYPE,
				'fields'      => $repeater->get_controls(),
				'default'     => $this->get_default_plan_rows(),
				'title_field' => '{{{ label || "Pricing Plan" }}}',
				'button_text' => __( 'Add Plan', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'enable_duration_tabs',
			[
				'label'        => __( 'Enable Duration Tabs', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			]
		);

		$this->add_control(
			'default_duration_key',
			[
				'label'       => __( 'Default Duration', 'directorist-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => [ '' => __( 'First Matching Duration', 'directorist-elementor' ) ] + $this->get_duration_options_from_plan_options( $plan_options ),
				'description' => __( 'Used when duration tabs are enabled.', 'directorist-elementor' ),
				'condition'   => [
					'enable_duration_tabs' => 'yes',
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
					'5' => '5',
					'6' => '6',
				],
				'selectors'      => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans' => '--direl-pricing-plans-columns: {{VALUE}};',
				],
			]
		);

		$this->add_responsive_control(
			'gap',
			[
				'label'      => __( 'Gap', 'directorist-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em', 'rem' ],
				'default'    => [
					'size' => 30,
					'unit' => 'px',
				],
				'range'      => [
					'px' => [
						'min' => 0,
						'max' => 120,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans' => '--direl-pricing-plans-gap: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		$this->register_container_style_controls();
		$this->register_grid_style_controls();
		$this->register_card_style_controls();
		$this->register_tabs_style_controls();
	}

	/**
	 * Register container style controls.
	 *
	 * @return void
	 */
	protected function register_container_style_controls(): void {
		$this->start_controls_section(
			'section_pricing_plans_container_style',
			[
				'label' => __( 'Container', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'container_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans',
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'container_shadow',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans',
			]
		);

		$this->add_responsive_control(
			'container_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'container_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Register grid style controls.
	 *
	 * @return void
	 */
	protected function register_grid_style_controls(): void {
		$this->start_controls_section(
			'section_pricing_plans_grid_style',
			[
				'label' => __( 'Plans Grid', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_responsive_control(
			'grid_justify_content',
			[
				'label'     => __( 'Justify Content', 'directorist-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => [
					'start'  => [
						'title' => __( 'Start', 'directorist-elementor' ),
						'icon'  => 'eicon-h-align-left',
					],
					'center' => [
						'title' => __( 'Center', 'directorist-elementor' ),
						'icon'  => 'eicon-h-align-center',
					],
					'end'    => [
						'title' => __( 'End', 'directorist-elementor' ),
						'icon'  => 'eicon-h-align-right',
					],
				],
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__grid' => 'justify-content: {{VALUE}};',
				],
			]
		);

		$this->add_responsive_control(
			'grid_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__grid' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Register card style controls.
	 *
	 * @return void
	 */
	protected function register_card_style_controls(): void {
		$this->start_controls_section(
			'section_pricing_plan_card_style',
			[
				'label' => __( 'Plan Card', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'card_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans__card',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans__card',
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans__card',
			]
		);

		$this->add_responsive_control(
			'card_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__card-inner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'card_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Register duration tab style controls.
	 *
	 * @return void
	 */
	protected function register_tabs_style_controls(): void {
		$this->start_controls_section(
			'section_pricing_plan_tabs_style',
			[
				'label'     => __( 'Duration Tabs', 'directorist-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => [
					'enable_duration_tabs' => 'yes',
				],
			]
		);

		$this->add_responsive_control(
			'tabs_alignment',
			[
				'label'     => __( 'Alignment', 'directorist-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'default'   => 'center',
				'options'   => [
					'flex-start' => [
						'title' => __( 'Left', 'directorist-elementor' ),
						'icon'  => 'eicon-h-align-left',
					],
					'center'     => [
						'title' => __( 'Center', 'directorist-elementor' ),
						'icon'  => 'eicon-h-align-center',
					],
					'flex-end'   => [
						'title' => __( 'Right', 'directorist-elementor' ),
						'icon'  => 'eicon-h-align-right',
					],
				],
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__tabs-wrap' => 'justify-content: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'tabs_container_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tabs',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'tabs_container_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tabs',
			]
		);

		$this->add_responsive_control(
			'tabs_container_padding',
			[
				'label'      => __( 'Container Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tabs' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_control(
			'tab_text_color',
			[
				'label'     => __( 'Tab Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tab' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'active_tab_text_color',
			[
				'label'     => __( 'Active Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tab.is-active' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'active_tab_background_color',
			[
				'label'     => __( 'Active Background Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tab.is-active' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'tabs_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tab',
			]
		);

		$this->add_responsive_control(
			'tab_padding',
			[
				'label'      => __( 'Tab Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-pricing-plans__duration-tab' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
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
	protected function render(): void {
		if ( ! PricingPlanRenderService::get_instance()->is_active() ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Pricing Plans', 'directorist-elementor' ),
						__( 'Directorist Pricing Plans must be installed and active to render this widget.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		PricingPlanRenderService::get_instance()->enqueue_assets();

		$settings      = $this->get_settings_for_display();
		$children      = array_values( $this->get_children() );
		$rows          = $this->normalize_plan_rows( $settings['plans'] ?? [] );
		$prepared_rows = $this->prepare_plan_rows( $rows );

		if ( empty( $prepared_rows ) ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Pricing Plans', 'directorist-elementor' ),
						__( 'Select one or more pricing plans to compose this widget.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$duration_options      = $this->get_duration_options_from_prepared_rows( $prepared_rows );
		$enable_duration_tabs = 'yes' === (string) ( $settings['enable_duration_tabs'] ?? '' ) && count( $duration_options ) > 1;
		$default_duration_key = sanitize_key( (string) ( $settings['default_duration_key'] ?? '' ) );

		if ( $enable_duration_tabs && ( '' === $default_duration_key || ! isset( $duration_options[ $default_duration_key ] ) ) ) {
			$duration_keys         = array_keys( $duration_options );
			$default_duration_key = (string) ( $duration_keys[0] ?? '' );
		}

		$instance_id = InstanceState::get_instance()->normalize_instance_id( 'direl-pricing-plans-' . $this->get_id() );
		$attributes  = InstanceState::get_instance()->build_widget_root_attributes(
			$instance_id,
			'pricing-plans',
			[
				'class'                     => [
					'directorist-elementor-pricing-plans',
					$enable_duration_tabs ? 'directorist-elementor-pricing-plans--tabs-enabled' : '',
				],
				'data-duration-tabs'        => $enable_duration_tabs ? 'enabled' : 'disabled',
				'data-default-duration-key' => $default_duration_key,
			]
		);

		echo '<div ' . $this->format_html_attributes( $attributes ) . '>';

		if ( $enable_duration_tabs ) {
			$this->render_duration_tabs( $duration_options, $default_duration_key );
		}

		echo '<div class="directorist-elementor-pricing-plans__grid">';

		foreach ( $prepared_rows as $index => $row ) {
			$this->render_plan_card( $children, $index, $row, $enable_duration_tabs, $default_duration_key );
		}

		echo '</div>';

		if ( $this->is_editor_context() ) {
			echo '<div class="directorist-elementor-pricing-plans__storage" aria-hidden="true"></div>';
		}

		echo '</div>';
	}

	/**
	 * Render duration tabs.
	 *
	 * @param array<string,string> $duration_options Duration options.
	 * @param string               $default_duration_key Default duration key.
	 * @return void
	 */
	protected function render_duration_tabs( array $duration_options, string $default_duration_key ): void {
		echo '<div class="directorist-elementor-pricing-plans__tabs-wrap">';
		echo '<div class="directorist-elementor-pricing-plans__duration-tabs" role="tablist">';

		foreach ( $duration_options as $duration_key => $duration_label ) {
			$is_active = $duration_key === $default_duration_key;

			printf(
				'<button type="button" class="directorist-elementor-pricing-plans__duration-tab%1$s" data-duration-key="%2$s" role="tab" aria-selected="%3$s" tabindex="%4$s">%5$s</button>',
				$is_active ? ' is-active' : '',
				esc_attr( $duration_key ),
				$is_active ? 'true' : 'false',
				$is_active ? '0' : '-1',
				esc_html( $duration_label )
			);
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Template for a newly inserted pricing plan row in the editor.
	 *
	 * @return void
	 */
	protected function content_template_single_repeater_item() {
		?>
		<#
		const planIndex = view.collection.length;
		const item = data || {};
		const planId = String( item.plan_id || '0' );
		const planLabel = item.label || '<?php echo esc_js( __( 'Pricing Plan', 'directorist-elementor' ) ); ?> ' + ( planIndex + 1 );
		const planKey = 'directorist-pricing-plan-row-' + planIndex;

		view.addRenderAttribute( planKey, {
			'class': [ 'directorist-elementor-pricing-plans__card', 'directorist-pricing', 'directorist-pricing--1' ],
			'data-plan-id': planId,
			'data-duration-key': '',
			'data-direl-plan-index': planIndex,
			'data-direl-plan-title': planLabel,
		}, null, true );
		#>
		<div {{{ view.getRenderAttributeString( planKey ) }}}>
			<div class="directorist-elementor-pricing-plans__card-inner">
				<div class="directorist-elementor-pricing-plans__card-canvas"></div>
			</div>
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
		const pricingConfig = ( view.model && view.model.config ) || {};
		const planMeta = pricingConfig.directorist_pricing_plan_meta || {};
		const rawPlans = settings.plans || [];
		const planRows = Array.isArray( rawPlans ) ? rawPlans : ( rawPlans.toJSON ? rawPlans.toJSON() : [] );
		const preparedPlans = planRows.map( function( item, index ) {
			const planId = String( item.plan_id || '0' );
			const meta = planMeta[ planId ] || {};
			const label = item.label || meta.label || '<?php echo esc_js( __( 'Pricing Plan', 'directorist-elementor' ) ); ?> ' + ( index + 1 );

			return {
				index: index,
				planId: planId,
				label: label,
				durationKey: meta.duration_key || '',
				durationLabel: meta.duration_label || label,
				recommended: !! meta.is_marked_recommended,
			};
		} ).filter( function( item ) {
			return '0' !== item.planId;
		} );
		const durationOptions = [];
		const durationKeys = {};

		preparedPlans.forEach( function( item ) {
			if ( ! item.durationKey || durationKeys[ item.durationKey ] ) {
				return;
			}

			durationKeys[ item.durationKey ] = true;
			durationOptions.push( {
				key: item.durationKey,
				label: item.durationLabel,
			} );
		} );

		const tabsEnabled = 'yes' === settings.enable_duration_tabs && durationOptions.length > 1;
		let defaultDurationKey = settings.default_duration_key || '';

		if ( tabsEnabled && ( ! defaultDurationKey || ! durationKeys[ defaultDurationKey ] ) ) {
			defaultDurationKey = durationOptions[0] ? durationOptions[0].key : '';
		}
		#>
		<div
			class="directorist-elementor-pricing-plans directorist-elementor-pricing-plans--editor<# if ( tabsEnabled ) { #> directorist-elementor-pricing-plans--tabs-enabled<# } #>"
			data-duration-tabs="{{ tabsEnabled ? 'enabled' : 'disabled' }}"
			data-default-duration-key="{{ defaultDurationKey }}"
		>
			<# if ( tabsEnabled ) { #>
				<div class="directorist-elementor-pricing-plans__tabs-wrap">
					<div class="directorist-elementor-pricing-plans__duration-tabs" role="tablist">
						<# _.each( durationOptions, function( option ) {
							const isActive = option.key === defaultDurationKey;
						#>
							<button
								type="button"
								class="directorist-elementor-pricing-plans__duration-tab<# if ( isActive ) { #> is-active<# } #>"
								data-duration-key="{{ option.key }}"
								role="tab"
								aria-selected="{{ isActive ? 'true' : 'false' }}"
								tabindex="{{ isActive ? '0' : '-1' }}"
							>{{{ option.label }}}</button>
						<# } ); #>
					</div>
				</div>
			<# } #>

			<div class="directorist-elementor-pricing-plans__grid directorist-elementor-pricing-plans__storage">
				<# if ( preparedPlans.length ) { #>
					<# _.each( preparedPlans, function( item ) {
						const isHidden = tabsEnabled && defaultDurationKey && item.durationKey !== defaultDurationKey;
						const planKey = 'directorist-pricing-plan-row-' + item.index;
						const planAttributes = {
							'class': [
								'directorist-elementor-pricing-plans__card',
								'directorist-pricing',
								'directorist-pricing--1',
								item.recommended ? 'directorist-pricing-special' : '',
								tabsEnabled && ! isHidden ? 'is-active' : '',
							],
							'data-plan-id': item.planId,
							'data-duration-key': item.durationKey,
							'data-direl-plan-index': item.index,
							'data-direl-plan-title': item.label,
						};

						if ( isHidden ) {
							planAttributes.hidden = 'hidden';
						}

						view.addRenderAttribute( planKey, planAttributes, null, true );
					#>
						<div {{{ view.getRenderAttributeString( planKey ) }}}>
							<div class="directorist-elementor-pricing-plans__card-inner">
								<div class="directorist-elementor-pricing-plans__card-canvas"></div>
							</div>
						</div>
					<# } ); #>
				<# } else { #>
					<div class="directorist-elementor-placeholder">
						<p class="directorist-elementor-placeholder__title"><?php echo esc_html__( 'Pricing Plans', 'directorist-elementor' ); ?></p>
						<p><?php echo esc_html__( 'Select one or more pricing plans to compose this widget.', 'directorist-elementor' ); ?></p>
					</div>
				<# } #>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one plan card.
	 *
	 * @param array<int,mixed>    $children Child elements.
	 * @param int                 $index Plan index.
	 * @param array<string,mixed> $row Prepared row.
	 * @param bool                $tabs_enabled Whether tabs are enabled.
	 * @param string              $default_duration_key Default duration key.
	 * @return void
	 */
	protected function render_plan_card( array $children, int $index, array $row, bool $tabs_enabled, string $default_duration_key ): void {
		$plan_id      = absint( $row['plan_id'] ?? 0 );
		$data         = is_array( $row['data'] ?? null ) ? (array) $row['data'] : [];
		$duration_key = sanitize_key( (string) ( $data['duration_key'] ?? '' ) );
		$is_hidden    = $tabs_enabled && '' !== $default_duration_key && $duration_key !== $default_duration_key;
		$classes      = [
			'directorist-elementor-pricing-plans__card',
			'directorist-pricing',
			'directorist-pricing--1',
		];

		if ( ! empty( $data['is_marked_recommended'] ) ) {
			$classes[] = 'directorist-pricing-special';
		}

		if ( $tabs_enabled && ! $is_hidden ) {
			$classes[] = 'is-active';
		}

		printf(
			'<div class="%1$s" data-plan-id="%2$d" data-duration-key="%3$s"%4$s>',
			esc_attr( implode( ' ', $classes ) ),
			$plan_id,
			esc_attr( $duration_key ),
			$is_hidden ? ' hidden' : ''
		);

		echo '<div class="directorist-elementor-pricing-plans__card-inner">';

		RenderContext::get_instance()->push_pricing_plan_context(
			$plan_id,
			$index,
			[
				'data'         => $data,
				'duration_key' => $duration_key,
			]
		);

		try {
			$rendered = $this->render_plan_child( $children, $index );

			if ( '' !== trim( $rendered ) ) {
				echo $rendered; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor child output is already rendered markup.
			} elseif ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Empty Pricing Plan', 'directorist-elementor' ),
						__( 'Add pricing plan field widgets into this plan canvas.', 'directorist-elementor' )
					)
				);
			}
		} finally {
			RenderContext::get_instance()->pop_pricing_plan_context();
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render child composition for a plan.
	 *
	 * @param array<int,mixed> $children Child elements.
	 * @param int              $index Plan index.
	 * @return string
	 */
	protected function render_plan_child( array $children, int $index ): string {
		$child = $children[ $index ] ?? null;

		if ( $this->is_editor_context() && is_object( $child ) && method_exists( $child, 'print_element' ) ) {
			ob_start();
			$child->print_element();

			return trim( (string) ob_get_clean() );
		}

		$raw_children = $this->get_render_child_raw_elements();

		if ( isset( $raw_children[ $index ] ) && is_array( $raw_children[ $index ] ) && $this->has_raw_composition_content( $raw_children[ $index ] ) ) {
			$fresh_element = ElementTreeRenderService::get_instance()->create_element_instance( $raw_children[ $index ] );

			if ( $fresh_element && method_exists( $fresh_element, 'print_element' ) ) {
				ob_start();
				$fresh_element->print_element();

				return trim( (string) ob_get_clean() );
			}
		}

		if ( is_object( $child ) && $this->has_composition_content( $child ) && method_exists( $child, 'print_element' ) ) {
			ob_start();
			$child->print_element();

			return trim( (string) ob_get_clean() );
		}

		return '';
	}

	/**
	 * Get cached raw child payloads.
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

		$raw_children = array_values( (array) ( $raw_data['elements'] ?? [] ) );
		$normalized   = [];

		foreach ( $raw_children as $raw_child ) {
			if ( is_array( $raw_child ) ) {
				$normalized[] = $raw_child;
			}
		}

		$this->render_child_raw_elements = $normalized;

		return $this->render_child_raw_elements;
	}

	/**
	 * Resolve current widget raw data from the active document.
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
	 * Recursively find raw element by id.
	 *
	 * @param array<int,array<string,mixed>> $elements Elements.
	 * @param string                         $target_id Target id.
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

			$found = $this->find_raw_element_by_id( (array) ( $element['elements'] ?? [] ), $target_id );

			if ( is_array( $found ) ) {
				return $found;
			}
		}

		return null;
	}

	/**
	 * Check raw composition content.
	 *
	 * @param array<string,mixed> $element_data Raw element.
	 * @return bool
	 */
	protected function has_raw_composition_content( array $element_data ): bool {
		if ( 'container' !== (string) ( $element_data['elType'] ?? '' ) ) {
			return true;
		}

		foreach ( (array) ( $element_data['elements'] ?? [] ) as $child ) {
			if ( is_array( $child ) && $this->has_raw_composition_content( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalize plan repeater rows.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array<int,array<string,mixed>>
	 */
	protected function normalize_plan_rows( $rows ): array {
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			$rows = $this->get_default_plan_rows();
		}

		$normalized = [];
		$seen       = [];

		foreach ( array_values( $rows ) as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$plan_id = absint( $row['plan_id'] ?? 0 );
			if ( $plan_id <= 0 || in_array( $plan_id, $seen, true ) ) {
				continue;
			}

			$label = trim( (string) ( $row['label'] ?? '' ) );
			if ( '' === $label ) {
				$label = sprintf(
					/* translators: %d: row number. */
					__( 'Plan %d', 'directorist-elementor' ),
					$index + 1
				);
			}

			$normalized[] = [
				'plan_id' => $plan_id,
				'label'   => $label,
			];
			$seen[]       = $plan_id;
		}

		return $normalized;
	}

	/**
	 * Prepare valid plan rows.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return array<int,array<string,mixed>>
	 */
	protected function prepare_plan_rows( array $rows ): array {
		$prepared = [];

		foreach ( $rows as $row ) {
			$plan_id = absint( $row['plan_id'] ?? 0 );
			$data    = PricingPlanRenderService::get_instance()->prepare( $plan_id );

			if ( ! $data ) {
				continue;
			}

			$row['data'] = $data;
			$prepared[]  = $row;
		}

		return $prepared;
	}

	/**
	 * Get default plan rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_default_plan_rows(): array {
		$options = PricingPlanRenderService::get_instance()->get_plan_options( 3 );
		$rows    = [];

		foreach ( $options as $plan_id => $label ) {
			$rows[] = [
				'plan_id' => (string) absint( $plan_id ),
				'label'   => (string) $label,
			];
		}

		return $rows;
	}

	/**
	 * Get default field widget payloads for each plan canvas.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected function get_default_pricing_field_elements( int $preview_plan_id = 0 ): array {
		return [
			$this->get_default_child_widget( 'directorist_pricing_plan_recommended_badge', __( 'Recommended Badge', 'directorist-elementor' ), $preview_plan_id ),
			$this->get_default_child_widget( 'directorist_pricing_plan_title', __( 'Plan Title', 'directorist-elementor' ), $preview_plan_id ),
			$this->get_default_child_widget( 'directorist_pricing_plan_description', __( 'Plan Description', 'directorist-elementor' ), $preview_plan_id ),
			$this->get_default_child_widget( 'directorist_pricing_plan_price', __( 'Plan Price', 'directorist-elementor' ), $preview_plan_id ),
			$this->get_default_child_widget( 'directorist_pricing_plan_features', __( 'Plan Features', 'directorist-elementor' ), $preview_plan_id ),
			$this->get_default_child_widget( 'directorist_pricing_plan_action_button', __( 'Action Button', 'directorist-elementor' ), $preview_plan_id ),
		];
	}

	/**
	 * Build default child widget payload.
	 *
	 * @param string $widget_type Widget type.
	 * @param string $title Widget title.
	 * @param int    $preview_plan_id Editor preview plan id.
	 * @return array<string,mixed>
	 */
	protected function get_default_child_widget( string $widget_type, string $title, int $preview_plan_id = 0 ): array {
		$settings = [
			'_title' => $title,
		];

		if ( $preview_plan_id > 0 ) {
			$settings['preview_plan_id'] = (string) $preview_plan_id;
		}

		return [
			'elType'          => 'widget',
			'widgetType'      => $widget_type,
			'settings'        => $settings,
			'elements'        => [],
			'editor_settings' => [
				'title' => $title,
			],
		];
	}

	/**
	 * Get editor-safe metadata for pricing plan previews.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	protected function get_editor_plan_meta(): array {
		$meta = [];

		foreach ( PricingPlanRenderService::get_instance()->get_plan_options() as $plan_id => $label ) {
			$data = PricingPlanRenderService::get_instance()->prepare( absint( $plan_id ) );

			$meta[ (string) absint( $plan_id ) ] = [
				'label'                 => (string) $label,
				'duration_key'          => $data ? sanitize_key( (string) ( $data['duration_key'] ?? '' ) ) : '',
				'duration_label'        => $data ? (string) ( $data['duration_label'] ?? '' ) : '',
				'is_marked_recommended' => $data ? ! empty( $data['is_marked_recommended'] ) : false,
			];
		}

		return $meta;
	}

	/**
	 * Get duration options from all plan options.
	 *
	 * @param array<int|string,string> $plan_options Plan options.
	 * @return array<string,string>
	 */
	protected function get_duration_options_from_plan_options( array $plan_options ): array {
		$rows = [];

		foreach ( array_keys( $plan_options ) as $plan_id ) {
			$data = PricingPlanRenderService::get_instance()->prepare( absint( $plan_id ) );

			if ( ! $data ) {
				continue;
			}

			$duration_key = sanitize_key( (string) ( $data['duration_key'] ?? '' ) );
			if ( '' !== $duration_key ) {
				$rows[ $duration_key ] = (string) ( $data['duration_label'] ?? $duration_key );
			}
		}

		return $rows;
	}

	/**
	 * Get duration options from prepared rows.
	 *
	 * @param array<int,array<string,mixed>> $prepared_rows Prepared rows.
	 * @return array<string,string>
	 */
	protected function get_duration_options_from_prepared_rows( array $prepared_rows ): array {
		$options = [];

		foreach ( $prepared_rows as $row ) {
			$data = is_array( $row['data'] ?? null ) ? (array) $row['data'] : [];
			$key  = sanitize_key( (string) ( $data['duration_key'] ?? '' ) );

			if ( '' === $key || isset( $options[ $key ] ) ) {
				continue;
			}

			$options[ $key ] = (string) ( $data['duration_label'] ?? $key );
		}

		return $options;
	}
}
