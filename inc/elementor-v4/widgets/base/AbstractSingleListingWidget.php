<?php
/**
 * Base single listing widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;

abstract class AbstractSingleListingWidget extends AbstractDirectoristWidget {

	/**
	 * Resolve listing id from runtime context.
	 *
	 * @return int
	 */
	protected function resolve_listing_id(): int {
		$post_type = DirectoristBridge::get_instance()->get_listing_post_type();

		if ( is_singular( $post_type ) ) {
			return absint( get_queried_object_id() );
		}

		return 0;
	}

	/**
	 * Resolve directory type id from runtime context.
	 *
	 * @return int
	 */
	protected function resolve_directory_type_id(): int {
		$listing_id = $this->resolve_listing_id();

		return DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );
	}
}
