<?php
/**
 * Base loop-aware widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\Context\InstanceState;
use DirectoristElementor\ElementorV4\Context\RenderContext;
use DirectoristElementor\ElementorV4\Render\LoopRenderService;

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

	/**
	 * Execute a callback within the active loop context.
	 *
	 * In Elementor editor, child widgets can be server-rendered in isolation.
	 * When that happens, rebuild loop context from the current document tree so
	 * loop-aware widgets still render against their parent Listings Loop.
	 *
	 * @param callable $callback Render callback.
	 * @return bool
	 */
	protected function with_active_loop_context( callable $callback ): bool {
		if ( ! empty( $this->get_loop_context() ) ) {
			$callback();

			return true;
		}

		if ( ! $this->is_editor_context() || ! class_exists( '\\Elementor\\Plugin' ) ) {
			return false;
		}

		$current_document = \Elementor\Plugin::$instance->documents->get_current();

		if ( ! $current_document || ! method_exists( $current_document, 'get_elements_data' ) ) {
			return false;
		}

		$loop_element = $this->find_ancestor_loop_element(
			(array) $current_document->get_elements_data(),
			(string) $this->get_id()
		);

		if ( ! is_array( $loop_element ) ) {
			return false;
		}

		$loop_settings = is_array( $loop_element['settings'] ?? null ) ? (array) $loop_element['settings'] : [];
		$instance_id   = InstanceState::get_instance()->normalize_instance_id(
			'dgbi-loop-' . sanitize_key( (string) ( $loop_element['id'] ?? 'preview' ) )
		);
		$runtime_state = LoopRenderService::get_instance()->build_runtime_state(
			$loop_settings,
			$instance_id,
			true,
			null
		);

		LoopRenderService::get_instance()->push_loop_context( $runtime_state );

		try {
			$callback();
		} finally {
			RenderContext::get_instance()->pop_loop_context();
		}

		return true;
	}

	/**
	 * Find the nearest ancestor Listings Loop element for a widget id.
	 *
	 * @param array<int,array<string,mixed>>   $elements Raw element tree.
	 * @param string                           $target_id Target widget id.
	 * @param array<string,mixed>|null         $current_loop Nearest loop ancestor.
	 * @return array<string,mixed>|null
	 */
	protected function find_ancestor_loop_element( array $elements, string $target_id, ?array $current_loop = null ): ?array {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$next_loop = $current_loop;

			if ( 'directorist_listings_loop' === sanitize_key( (string) ( $element['elType'] ?? '' ) ) ) {
				$next_loop = $element;
			}

			if ( $target_id === (string) ( $element['id'] ?? '' ) ) {
				return $next_loop;
			}

			$children = (array) ( $element['elements'] ?? [] );

			if ( empty( $children ) ) {
				continue;
			}

			$found = $this->find_ancestor_loop_element( $children, $target_id, $next_loop );

			if ( is_array( $found ) ) {
				return $found;
			}
		}

		return null;
	}
}
