<?php
/**
 * Listings search widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Loop;

class ListingsSearchWidget extends AbstractLoopUtilityWidget {

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_listings_search';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Listings Search', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-search';
	}

	/**
	 * Render the search widget.
	 *
	 * @return void
	 */
	protected function render(): void {
		$rendered = false;

		$this->with_active_loop_context(
			function() use ( &$rendered ) {
				$controller = $this->get_cloned_loop_controller();

				if ( ! $controller || ! method_exists( $controller, 'directory_type_nav_template' ) || ! method_exists( $controller, 'basic_search_form_template' ) ) {
					return;
				}

				$attributes = $this->build_loop_utility_attributes(
					[
						'directorist-elementor-listings-search',
						'directorist-elementor-listings-archive-search',
					]
				);

				echo '<div ' . $this->format_html_attributes( $attributes ) . '>';
				echo '<div class="directorist-elementor-listings-search__nav directorist-elementor-listings-search-nav directorist-elementor-listings-archive-search-nav">';
				$controller->directory_type_nav_template();
				echo '</div>';
				echo '<div class="directorist-elementor-listings-search__form directorist-elementor-listings-archive-search-form">';
				$controller->basic_search_form_template();
				echo '</div>';
				echo '</div>';

				$rendered = true;
			}
		);

		if ( ! $rendered ) {
			$this->render_loop_context_placeholder(
				__( 'Listings Search', 'directorist-elementor' ),
				__( 'Place this widget inside Listings Loop to render the active directory search form.', 'directorist-elementor' )
			);
		}
	}
}
