<?php
/**
 * Listing card rating widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\FieldsPreset;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractPresetFieldWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

class ListingCardRatingWidget extends AbstractPresetFieldWidget {

	public function get_name(): string {
		return 'directorist_listing_card_rating';
	}

	public function get_title(): string {
		return __( 'Listing Rating', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-rating';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'rating', 'review', 'stars' ] );
	}

	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_rating_content',
			[
				'label' => __( 'Rating', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'show_review_count',
			[
				'label'        => __( 'Show Review Count', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_rating_style',
			[
				'label' => __( 'Rating', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'star_color',
			[
				'label'     => __( 'Star Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listing-card-rating__stars' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'value_color',
			[
				'label'     => __( 'Value Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listing-card-rating__value' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-listing-card-rating__count' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'rating_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-listing-card-rating',
			]
		);

		$this->add_responsive_control(
			'rating_gap',
			[
				'label'      => __( 'Gap', 'directorist-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listing-card-rating' => 'gap: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$listing_id = $this->get_current_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_preset_context_placeholder(
				__( 'Place this widget inside a Directorist listing card template to render the listing rating.', 'directorist-elementor' )
			);
			return;
		}

		$bridge       = DirectoristBridge::get_instance();
		$rating_value = $bridge->get_listing_rating_value( $listing_id );
		$review_count = $bridge->get_listing_review_count( $listing_id );

		if ( $rating_value <= 0 ) {
			return;
		}

		$settings = $this->get_settings_for_display();

		echo '<div class="directorist-elementor-listing-card-rating">';
		echo '<span class="directorist-elementor-listing-card-rating__stars" aria-hidden="true">★★★★★</span>';
		printf(
			'<span class="directorist-elementor-listing-card-rating__value">%s</span>',
			esc_html( number_format_i18n( $rating_value, 1 ) )
		);

		if ( 'yes' === ( $settings['show_review_count'] ?? 'yes' ) && $review_count > 0 ) {
			printf(
				'<span class="directorist-elementor-listing-card-rating__count">(%s)</span>',
				esc_html( number_format_i18n( $review_count ) )
			);
		}

		echo '</div>';
	}
}
