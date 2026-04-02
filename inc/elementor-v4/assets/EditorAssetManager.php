<?php
/**
 * Elementor editor asset manager.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Assets;

use DirectoristElementor\Core\Plugin;
use DirectoristElementor\Traits\Singleton;
use Elementor\Plugin as ElementorPlugin;

class EditorAssetManager {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'elementor/editor/before_enqueue_scripts', [ $this, 'enqueue_nested_editor_scripts' ] );
		add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_scripts' ] );
		add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'enqueue_editor_styles' ] );
	}

	/**
	 * Enqueue nested-elements editor bindings before Elementor bootstraps canvas views.
	 *
	 * @return void
	 */
	public function enqueue_nested_editor_scripts(): void {
		if ( ! ElementorPlugin::$instance->experiments->is_feature_active( 'nested-elements', true ) ) {
			return;
		}

		wp_enqueue_script(
			'directorist-elementor-v4-nested-editor',
			Plugin::$plugin_url . 'assets/js/directorist-nested-editor.js',
			[ 'jquery', 'elementor-editor', 'nested-elements' ],
			Plugin::$version,
			true
		);
	}

	/**
	 * Enqueue editor-only behavior for context-aware widget availability.
	 *
	 * @return void
	 */
	public function enqueue_editor_scripts(): void {
		wp_enqueue_script(
			'directorist-elementor-v4-editor',
			Plugin::$plugin_url . 'assets/js/editor-context.js',
			[ 'jquery', 'elementor-editor' ],
			Plugin::$version,
			true
		);
	}

	/**
	 * Add minimal styles for scaffold widgets in the editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_styles(): void {
		wp_add_inline_style(
			'elementor-editor',
			AssetManager::get_inline_styles()
		);
	}
}
