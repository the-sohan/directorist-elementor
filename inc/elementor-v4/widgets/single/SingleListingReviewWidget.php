<?php
/**
 * Single listing review widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleSectionWidget;

class SingleListingReviewWidget extends AbstractSingleSectionWidget {

	public function get_name(): string {
		return 'directorist_single_listing_review';
	}

	public function get_title(): string {
		return __( 'Review', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-star';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'review', 'comments' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();
		$this->register_single_section_style_controls(
			'section_review_style',
			__( 'Review', 'directorist-elementor' ),
			'.directorist-review-container, .comments-area',
			'.directorist-review-content__header__title, .comments-title, #reply-title',
			'.directorist-review-container, .comments-area'
		);
	}

	protected function render(): void {
		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_single_section_placeholder(
				__( 'Place this widget inside a Directorist single listing template to render listing reviews.', 'directorist-elementor' )
			);
			return;
		}

		$bridge = DirectoristBridge::get_instance();
		$bridge->ensure_single_listing_assets( 'single/section-review' );

		$section_data = wp_parse_args(
			$bridge->get_single_listing_section_data( $listing_id, 'review' ),
			[
				'type'        => 'other_widgets',
				'widget_name' => 'review',
				'label'       => __( 'Reviews', 'directorist-elementor' ),
			]
		);

		$output = $bridge->render_single_listing_section( $listing_id, $section_data );

		if ( '' === $output ) {
			if ( $this->is_editor_context() ) {
				$this->render_single_section_placeholder(
					__( 'Review output is unavailable for the current preview listing.', 'directorist-elementor' )
				);
			}
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted Directorist section template output.
		echo $output;
	}
}
