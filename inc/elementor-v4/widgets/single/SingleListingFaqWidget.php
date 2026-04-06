<?php
/**
 * Single listing FAQ widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleExtensionFieldTemplateWidget;

class SingleListingFaqWidget extends AbstractSingleExtensionFieldTemplateWidget {

	public function get_name(): string {
		return 'directorist_single_listing_faq';
	}

	public function get_title(): string {
		return __( 'FAQ', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-help-o';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'faq', 'accordion' ] );
	}

	protected function get_extension_slug(): string {
		return 'faq';
	}

	protected function get_field_widget_name(): string {
		return 'faqs';
	}

	protected function get_field_wrapper_selector(): string {
		return '.directorist-faq-accordion';
	}

	protected function get_field_title_selector(): string {
		return '.directorist-faq-accordion__title, .directorist-faq-accordion__title a';
	}

	protected function get_field_body_selector(): string {
		return '.directorist-faq-accordion__content';
	}

	protected function get_field_icon_selector(): string {
		return '.directorist-faq-accordion__title i, .directorist-faq-accordion__title .directorist-icon-mask';
	}

	protected function build_field_data( int $listing_id, array $settings ): array {
		return [
			'widget_group' => 'other_widgets',
			'widget_name'  => 'faqs',
			'value'        => get_post_meta( $listing_id, '_faqs', true ),
		];
	}
}
