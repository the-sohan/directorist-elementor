<?php
/**
 * Listings pagination widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

use Elementor\Controls_Manager;

class ListingsPaginationWidget extends AbstractLoopUtilityWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listings_pagination';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listings Pagination', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-pagination';
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'section_pagination_content',
			[
				'label' => __( 'Pagination', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'infinite_button_text',
			[
				'label'       => __( 'Load More Text', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Load More', 'directorist-elementor' ),
				'placeholder' => __( 'Load More', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'infinite_loading_text',
			[
				'label'       => __( 'Loading Text', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Loading more...', 'directorist-elementor' ),
				'placeholder' => __( 'Loading more...', 'directorist-elementor' ),
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render the pagination widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings         = $this->get_settings_for_display();
		$rendered         = false;
		$had_loop_context = $this->with_active_loop_context(
			function() use ( $settings, &$rendered ) {
				$controller      = $this->get_cloned_loop_controller();
				$loop_context    = $this->get_loop_context();
				$is_editor       = $this->is_editor_context();
				$pagination_type = $this->get_loop_pagination_type();
				$current_page    = max( 1, absint( $loop_context['current_page'] ?? 1 ) );
				$max_pages       = max( 1, absint( $loop_context['max_pages'] ?? 1 ) );

				if ( ! $controller ) {
					return;
				}

				$attributes = $this->build_loop_utility_attributes(
					[
						'directorist-elementor-listings-pagination',
						'directorist-elementor-listings-pagination--' . sanitize_html_class( $pagination_type ),
					],
					[
						'data-pagination-mode' => $pagination_type,
						'data-current-page'    => (string) $current_page,
						'data-max-pages'       => (string) $max_pages,
					]
				);

				if ( ! $is_editor && $max_pages <= 1 ) {
					return;
				}

				echo '<div ' . $this->format_html_attributes( $attributes ) . '>';

				if ( 'infinite_scroll' === $pagination_type ) {
					$next_page = min( max( 2, $max_pages ), $current_page + 1 );
					printf(
						'<div class="directorist-elementor-listings-pagination__inner directorist-elementor-listings-pagination__inner--infinite"><button type="button" class="directorist-elementor-pagination__infinite-button directorist-btn directorist-btn-sm" data-next-page="%1$d">%2$s</button><div class="directorist-elementor-listings-pagination__loading-template" hidden>%3$s</div>%4$s</div>',
						(int) $next_page,
						esc_html( (string) ( $settings['infinite_button_text'] ?? __( 'Load More', 'directorist-elementor' ) ) ),
						esc_html( (string) ( $settings['infinite_loading_text'] ?? __( 'Loading more...', 'directorist-elementor' ) ) ),
						$is_editor
							? sprintf(
								'<div class="directorist-elementor-listings-pagination__loading-preview" role="status" aria-live="polite">%s</div>',
								esc_html( (string) ( $settings['infinite_loading_text'] ?? __( 'Loading more...', 'directorist-elementor' ) ) )
							)
							: ''
					);
				} elseif ( $is_editor ) {
					printf(
						'<div class="directorist-elementor-listings-pagination__inner directorist-elementor-listings-pagination__inner--numbered"><nav class="directorist-pagination" aria-label="%1$s"><span class="page-numbers directorist-elementor-listings-pagination__preview-prev" aria-label="%2$s">%3$s</span><span class="page-numbers current" aria-current="page">1</span><span class="page-numbers">2</span><span class="page-numbers directorist-elementor-listings-pagination__preview-next" aria-label="%4$s">%5$s</span></nav></div>',
						esc_attr__( 'Listings Pagination', 'directorist-elementor' ),
						esc_attr__( 'Previous page', 'directorist-elementor' ),
						wp_kses_post( $this->get_pagination_arrow_markup( 'prev' ) ),
						esc_attr__( 'Next page', 'directorist-elementor' ),
						wp_kses_post( $this->get_pagination_arrow_markup( 'next' ) )
					);
				} elseif ( method_exists( $controller, 'pagination' ) ) {
					echo '<div class="directorist-elementor-listings-pagination__inner directorist-elementor-listings-pagination__inner--numbered">';
					$controller->pagination();
					echo '</div>';
				}

				echo '</div>';

				$rendered = true;
			}
		);

		if ( ! $had_loop_context ) {
			$this->render_loop_context_placeholder(
				__( 'Listings Pagination', 'directorist-elementor' ),
				__( 'Place this widget inside Listings Loop to render numbered or infinite pagination.', 'directorist-elementor' )
			);
		}
	}

	/**
	 * Get preview pagination arrow markup.
	 *
	 * @param string $direction Arrow direction.
	 * @return string
	 */
	protected function get_pagination_arrow_markup( string $direction ): string {
		$icon_class = 'prev' === $direction ? 'fas fa-chevron-left' : 'fas fa-chevron-right';

		if ( function_exists( 'directorist_icon' ) ) {
			$markup = directorist_icon( $icon_class, false );

			if ( is_string( $markup ) && '' !== $markup ) {
				return $markup;
			}
		}

		return 'prev' === $direction ? '&lsaquo;' : '&rsaquo;';
	}
}
