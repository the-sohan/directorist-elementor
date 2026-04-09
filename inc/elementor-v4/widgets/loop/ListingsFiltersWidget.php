<?php
/**
 * Listings filters widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use Directorist\Directorist_Listing_Search_Form;
use Directorist\Helper;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;

class ListingsFiltersWidget extends AbstractLoopUtilityWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listings_filters';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listings Filters', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-filter';
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_filters_content',
			[
				'label' => __( 'Filters', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_text',
			[
				'label'       => __( 'Filters Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Filters', 'directorist-elementor' ),
				'placeholder' => __( 'Filters', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'reset_text',
			[
				'label'       => __( 'Reset Text', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Clear All', 'directorist-elementor' ),
				'placeholder' => __( 'Clear All', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'mobile_floating',
			[
				'label'        => __( 'Mobile Floating Panel', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_filters_style_panel',
			[
				'label' => __( 'Filter Panel', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'filters_panel_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form__box',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'filters_panel_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form__box',
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'filters_panel_shadow',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form__box',
			]
		);

		$this->add_responsive_control(
			'filters_panel_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form__box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'filters_panel_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form__box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_filters_style_header',
			[
				'label' => __( 'Header', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'filters_title_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-advanced-filter__title',
			]
		);

		$this->add_control(
			'filters_title_color',
			[
				'label'     => __( 'Title Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-advanced-filter__title' => 'color: {{VALUE}};',
				],
			]
		);

		$this->start_controls_tabs( 'tabs_filters_reset_states' );

		$this->start_controls_tab(
			'tab_filters_reset_normal',
			[
				'label' => __( 'Reset', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_reset_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_reset_background',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_filters_reset_hover',
			[
				'label' => __( 'Reset Hover', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_reset_hover_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax:focus' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_reset_hover_background',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax:hover' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax:focus' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'filters_reset_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-btn-reset-ajax',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_filters_style_fields',
			[
				'label' => __( 'Fields', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'filters_labels_color',
			[
				'label'     => __( 'Label Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__label' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-basic-dropdown-label' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'filters_fields_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input, {{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element, {{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection__rendered',
			]
		);

		$this->start_controls_tabs( 'tabs_filters_field_states' );

		$this->start_controls_tab(
			'tab_filters_field_normal',
			[
				'label' => __( 'Normal', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_field_text_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection__rendered' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_field_background_color',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection--single' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection--multiple' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-basic-dropdown' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_field_border_color',
			[
				'label'     => __( 'Border Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection--single' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection--multiple' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-basic-dropdown' => 'border-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_filters_field_focus',
			[
				'label' => __( 'Focus', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_field_focus_border_color',
			[
				'label'     => __( 'Border Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input:focus' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element:focus' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default.select2-container--open .select2-selection--single' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default.select2-container--open .select2-selection--multiple' => 'border-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_field_focus_background_color',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input:focus' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element:focus' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default.select2-container--open .select2-selection--single' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default.select2-container--open .select2-selection--multiple' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'filters_field_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-field__input' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-form-element' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection--single' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .select2-container--default .select2-selection--multiple' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-basic-dropdown' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_filters_style_button',
			[
				'label' => __( 'Action Button', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'filters_button_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn, {{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search',
			]
		);

		$this->start_controls_tabs( 'tabs_filters_button_states' );

		$this->start_controls_tab(
			'tab_filters_button_normal',
			[
				'label' => __( 'Normal', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_button_text_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_button_background_color',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_button_border_color',
			[
				'label'     => __( 'Border Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search' => 'border-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_filters_button_hover',
			[
				'label' => __( 'Hover', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'filters_button_hover_text_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn:focus' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search:focus' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_button_hover_background_color',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn:hover' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn:focus' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search:hover' => 'background-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search:focus' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'filters_button_hover_border_color',
			[
				'label'     => __( 'Border Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn:hover' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn:focus' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search:hover' => 'border-color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search:focus' => 'border-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'filters_button_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'filters_button_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__submit .directorist-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					'{{WRAPPER}} .directorist-elementor-listings-filters .directorist-search-form-action__modal__btn-search' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the filters widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings   = $this->get_settings_for_display();
		$rendered   = false;

		$this->with_active_loop_context(
			function() use ( $settings, &$rendered ) {
				$controller = $this->get_cloned_loop_controller();

				if (
					! $controller ||
					! class_exists( Directorist_Listing_Search_Form::class ) ||
					! class_exists( Helper::class )
				) {
					return;
				}

				$controller->options['sidebar_filter_text'] = '' !== trim( (string) ( $settings['filters_text'] ?? '' ) )
					? (string) $settings['filters_text']
					: (string) ( $controller->options['sidebar_filter_text'] ?? __( 'Filters', 'directorist-elementor' ) );

				$search_field_atts = array_filter(
					(array) ( $controller->atts ?? [] ),
					static function( $key ) {
						return 0 === strpos( (string) $key, 'filter_' );
					},
					ARRAY_FILTER_USE_KEY
				);
				$search_form       = new Directorist_Listing_Search_Form( 'search_result', (int) $controller->current_listing_type, $search_field_atts );

				if ( '' !== trim( (string) ( $settings['reset_text'] ?? '' ) ) ) {
					$search_form->options['reset_sidebar_filters_text'] = (string) $settings['reset_text'];
				}

				$classes = [
					'directorist-elementor-listings-filters',
					'directorist-elementor-listings-archive-filters',
					'listing-with-sidebar__sidebar',
				];

				if ( 'yes' === (string) ( $settings['mobile_floating'] ?? '' ) ) {
					$classes[] = 'directorist-gbi-filters-mobile-floating';
				}

				$attributes = $this->build_loop_utility_attributes( $classes );

				echo '<div ' . $this->format_html_attributes( $attributes ) . '>';

				if ( 'yes' === (string) ( $settings['mobile_floating'] ?? '' ) ) {
					printf(
						'<button type="button" class="directorist-gbi-filters-mobile-overlay" aria-label="%s"></button>',
						esc_attr__( 'Close filters', 'directorist-elementor' )
					);
				}

				Helper::get_template(
					'archive/advance-search-form',
					[
						'listings'   => $controller,
						'searchform' => $search_form,
					]
				);

				echo '</div>';

				$rendered = true;
			}
		);

		if ( ! $rendered ) {
			$this->render_loop_context_placeholder(
				__( 'Listings Filters', 'directorist-elementor' ),
				__( 'Place this widget inside Listings Loop to render the active directory filter panel.', 'directorist-elementor' )
			);
		}
	}
}
