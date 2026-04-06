<?php
/**
 * Listing card favorite badge widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\FieldsPreset;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractBadgeFieldWidget;

class ListingCardBadgeFavoriteWidget extends AbstractBadgeFieldWidget {

	public function get_name(): string {
		return 'directorist_listing_card_badge_favorite';
	}

	public function get_title(): string {
		return __( 'Badge Favorite', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-heart-o';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'badge', 'favorite', 'bookmark' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_badge_style_controls(
			'section_badge_favorite_style',
			__( 'Favorite Badge', 'directorist-elementor' ),
			'.directorist-elementor-listing-card-badge-favorite__badge'
		);
	}

	protected function render(): void {
		$listing_id = $this->get_current_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_preset_context_placeholder(
				__( 'Place this widget inside a Directorist listing card template to render the favorite badge.', 'directorist-elementor' )
			);
			return;
		}

		if ( ! DirectoristBridge::get_instance()->is_listing_favorited_by_current_user( $listing_id ) ) {
			return;
		}

		$this->render_badge_markup(
			__( 'Favorite', 'directorist-elementor' ),
			'directorist-elementor-listing-card-badge-favorite',
			'directorist-elementor-listing-card-badge-favorite__badge'
		);
	}
}
