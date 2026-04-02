<?php
/**
 * Base extension-aware single listing widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\Services\ExtensionStatusService;

abstract class AbstractExtensionWidget extends AbstractSingleListingWidget {

	/**
	 * Get the required extension slug.
	 *
	 * @return string
	 */
	abstract protected function get_extension_slug(): string;

	/**
	 * Render the active widget output.
	 *
	 * @param int $listing_id Listing id.
	 * @return void
	 */
	abstract protected function render_extension_widget( int $listing_id ): void;

	/**
	 * Render extension widget with availability gating.
	 *
	 * @return void
	 */
	protected function render(): void {
		if ( ! $this->is_extension_active() ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						sprintf(
							/* translators: %s: Extension slug. */
							__( 'The required Directorist extension is inactive: %s.', 'directorist-elementor' ),
							$this->get_extension_slug()
						)
					)
				);
			}

			return;
		}

		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'A preview listing is required to render this extension widget.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$this->render_extension_widget( $listing_id );
	}

	/**
	 * Check whether the extension is active.
	 *
	 * @return bool
	 */
	protected function is_extension_active(): bool {
		return ExtensionStatusService::get_instance()->is_extension_active( $this->get_extension_slug() );
	}
}
