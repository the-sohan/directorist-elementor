<?php
/**
 * Base widget for extension-driven single listing field templates.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;

abstract class AbstractSingleExtensionFieldTemplateWidget extends AbstractExtensionWidget {

	/**
	 * Field-based extension widgets follow Gutenberg's preset-field grouping.
	 *
	 * @return string
	 */
	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_PRESET;
	}

	/**
	 * Get the Directorist field widget name.
	 *
	 * @return string
	 */
	abstract protected function get_field_widget_name(): string;

	/**
	 * Get the optional asset/template key.
	 *
	 * @return string
	 */
	protected function get_field_template_key(): string {
		return '';
	}

	/**
	 * Get a selector for the field wrapper.
	 *
	 * @return string
	 */
	protected function get_field_wrapper_selector(): string {
		return '.directorist-info-item';
	}

	/**
	 * Get a selector for the field title.
	 *
	 * @return string
	 */
	protected function get_field_title_selector(): string {
		return '';
	}

	/**
	 * Get a selector for the field body.
	 *
	 * @return string
	 */
	protected function get_field_body_selector(): string {
		return '.directorist-info-item__value';
	}

	/**
	 * Get a selector for the field icon.
	 *
	 * @return string
	 */
	protected function get_field_icon_selector(): string {
		return '.directorist-info-item__label-icon';
	}

	/**
	 * Register any widget-specific content controls.
	 *
	 * @return void
	 */
	protected function register_extension_field_controls(): void {
	}

	/**
	 * Build the field data passed into Directorist field templates.
	 *
	 * @param int                  $listing_id Listing id.
	 * @param array<string,mixed>  $settings Widget settings.
	 * @return array<string,mixed>
	 */
	protected function build_field_data( int $listing_id, array $settings ): array {
		return [
			'widget_group' => 'other_widgets',
			'widget_name'  => $this->get_field_widget_name(),
		];
	}

	/**
	 * Get the placeholder message shown in editor context.
	 *
	 * @return string
	 */
	protected function get_field_placeholder_message(): string {
		return sprintf(
			/* translators: %s: Widget title. */
			__( '%s is unavailable for the current preview listing.', 'directorist-elementor' ),
			$this->get_title()
		);
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->register_extension_field_controls();
		$this->register_extension_field_style_controls();
	}

	/**
	 * Register shared field style controls.
	 *
	 * @return void
	 */
	protected function register_extension_field_style_controls(): void {
		$wrapper_selector = $this->get_field_wrapper_selector();
		$title_selector   = $this->get_field_title_selector();
		$body_selector    = $this->get_field_body_selector();
		$icon_selector    = $this->get_field_icon_selector();

		$this->start_controls_section(
			'section_extension_field_style',
			[
				'label' => __( 'Style', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		if ( '' !== $wrapper_selector ) {
			$this->add_group_control(
				Group_Control_Background::get_type(),
				[
					'name'     => 'field_background',
					'selector' => '{{WRAPPER}} ' . $wrapper_selector,
				]
			);

			$this->add_group_control(
				Group_Control_Border::get_type(),
				[
					'name'     => 'field_border',
					'selector' => '{{WRAPPER}} ' . $wrapper_selector,
				]
			);

			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				[
					'name'     => 'field_shadow',
					'selector' => '{{WRAPPER}} ' . $wrapper_selector,
				]
			);

			$this->add_responsive_control(
				'field_padding',
				[
					'label'      => __( 'Padding', 'directorist-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => [ 'px', '%', 'em', 'rem' ],
					'selectors'  => [
						'{{WRAPPER}} ' . $wrapper_selector => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
				]
			);

			$this->add_responsive_control(
				'field_border_radius',
				[
					'label'      => __( 'Border Radius', 'directorist-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => [ 'px', '%' ],
					'selectors'  => [
						'{{WRAPPER}} ' . $wrapper_selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
					],
				]
			);
		}

		if ( '' !== $title_selector ) {
			$this->add_control(
				'field_title_color',
				[
					'label'     => __( 'Title Color', 'directorist-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} ' . $title_selector => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				[
					'name'     => 'field_title_typography',
					'selector' => '{{WRAPPER}} ' . $title_selector,
				]
			);
		}

		if ( '' !== $body_selector ) {
			$this->add_control(
				'field_text_color',
				[
					'label'     => __( 'Text Color', 'directorist-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} ' . $body_selector => 'color: {{VALUE}};',
					],
				]
			);

			$this->add_group_control(
				Group_Control_Typography::get_type(),
				[
					'name'     => 'field_text_typography',
					'selector' => '{{WRAPPER}} ' . $body_selector,
				]
			);
		}

		if ( '' !== $icon_selector ) {
			$this->add_control(
				'field_icon_color',
				[
					'label'     => __( 'Icon Color', 'directorist-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => [
						'{{WRAPPER}} ' . $icon_selector => 'color: {{VALUE}};',
						'{{WRAPPER}} ' . $icon_selector . ' svg' => 'fill: {{VALUE}};',
						'{{WRAPPER}} ' . $icon_selector . ' .directorist-icon-mask::after' => 'background-color: {{VALUE}};',
					],
				]
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Render the field template.
	 *
	 * @param int $listing_id Listing id.
	 * @return void
	 */
	protected function render_extension_widget( int $listing_id ): void {
		$bridge       = DirectoristBridge::get_instance();
		$template_key = $this->get_field_template_key();

		if ( '' !== $template_key ) {
			$bridge->ensure_single_listing_assets( $template_key );
		}

		$settings  = $this->get_settings_for_display();
		$field_data = $this->build_field_data( $listing_id, $settings );
		$output    = $bridge->render_single_listing_field( $listing_id, $field_data );

		if ( '' === $output ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						$this->get_field_placeholder_message()
					)
				);
			}

			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted Directorist template output.
		echo $output;
	}
}
