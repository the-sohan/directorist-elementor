<?php
/**
 * Single listing booking widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleExtensionFieldTemplateWidget;

class SingleListingBookingWidget extends AbstractSingleExtensionFieldTemplateWidget {

	public function get_name(): string {
		return 'directorist_single_listing_booking';
	}

	public function get_title(): string {
		return __( 'Booking', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-calendar';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'booking', 'reservation' ] );
	}

	protected function get_extension_slug(): string {
		return 'booking';
	}

	protected function get_field_widget_name(): string {
		return 'booking';
	}

	protected function get_field_wrapper_selector(): string {
		return '.booking-wrapper';
	}

	protected function get_field_title_selector(): string {
		return '.booking-wrapper .atbd_area_title h4';
	}

	protected function get_field_body_selector(): string {
		return '.booking-wrapper .booking-content';
	}

	protected function get_field_icon_selector(): string {
		return '';
	}
}
