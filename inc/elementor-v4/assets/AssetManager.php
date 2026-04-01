<?php
/**
 * Shared Elementor asset manager.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Assets;

use DirectoristElementor\Traits\Singleton;

class AssetManager {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		EditorAssetManager::get_instance();
		FrontendAssetManager::get_instance();
	}
}
