<?php
/**
 * Search directory types widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Search;

use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Widgets\Loop\AbstractLoopUtilityWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

class SearchDirectoryTypesWidget extends AbstractLoopUtilityWidget {

	public function get_name(): string {
		return 'directorist_search_directory_types';
	}

	public function get_title(): string {
		return __( 'Search Directory Types', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-site-search';
	}

	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_ARCHIVE;
	}

	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_directory_types_style',
			[
				'label' => __( 'Directory Types', 'directorist-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			]
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			[
				'name'     => 'directory_type_typography',
				'selector' => '{{WRAPPER}} .directorist-type-nav__link',
			]
		);

		$this->add_control(
			'directory_type_color',
			[
				'label'     => __( 'Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-type-nav__link' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'directory_type_active_color',
			[
				'label'     => __( 'Active Color', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-type-nav__list__current .directorist-type-nav__link' => 'color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'directory_type_background',
			[
				'label'     => __( 'Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-type-nav__link' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_control(
			'directory_type_active_background',
			[
				'label'     => __( 'Active Background', 'directorist-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => [
					'{{WRAPPER}} .directorist-type-nav__list__current .directorist-type-nav__link' => 'background-color: {{VALUE}};',
				],
			]
		);

		$this->add_responsive_control(
			'directory_type_padding',
			[
				'label'      => __( 'Padding', 'directorist-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => [ 'px', 'em', 'rem' ],
				'selectors'  => [
					'{{WRAPPER}} .directorist-type-nav__link' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				],
			]
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$rendered = false;

		$this->with_active_loop_context(
			function() use ( &$rendered ) {
				$controller = $this->get_cloned_loop_controller();

				if ( ! is_object( $controller ) || ! method_exists( $controller, 'directory_type_nav_template' ) ) {
					return;
				}

				$editor_attributes = $this->is_editor_context()
					? [ 'data-direl-editor-inert' => '1' ]
					: [];

				$attributes = $this->build_loop_utility_attributes(
					[
						'directorist-elementor-search-directory-types',
						'directorist-elementor-listings-search__nav',
						'directorist-elementor-listings-search-nav',
						'directorist-elementor-listings-archive-search-nav',
					],
					$editor_attributes
				);

				echo '<div ' . $this->format_html_attributes( $attributes ) . '>';
				$controller->directory_type_nav_template();
				echo '</div>';

				$rendered = true;
			}
		);

		if ( ! $rendered ) {
			$this->render_loop_context_placeholder(
				__( 'Search Directory Types', 'directorist-elementor' ),
				__( 'Place this widget directly inside a Directorist listings loop to render directory type tabs.', 'directorist-elementor' )
			);
		}
	}
}
