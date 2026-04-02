<?php
/**
 * Listing card location widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\FieldsPreset;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractLoopAwareWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

class ListingCardLocationWidget extends AbstractLoopAwareWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listing_card_location';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listing Location', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-pin';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'location', 'card', 'preset' ] );
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_location_content',
			[
				'label' => __( 'Location', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'show_label',
			[
				'label'        => __( 'Show Label', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			]
		);

		$this->add_control(
			'label_text',
			[
				'label'     => __( 'Label Text', 'directorist-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Location:', 'directorist-elementor' ),
				'condition' => [
					'show_label' => 'yes',
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_location_style',
			[
				'label' => __( 'Location', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'label_color',
			[
				'label'     => __( 'Label Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listing-card-location__label' => 'color: {{VALUE}};',
				],
				'condition' => [
					'show_label' => 'yes',
				],
			]
		);

		$this->add_control(
			'value_color',
			[
				'label'     => __( 'Value Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listing-card-location__value' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'location_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-listing-card-location',
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the location field.
	 *
	 * @return void
	 */
	protected function render(): void {
		$listing_id = $this->get_current_listing_id();

		if ( $listing_id <= 0 ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Listing Location', 'directorist-elementor' ),
						__( 'Place this widget inside a Directorist listing card template to render the first listing location.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$location = DirectoristBridge::get_instance()->get_listing_location_label( $listing_id );

		if ( '' === $location ) {
			return;
		}

		$settings   = $this->get_settings_for_display();
		$show_label = 'yes' === ( $settings['show_label'] ?? '' );
		$label_text = sanitize_text_field( (string) ( $settings['label_text'] ?? __( 'Location:', 'directorist-elementor' ) ) );

		echo '<div class="directorist-elementor-listing-card-location">';

		if ( $show_label && '' !== $label_text ) {
			printf(
				'<span class="directorist-elementor-listing-card-location__label">%s</span> ',
				esc_html( $label_text )
			);
		}

		printf(
			'<span class="directorist-elementor-listing-card-location__value">%s</span>',
			esc_html( $location )
		);

		echo '</div>';
	}
}
