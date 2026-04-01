<?php
/**
 * Gutenberg integration reference bridge.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Bridge;

use DirectoristElementor\Traits\Singleton;

class GutenbergBlockBridge {
	use Singleton;

	/**
	 * Get the Gutenberg integration plugin path.
	 *
	 * @return string
	 */
	public function get_reference_plugin_path(): string {
		return trailingslashit( WP_PLUGIN_DIR ) . 'directorist-gb-integration';
	}

	/**
	 * Check whether the Gutenberg integration plugin exists locally.
	 *
	 * @return bool
	 */
	public function has_reference_plugin(): bool {
		return is_dir( $this->get_reference_plugin_path() );
	}

	/**
	 * Resolve a reference file inside the Gutenberg integration plugin.
	 *
	 * @param string $relative_path Relative path.
	 * @return string
	 */
	public function get_reference_file( string $relative_path ): string {
		return trailingslashit( $this->get_reference_plugin_path() ) . ltrim( $relative_path, '/' );
	}
}
