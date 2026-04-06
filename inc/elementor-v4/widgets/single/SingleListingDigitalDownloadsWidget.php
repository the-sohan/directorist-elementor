<?php
/**
 * Single listing digital downloads widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleExtensionSectionTemplateWidget;

class SingleListingDigitalDownloadsWidget extends AbstractSingleExtensionSectionTemplateWidget {

	public function get_name(): string {
		return 'directorist_single_listing_digital_downloads';
	}

	public function get_title(): string {
		return __( 'Digital Downloads', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-download-button';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'digital', 'download', 'marketplace' ] );
	}

	protected function get_extension_slug(): string {
		return 'marketplace';
	}

	protected function get_section_widget_name(): string {
		return 'sell_digital_download';
	}

	protected function get_default_section_icon(): string {
		return 'las la-shopping-cart';
	}

	protected function get_section_wrapper_selector(): string {
		return '.ddm_widget, .ddm_submit-btn';
	}

	protected function get_section_title_selector(): string {
		return '.ddm_widget-title .atbd_widget_title, .directorist-card__header__title, .directorist-card__header--title';
	}

	protected function get_section_body_selector(): string {
		return '.ddm_widget-body, .ddm_submit-btn, .directorist-card__body';
	}
}
