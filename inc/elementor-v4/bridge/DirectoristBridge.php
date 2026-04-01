<?php
/**
 * Directorist data access helpers.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Bridge;

use DirectoristElementor\Traits\Singleton;

class DirectoristBridge {
	use Singleton;

	/**
	 * Get listing post type.
	 *
	 * @return string
	 */
	public function get_listing_post_type(): string {
		return defined( 'ATBDP_POST_TYPE' ) ? ATBDP_POST_TYPE : 'at_biz_dir';
	}

	/**
	 * Get directory type taxonomy.
	 *
	 * @return string
	 */
	public function get_directory_taxonomy(): string {
		return defined( 'ATBDP_DIRECTORY_TYPE' ) ? ATBDP_DIRECTORY_TYPE : 'atbdp_listing_types';
	}

	/**
	 * Get category taxonomy.
	 *
	 * @return string
	 */
	public function get_category_taxonomy(): string {
		return defined( 'ATBDP_CATEGORY' ) ? ATBDP_CATEGORY : $this->get_listing_post_type() . '-category';
	}

	/**
	 * Get location taxonomy.
	 *
	 * @return string
	 */
	public function get_location_taxonomy(): string {
		return defined( 'ATBDP_LOCATION' ) ? ATBDP_LOCATION : $this->get_listing_post_type() . '-location';
	}

	/**
	 * Get tag taxonomy.
	 *
	 * @return string
	 */
	public function get_tag_taxonomy(): string {
		return defined( 'ATBDP_TAGS' ) ? ATBDP_TAGS : $this->get_listing_post_type() . '-tags';
	}

	/**
	 * Get directory type options for controls.
	 *
	 * @param bool $include_all Include "All directories" option.
	 * @return array<int|string,string>
	 */
	public function get_directory_options( bool $include_all = false ): array {
		$options = [];

		if ( $include_all ) {
			$options[0] = __( 'All Directories', 'directorist-elementor' );
		}

		$terms = get_terms(
			[
				'taxonomy'   => $this->get_directory_taxonomy(),
				'hide_empty' => false,
			]
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return $options;
		}

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$options[ $term->term_id ] = $term->name;
		}

		return $options;
	}

	/**
	 * Resolve the directory type id for a listing.
	 *
	 * @param int $listing_id Listing post id.
	 * @return int
	 */
	public function get_listing_directory_type_id( int $listing_id ): int {
		if ( $listing_id <= 0 ) {
			return 0;
		}

		$terms = wp_get_post_terms(
			$listing_id,
			$this->get_directory_taxonomy(),
			[
				'fields' => 'ids',
			]
		);

		if ( is_wp_error( $terms ) || empty( $terms[0] ) ) {
			return 0;
		}

		return absint( $terms[0] );
	}

	/**
	 * Resolve listing directory label.
	 *
	 * @param int $directory_type_id Directory type id.
	 * @return string
	 */
	public function get_directory_label( int $directory_type_id ): string {
		if ( $directory_type_id <= 0 ) {
			return '';
		}

		$term = get_term( $directory_type_id, $this->get_directory_taxonomy() );

		return $term instanceof \WP_Term ? (string) $term->name : '';
	}

	/**
	 * Get submission form fields for a directory type.
	 *
	 * @param int $directory_type_id Directory type id.
	 * @return array<string,mixed>
	 */
	public function get_submission_form_fields( int $directory_type_id ): array {
		if ( $directory_type_id <= 0 ) {
			return [];
		}

		$fields = get_term_meta( $directory_type_id, 'submission_form_fields', true );

		return is_array( $fields ) ? $fields : [];
	}
}
