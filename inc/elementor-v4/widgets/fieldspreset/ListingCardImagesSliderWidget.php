<?php
/**
 * Listing card image slider widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\FieldsPreset;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractMediaFieldWidget;
use Elementor\Controls_Manager;

class ListingCardImagesSliderWidget extends AbstractMediaFieldWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listing_card_images_slider';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listing Images Slider', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-slides';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'slider', 'gallery', 'image' ] );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_images_slider_content',
			[
				'label' => __( 'Images Slider', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'image_quality',
			[
				'label'   => __( 'Image Quality', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'default',
				'options' => [
					'default'   => __( 'Default', 'directorist-elementor' ),
					'thumbnail' => __( 'Thumbnail', 'directorist-elementor' ),
					'medium'    => __( 'Medium', 'directorist-elementor' ),
					'large'     => __( 'Large', 'directorist-elementor' ),
					'full'      => __( 'Full', 'directorist-elementor' ),
				],
			]
		);

		$this->add_control(
			'preview_image_first',
			[
				'label'        => __( 'Show Preview Image First', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->add_control(
			'autoplay',
			[
				'label'        => __( 'Autoplay', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			]
		);

		$this->add_control(
			'transition_speed',
			[
				'label'   => __( 'Transition Speed (ms)', 'directorist-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 500,
				'min'     => 100,
				'step'    => 50,
			]
		);

		$this->add_control(
			'show_navigation',
			[
				'label'        => __( 'Show Navigation', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->add_control(
			'show_pagination',
			[
				'label'        => __( 'Show Pagination', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_images_slider_style',
			[
				'label' => __( 'Images Slider', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_responsive_control(
			'slider_height',
			[
				'label'      => __( 'Height', 'directorist-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => [ 'px', '%', 'vh' ],
				'range'      => [
					'px' => [
						'min' => 80,
						'max' => 900,
					],
				],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listing-card-images-slider__image' => 'height: {{SIZE}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'slider_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-listing-card-images-slider__image' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_control(
			'slider_object_fit',
			[
				'label'     => __( 'Object Fit', 'directorist-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => [
					'cover'   => __( 'Cover', 'directorist-elementor' ),
					'contain' => __( 'Contain', 'directorist-elementor' ),
					'fill'    => __( 'Fill', 'directorist-elementor' ),
				],
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-listing-card-images-slider__image' => 'object-fit: {{VALUE}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the slider field.
	 *
	 * @return void
	 */
	protected function render(): void {
		$listing_id = $this->get_current_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_preset_context_placeholder(
				__( 'Place this widget inside a Directorist listing card template or single listing template to render listing images.', 'directorist-elementor' )
			);

			return;
		}

		$settings            = $this->get_settings_for_display();
		$image_quality_raw   = (string) ( $settings['image_quality'] ?? 'default' );
		$image_quality       = 'default' === $image_quality_raw ? 'default' : $this->sanitize_image_size( $image_quality_raw );
		$preview_image_first = 'yes' === ( $settings['preview_image_first'] ?? 'yes' );
		$autoplay            = 'yes' === ( $settings['autoplay'] ?? '' );
		$transition_speed    = max( 100, absint( $settings['transition_speed'] ?? 500 ) );
		$show_navigation     = 'yes' === ( $settings['show_navigation'] ?? 'yes' );
		$show_pagination     = 'yes' === ( $settings['show_pagination'] ?? 'yes' );
		$slides              = DirectoristBridge::get_instance()->get_listing_slider_slides( $listing_id, $image_quality, $preview_image_first );

		if ( empty( $slides ) ) {
			$this->render_preset_context_placeholder(
				__( 'The selected listing does not have preview or gallery images.', 'directorist-elementor' )
			);

			return;
		}

		if ( wp_style_is( 'directorist-swiper-style', 'registered' ) ) {
			wp_enqueue_style( 'directorist-swiper-style' );
		}

		if ( wp_script_is( 'directorist-swiper', 'registered' ) ) {
			wp_enqueue_script( 'directorist-swiper' );
		}

		if ( wp_script_is( 'directorist-listing-slider', 'registered' ) ) {
			wp_enqueue_script( 'directorist-listing-slider' );
		}

		$listing_permalink = DirectoristBridge::get_instance()->get_listing_permalink( $listing_id );
		$listing_title     = DirectoristBridge::get_instance()->get_listing_title( $listing_id );
		$has_listing_link  = '' !== trim( $listing_permalink );
		$should_render_swiper = count( $slides ) > 1;
		$previous_icon     = function_exists( 'directorist_icon' ) ? directorist_icon( 'las la-angle-left', false ) : '&lsaquo;';
		$next_icon         = function_exists( 'directorist_icon' ) ? directorist_icon( 'las la-angle-right', false ) : '&rsaquo;';

		echo '<div class="directorist-elementor-listing-card-images-slider">';

		if ( $should_render_swiper ) {
			printf(
				'<div class="directorist-swiper directorist-swiper-listing directorist-elementor-listing-card-images-slider__swiper" data-sw-items="1" data-sw-margin="2" data-sw-loop="true" data-sw-perslide="1" data-sw-speed="%1$s" data-sw-autoplay="%2$s" data-sw-responsive="%3$s">',
				esc_attr( (string) $transition_speed ),
				esc_attr( $autoplay ? 'true' : 'false' ),
				esc_attr( wp_json_encode( (object) [] ) )
			);

			echo '<div class="swiper-wrapper">';

			foreach ( $slides as $slide ) {
				echo '<div class="swiper-slide directorist-elementor-listing-card-images-slider__slide">';

				if ( $has_listing_link ) {
					printf(
						'<a class="directorist-elementor-listing-card-images-slider__slide-link" href="%s" aria-label="%s">',
						esc_url( $listing_permalink ),
						esc_attr( $listing_title )
					);
				}

				printf(
					'<img class="directorist-elementor-listing-card-images-slider__image" src="%1$s" alt="%2$s" loading="lazy" />',
					esc_url( $slide['src'] ),
					esc_attr( $slide['alt'] )
				);

				if ( $has_listing_link ) {
					echo '</a>';
				}

				echo '</div>';
			}

			echo '</div>';

			if ( $show_navigation ) {
				echo '<div class="directorist-swiper__navigation">';
				echo '<div class="directorist-swiper__nav directorist-swiper__nav--prev directorist-swiper__nav--prev-listing">' . $previous_icon . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<div class="directorist-swiper__nav directorist-swiper__nav--next directorist-swiper__nav--next-listing">' . $next_icon . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</div>';
			}

			if ( $show_pagination ) {
				echo '<div class="directorist-swiper__pagination directorist-swiper__pagination--listing directorist-elementor-listing-card-images-slider__pagination"></div>';
			}

			echo '</div>';
		} else {
			$slide = $slides[0];

			echo '<div class="directorist-elementor-listing-card-images-slider__single">';

			if ( $has_listing_link ) {
				printf(
					'<a class="directorist-elementor-listing-card-images-slider__single-link" href="%s" aria-label="%s">',
					esc_url( $listing_permalink ),
					esc_attr( $listing_title )
				);
			}

			printf(
				'<img class="directorist-elementor-listing-card-images-slider__image" src="%1$s" alt="%2$s" loading="lazy" />',
				esc_url( $slide['src'] ),
				esc_attr( $slide['alt'] )
			);

			if ( $has_listing_link ) {
				echo '</a>';
			}

			echo '</div>';
		}

		echo '</div>';
	}
}
