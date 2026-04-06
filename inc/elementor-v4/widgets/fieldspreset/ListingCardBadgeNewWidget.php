<?php
/**
 * Listing card new badge widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\FieldsPreset;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractBadgeFieldWidget;

class ListingCardBadgeNewWidget extends AbstractBadgeFieldWidget {

	public function get_name(): string {
		return 'directorist_listing_card_badge_new';
	}

	public function get_title(): string {
		return __( 'Badge New', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-plus-circle';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'badge', 'new' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_badge_style_controls(
			'section_badge_new_style',
			__( 'New Badge', 'directorist-elementor' ),
			'.directorist-elementor-listing-card-badge-new__badge'
		);
	}

	protected function render(): void {
		$listing_id = $this->get_current_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_preset_context_placeholder(
				__( 'Place this widget inside a Directorist listing card template to render the new badge.', 'directorist-elementor' )
			);
			return;
		}

		$labels = DirectoristBridge::get_instance()->get_listing_badge_labels( $listing_id );

		if ( empty( $labels['new'] ) ) {
			return;
		}

		$this->render_badge_markup(
			(string) $labels['new'],
			'directorist-elementor-listing-card-badge-new',
			'directorist-elementor-listing-card-badge-new__badge'
		);
	}
}
