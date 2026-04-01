<?php
/**
 * Plugin Name:     Directorist Elementor
 * Plugin URI:      https://directorist.com
 * Description:     Deep Elementor v4 integration for Directorist templates and fields.
 * Author:          wpWax
 * Author URI:      https://directorist.com
 * Text Domain:     directorist-elementor
 * Domain Path:     /languages
 * Version:         0.1.0
 * Requires PHP:    8.0
 * Requires WP:     6.5
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor;

defined( 'ABSPATH' ) || exit;

$autoload_file = __DIR__ . '/vendor/autoload.php';

if ( file_exists( $autoload_file ) ) {
	require_once $autoload_file;
} else {
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix = __NAMESPACE__ . '\\';

			if ( 0 !== strpos( $class, $prefix ) ) {
				return;
			}

			$relative_class = substr( $class, strlen( $prefix ) );
			$class_parts    = explode( '\\', $relative_class );
			$class_name     = array_pop( $class_parts );
			$directory      = implode(
				'/',
				array_map(
					static function ( string $class_part ): string {
						if ( 'ElementorV4' === $class_part ) {
							return 'elementor-v4';
						}

						return strtolower( $class_part );
					},
					$class_parts
				)
			);
			$file_path      = __DIR__ . '/inc/' . ( $directory ? $directory . '/' : '' ) . $class_name . '.php';

			if ( file_exists( $file_path ) ) {
				require_once $file_path;
			}
		}
	);
}

use DirectoristElementor\Core\Plugin;

/**
 * Initialize the plugin.
 *
 * @return void
 */
function init(): void {
	Plugin::get_instance();
}

init();
