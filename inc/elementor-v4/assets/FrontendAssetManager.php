<?php
/**
 * Elementor frontend asset manager.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Assets;

use DirectoristElementor\Traits\Singleton;

class FrontendAssetManager {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'elementor/frontend/after_enqueue_styles', [ $this, 'enqueue_frontend_styles' ] );
	}

	/**
	 * Add shared inline styles to the frontend renderer.
	 *
	 * @return void
	 */
	public function enqueue_frontend_styles(): void {
		wp_add_inline_style(
			'elementor-frontend',
			AssetManager::get_inline_styles()
		);
	}
}
