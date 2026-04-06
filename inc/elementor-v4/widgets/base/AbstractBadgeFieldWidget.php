<?php
/**
 * Base preset widget for listing badge fields.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;

abstract class AbstractBadgeFieldWidget extends AbstractPresetFieldWidget {

	/**
	 * Register shared badge style controls.
	 *
	 * @param string $section_id Elementor section id.
	 * @param string $label Section label.
	 * @param string $badge_selector Badge selector.
	 * @return void
	 */
	protected function register_badge_style_controls( string $section_id, string $label, string $badge_selector ): void {
		$this->start_controls_section(
			$section_id,
			[
				'label' => $label,
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'badge_text_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} ' . $badge_selector => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'badge_background_color',
			[
				'label'     => __( 'Background Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} ' . $badge_selector => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'badge_typography',
				'selector' => '{{WRAPPER}} ' . $badge_selector,
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'badge_border',
				'selector' => '{{WRAPPER}} ' . $badge_selector,
			]
		);

		$this->add_responsive_control(
			'badge_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} ' . $badge_selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'badge_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} ' . $badge_selector => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render a simple badge wrapper.
	 *
	 * @param string $text Badge text.
	 * @param string $wrapper_class Wrapper class.
	 * @param string $badge_class Badge class.
	 * @return void
	 */
	protected function render_badge_markup( string $text, string $wrapper_class, string $badge_class ): void {
		if ( '' === trim( $text ) ) {
			return;
		}

		printf(
			'<div class="%1$s"><span class="%2$s">%3$s</span></div>',
			esc_attr( 'directorist-elementor-listing-card-badge ' . $wrapper_class ),
			esc_attr( $badge_class ),
			esc_html( $text )
		);
	}
}
