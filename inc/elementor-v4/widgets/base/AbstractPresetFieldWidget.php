<?php
/**
 * Base preset field widget for listing-card composition.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\CategoryRegistrar;

abstract class AbstractPresetFieldWidget extends AbstractLoopAwareWidget {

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
}
