<?php
/**
 * Social/share extension widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Extensions;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractExtensionWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;

class SocialFieldsWidget extends AbstractExtensionWidget {

	/**
	 * Social fields belong with single-listing widgets.
	 *
	 * @return string
	 */
	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_OTHERS;
	}

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_social_fields';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Social Fields', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-share-arrow';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'social', 'share', 'extension' ] );
	}

	/**
	 * Get required extension slug.
	 *
	 * @return string
	 */
	protected function get_extension_slug(): string {
		return 'social';
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();

		$this->start_controls_section(
			'section_social_content',
			[
				'label' => __( 'Content', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'section_title',
			[
				'label'       => __( 'Section Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Social Info', 'directorist-elementor' ),
				'placeholder' => __( 'Social Info', 'directorist-elementor' ),
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_social_style_container',
			[
				'label' => __( 'Container', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'social_container_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'social_container_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social',
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'social_container_box_shadow',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social',
			]
		);

		$this->add_responsive_control(
			'social_container_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-extension--social' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'social_container_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-extension--social' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_social_style_header',
			[
				'label' => __( 'Header', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'social_header_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__header',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'social_header_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__header',
			]
		);

		$this->add_responsive_control(
			'social_header_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__header' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'social_header_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__header' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_social_style_title',
			[
				'label' => __( 'Title', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_control(
			'social_title_color',
			[
				'label'     => __( 'Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__title' => 'color: {{VALUE}};',
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__title *' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'social_title_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__title',
			]
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_social_style_content',
			[
				'label' => __( 'Content', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			[
				'name'     => 'social_content_background',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content',
			]
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			[
				'name'     => 'social_content_border',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content',
			]
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			[
				'name'     => 'social_content_box_shadow',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content',
			]
		);

		$this->add_control(
			'social_content_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'social_content_typography',
				'selector' => '{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content',
			]
		);

		$this->add_responsive_control(
			'social_content_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'social_content_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-elementor-extension--social .directorist-elementor-extension__content' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();

		$action_selector = implode(
			', ',
			[
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-single-listing-action.directorist-social-share',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-links a',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-share-links .directorist-social-links__item a',
			]
		);

		$action_hover_selector = implode(
			', ',
			[
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-single-listing-action.directorist-social-share:hover',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-single-listing-action.directorist-social-share:focus',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-links a:hover',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-links a:focus',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-share-links .directorist-social-links__item a:hover',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-share-links .directorist-social-links__item a:focus',
			]
		);

		$action_icon_selector = implode(
			', ',
			[
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-single-listing-action.directorist-social-share svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-links a svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-share-links .directorist-social-links__item a svg',
			]
		);

		$action_hover_icon_selector = implode(
			', ',
			[
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-single-listing-action.directorist-social-share:hover svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-single-listing-action.directorist-social-share:focus svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-links a:hover svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-links a:focus svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-share-links .directorist-social-links__item a:hover svg',
				'{{WRAPPER}} .directorist-elementor-extension--social .directorist-social-share-links .directorist-social-links__item a:focus svg',
			]
		);

		$this->start_controls_section(
			'section_social_style_action',
			[
				'label' => __( 'Action / Button', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'social_action_typography',
				'selector' => $action_selector,
			]
		);

		$this->start_controls_tabs( 'tabs_social_action_states' );

		$this->start_controls_tab(
			'tab_social_action_normal',
			[
				'label' => __( 'Normal', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'social_action_text_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					$action_selector      => 'color: {{VALUE}};',
					$action_icon_selector => 'fill: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'social_action_background_color',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					$action_selector => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'social_action_border_color',
			[
				'label'     => __( 'Border Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					$action_selector => 'border-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'tab_social_action_hover',
			[
				'label' => __( 'Hover', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'social_action_hover_text_color',
			[
				'label'     => __( 'Text Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					$action_hover_selector      => 'color: {{VALUE}};',
					$action_hover_icon_selector => 'fill: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'social_action_hover_background_color',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					$action_hover_selector => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'social_action_hover_border_color',
			[
				'label'     => __( 'Border Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					$action_hover_selector => 'border-color: {{VALUE}};',
				],
			]
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'social_action_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					$action_selector => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->add_responsive_control(
			'social_action_border_radius',
			[
				'label'      => __( 'Border Radius', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', '%' ],
				'selectors'  => [
					$action_selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render social fields only for the active single listing context.
	 *
	 * @return void
	 */
	protected function render(): void {
		if ( ! $this->is_supported_single_listing_context() ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'Social Fields is available only in single listing templates and cannot be rendered inside listing card or related listing compositions.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		parent::render();
	}

	/**
	 * Check whether the widget is rendering the active single listing document.
	 *
	 * @return bool
	 */
	protected function is_supported_single_listing_context(): bool {
		$fallback_listing_id = $this->resolve_single_listing_fallback_id();
		$context_listing_id  = absint( $this->get_listing_context()['listing_id'] ?? 0 );

		if ( $fallback_listing_id > 0 ) {
			return $context_listing_id <= 0 || $context_listing_id === $fallback_listing_id;
		}

		return empty( $this->get_loop_context() ) && $context_listing_id <= 0;
	}

	/**
	 * Render active extension output.
	 *
	 * @param int $listing_id Listing id.
	 * @return void
	 */
	protected function render_extension_widget( int $listing_id ): void {
		$share_allowed       = DirectoristBridge::get_instance()->is_preset_widget_allowed( $listing_id, 'share' );
		$social_info_allowed = DirectoristBridge::get_instance()->is_preset_widget_allowed( $listing_id, 'social_info' );

		if ( ! $share_allowed && ! $social_info_allowed ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'The current directory schema does not expose share or social info for this listing.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$content = '';

		if ( $share_allowed ) {
			$content = DirectoristBridge::get_instance()->render_single_listing_field(
				$listing_id,
				[
					'widget_group' => 'other_widgets',
					'widget_name'  => 'share',
				]
			);
		}

		if ( '' === $content && $social_info_allowed ) {
			$content = DirectoristBridge::get_instance()->render_single_listing_field(
				$listing_id,
				[
					'widget_group' => 'other_widgets',
					'widget_name'  => 'social_info',
				]
			);
		}

		if ( '' === $content ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'No social content was found for the current preview listing.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$section_title = sanitize_text_field( (string) ( $this->get_settings_for_display()['section_title'] ?? '' ) );

		echo '<div class="directorist-elementor-extension directorist-elementor-extension--social">';

		if ( '' !== $section_title ) {
			printf(
				'<header class="directorist-elementor-extension__header"><h3 class="directorist-elementor-extension__title">%s</h3></header>',
				esc_html( $section_title )
			);
		}

		echo '<div class="directorist-elementor-extension__content">';
		echo wp_kses_post( $content );
		echo '</div>';
		echo '</div>';
	}
}
