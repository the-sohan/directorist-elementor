<?php
/**
 * Elementor editor context helpers.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Context;

use DirectoristElementor\Traits\Singleton;

class EditorContext {
	use Singleton;

	/**
	 * Check whether the current request is an Elementor editor request.
	 *
	 * @return bool
	 */
	public function is_editor_request(): bool {
		if ( class_exists( '\\Elementor\\Plugin' ) ) {
			$plugin = \Elementor\Plugin::$instance;

			if ( isset( $plugin->editor ) && method_exists( $plugin->editor, 'is_edit_mode' ) && $plugin->editor->is_edit_mode() ) {
				return true;
			}

			if ( isset( $plugin->preview ) && method_exists( $plugin->preview, 'is_preview_mode' ) && $plugin->preview->is_preview_mode() ) {
				return true;
			}
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_REQUEST['context'] ) ) {
			return 'edit' === sanitize_text_field( wp_unslash( $_REQUEST['context'] ) );
		}

		return false;
	}

	/**
	 * Resolve the preview directory type id.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @return int
	 */
	public function resolve_preview_directory_type_id( array $settings ): int {
		$candidates = [
			$settings['active_directory_type_id'] ?? 0,
			$settings['default_directory_type_id'] ?? 0,
		];

		foreach ( $candidates as $candidate ) {
			$directory_type_id = absint( $candidate );

			if ( $directory_type_id > 0 ) {
				return $directory_type_id;
			}
		}

		return 0;
	}

	/**
	 * Resolve preview view.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @return string
	 */
	public function resolve_preview_view_type( array $settings ): string {
		$view_type = sanitize_key( (string) ( $settings['active_view_type'] ?? $settings['view_type'] ?? 'grid' ) );

		return in_array( $view_type, [ 'grid', 'list', 'map' ], true ) ? $view_type : 'grid';
	}
}
