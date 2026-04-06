<?php
/**
 * Directorist listing location archive Theme Builder document.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\ThemeBuilder\Documents;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;

class ListingLocationArchive extends ListingArchive {
	/**
	 * Get document type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return 'directorist-listing-location-archive';
	}

	/**
	 * Get document title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return esc_html__( 'Listing Location Archive', 'directorist-elementor' );
	}

	/**
	 * Get document plural title.
	 *
	 * @return string
	 */
	public static function get_plural_title() {
		return esc_html__( 'Listing Location Archives', 'directorist-elementor' );
	}

	/**
	 * Resolve archive taxonomy.
	 *
	 * @return string
	 */
	protected static function get_archive_taxonomy(): string {
		return DirectoristBridge::get_instance()->get_location_taxonomy();
	}

	/**
	 * Resolve Theme Builder sub condition.
	 *
	 * @return string
	 */
	protected static function get_archive_condition_sub_type(): string {
		return 'directorist_listing_location_archive';
	}
}
