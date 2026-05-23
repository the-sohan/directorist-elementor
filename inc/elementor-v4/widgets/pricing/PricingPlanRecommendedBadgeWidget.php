<?php
/**
 * Pricing plan recommended badge widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Pricing;

use Elementor\Controls_Manager;

class PricingPlanRecommendedBadgeWidget extends AbstractPricingPlanFieldWidget {

	public function get_name(): string {
		return 'directorist_pricing_plan_recommended_badge';
	}

	public function get_title(): string {
		return __( 'Plan Recommended Badge', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-favorite';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'pricing', 'plan', 'recommended', 'badge' ] );
	}

	protected function get_pricing_plan_field_key(): string {
		return 'recommended-badge';
	}

	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_pricing_plan_recommended_badge',
			[
				'label' => __( 'Recommended Badge', 'directorist-elementor' ),
			]
		);

		$this->register_preview_plan_control();

		$this->add_control(
			'label',
			[
				'label'       => __( 'Label', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Recommended', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->end_controls_section();

		$this->register_box_style_controls(
			'section_pricing_plan_recommended_badge_style',
			__( 'Recommended Badge', 'directorist-elementor' ),
			'{{WRAPPER}} .directorist-elementor-pricing-plan-recommended-badge'
		);
	}
}
