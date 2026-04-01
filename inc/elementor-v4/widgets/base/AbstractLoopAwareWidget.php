<?php
/**
 * Base loop-aware widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\Context\RenderContext;

abstract class AbstractLoopAwareWidget extends AbstractDirectoristWidget {

	/**
	 * Get current loop context.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_loop_context(): array {
		return RenderContext::get_instance()->current_loop_context();
	}

	/**
	 * Get current listing context.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_listing_context(): array {
		return RenderContext::get_instance()->current_listing_context();
	}

	/**
	 * Get current listing id.
	 *
	 * @return int
	 */
	protected function get_current_listing_id(): int {
		return absint( $this->get_listing_context()['listing_id'] ?? 0 );
	}

	/**
	 * Get current directory type id.
	 *
	 * @return int
	 */
	protected function get_current_directory_type_id(): int {
		return absint( $this->get_listing_context()['directory_type_id'] ?? $this->get_loop_context()['active_directory'] ?? 0 );
	}
}
