<?php
/**
 * Directory-scoped Directorist single listing Theme Builder document.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\ThemeBuilder\Documents;

abstract class DirectorySingleListing extends SingleListing {
	/**
	 * Per-class runtime config.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	protected static array $directory_configs = [];

	/**
	 * Register config for a generated directory document class.
	 *
	 * @param string              $class_name Generated class name.
	 * @param array<string,mixed> $config Directory config.
	 * @return void
	 */
	public static function register_directory_config( string $class_name, array $config ): void {
		self::$directory_configs[ ltrim( $class_name, '\\' ) ] = $config;
	}

	/**
	 * Resolve config for the current generated document class.
	 *
	 * @return array<string,mixed>
	 */
	protected static function get_directory_config(): array {
		return self::$directory_configs[ ltrim( static::class, '\\' ) ] ?? [];
	}

	/**
	 * Resolve document type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return (string) ( static::get_directory_config()['type'] ?? parent::get_type() );
	}

	/**
	 * Resolve document title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return (string) ( static::get_directory_config()['title'] ?? parent::get_title() );
	}

	/**
	 * Resolve document plural title.
	 *
	 * @return string
	 */
	public static function get_plural_title() {
		return (string) ( static::get_directory_config()['plural_title'] ?? parent::get_plural_title() );
	}

	/**
	 * Resolve Theme Builder sub condition.
	 *
	 * This becomes:
	 * include/directorist_listing/directorist_listing_directory/{term_id}
	 *
	 * @return string
	 */
	public static function get_sub_type() {
		$directory_type_id = absint( static::get_directory_config()['directory_type_id'] ?? 0 );

		if ( $directory_type_id <= 0 ) {
			return '';
		}

		return 'directorist_listing_directory/' . $directory_type_id;
	}

	/**
	 * Directory-scoped single templates should not expose Site Editor instance
	 * controls because the directory condition is implicit in the document type.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_site_editor_config() {
		$config = parent::get_site_editor_config();
		$config['show_instances'] = false;

		return $config;
	}

	/**
	 * Remote library category.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_remote_library_config() {
		$config = parent::get_remote_library_config();
		$config['category'] = 'single listing';

		return $config;
	}
}
