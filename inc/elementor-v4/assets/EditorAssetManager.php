<?php
/**
 * Elementor editor asset manager.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Assets;

use DirectoristElementor\Traits\Singleton;

class EditorAssetManager {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'enqueue_editor_styles' ] );
	}

	/**
	 * Add minimal styles for scaffold widgets in the editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_styles(): void {
		wp_add_inline_style(
			'elementor-editor',
			'.directorist-elementor-placeholder{padding:16px;border:1px dashed #9aa3af;border-radius:6px;background:#fff}.directorist-elementor-placeholder__title{margin:0 0 8px;font-weight:600}.directorist-elementor-placeholder__meta{margin:8px 0 0;color:#6b7280;font-size:12px}.directorist-elementor-loop-list{margin:12px 0 0;padding:0;list-style:none}.directorist-elementor-loop-list__item{padding:10px 12px;border:1px solid #e5e7eb;border-radius:4px}.directorist-elementor-card-template{padding:12px;border:1px dashed #d1d5db;border-radius:6px;background:#fcfcfd}'
		);
	}
}
