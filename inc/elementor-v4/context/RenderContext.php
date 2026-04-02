<?php
/**
 * Runtime render context stack.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Context;

use DirectoristElementor\Traits\Singleton;

class RenderContext {
	use Singleton;

	/**
	 * Loop context stack.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $loop_context_stack = [];

	/**
	 * Listing context stack.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	protected array $listing_context_stack = [];

	/**
	 * Push loop context.
	 *
	 * @param string $instance_id Instance id.
	 * @param array  $query_args Query args.
	 * @param string $active_view Active view.
	 * @param int    $active_directory Active directory type id.
	 * @param array  $extra_context Additional loop runtime state.
	 * @return array<string,mixed>
	 */
	public function push_loop_context(
		string $instance_id,
		array $query_args = [],
		string $active_view = 'grid',
		int $active_directory = 0,
		array $extra_context = []
	): array {
		$context = array_merge(
			[
			'instance_id'       => sanitize_key( $instance_id ),
			'query_args'        => $query_args,
			'active_view'       => in_array( $active_view, [ 'grid', 'list', 'map' ], true ) ? $active_view : 'grid',
			'active_directory'  => max( 0, $active_directory ),
			],
			$extra_context
		);

		$this->loop_context_stack[] = $context;

		return $context;
	}

	/**
	 * Push listing context.
	 *
	 * @param int $listing_id Listing id.
	 * @param int $index Loop index.
	 * @param int $directory_type_id Directory type id.
	 * @return array<string,int>
	 */
	public function push_listing_context( int $listing_id, int $index = 0, int $directory_type_id = 0 ): array {
		$context = [
			'listing_id'         => max( 0, $listing_id ),
			'index'              => max( 0, $index ),
			'directory_type_id'  => max( 0, $directory_type_id ),
		];

		$this->listing_context_stack[] = $context;

		return $context;
	}

	/**
	 * Get current loop context.
	 *
	 * @return array<string,mixed>
	 */
	public function current_loop_context(): array {
		$context = end( $this->loop_context_stack );

		return is_array( $context ) ? $context : [];
	}

	/**
	 * Get current listing context.
	 *
	 * @return array<string,mixed>
	 */
	public function current_listing_context(): array {
		$context = end( $this->listing_context_stack );

		return is_array( $context ) ? $context : [];
	}

	/**
	 * Pop listing context.
	 *
	 * @return array<string,mixed>
	 */
	public function pop_listing_context(): array {
		$context = array_pop( $this->listing_context_stack );

		return is_array( $context ) ? $context : [];
	}

	/**
	 * Pop loop context.
	 *
	 * @return array<string,mixed>
	 */
	public function pop_loop_context(): array {
		$context = array_pop( $this->loop_context_stack );

		return is_array( $context ) ? $context : [];
	}
}
