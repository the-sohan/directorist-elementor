<?php
/**
 * Base preset field widget for listing-card composition.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\SearchFormRenderService;

abstract class AbstractPresetFieldWidget extends AbstractLoopAwareWidget {

	/**
	 * Preset fields are available both as listing-card fields and contextual search fields.
	 *
	 * @return array<int,string>
	 */
	public function get_categories(): array {
		$categories = [ CategoryRegistrar::CATEGORY_PRESET ];

		if ( SearchFormRenderService::get_instance()->is_search_field_widget( $this->get_name() ) ) {
			$categories[] = CategoryRegistrar::CATEGORY_SEARCH_FIELDS;
		}

		return $categories;
	}

	/**
	 * Preset field widgets belong to the preset field category.
	 *
	 * @return string
	 */
	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_PRESET;
	}

	/**
	 * Add shared preset keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'card', 'preset' ] );
	}

	/**
	 * Add search composition wrapper classes before Elementor prints the widget wrapper.
	 *
	 * @return void
	 */
	public function before_render() {
		$search_form_render_service = SearchFormRenderService::get_instance();

		if (
			$search_form_render_service->is_search_field_widget( $this->get_name() ) &&
			! empty( RenderContext::get_instance()->current_search_form_context() )
		) {
			$this->add_render_attribute(
				'_wrapper',
				'class',
				[
					'directorist-elementor-search-composition-item',
					'directorist-elementor-search-field-widget',
					'directorist-elementor-search-field-widget--' . sanitize_html_class( $this->get_name() ),
				]
			);
		}

		parent::before_render();
	}

	/**
	 * Render a standard card-template placeholder for preset fields.
	 *
	 * @param string $description Placeholder description.
	 * @return void
	 */
	protected function render_preset_context_placeholder( string $description ): void {
		if ( ! $this->is_editor_context() ) {
			return;
		}

		echo wp_kses_post(
			$this->render_placeholder(
				$this->get_title(),
				$description
			)
		);
	}

	/**
	 * Render this field as a composable search field when search context exists.
	 *
	 * @return bool
	 */
	protected function maybe_render_search_field(): bool {
		return SearchFormRenderService::get_instance()->maybe_render_search_field_widget( $this );
	}
}
