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
	 * @return array<int|string,string>
	 */
	public function get_directory_options(): array {
		$options = [];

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

	/**
	 * Get listing title.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_title( int $listing_id ): string {
		return $listing_id > 0 ? (string) get_the_title( $listing_id ) : '';
	}

	/**
	 * Get listing permalink.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_permalink( int $listing_id ): string {
		return $listing_id > 0 ? (string) get_permalink( $listing_id ) : '';
	}

	/**
	 * Get listing terms for a taxonomy.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $taxonomy Taxonomy.
	 * @return array<int,\WP_Term>
	 */
	public function get_listing_terms( int $listing_id, string $taxonomy ): array {
		if ( $listing_id <= 0 || '' === $taxonomy ) {
			return [];
		}

		$terms = get_the_terms( $listing_id, $taxonomy );

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return [];
		}

		return array_values(
			array_filter(
				$terms,
				static fn( $term ) => $term instanceof \WP_Term
			)
		);
	}

	/**
	 * Get the first location label for a listing.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_location_label( int $listing_id ): string {
		$terms = $this->get_listing_terms( $listing_id, $this->get_location_taxonomy() );

		return ! empty( $terms[0] ) ? (string) $terms[0]->name : '';
	}

	/**
	 * Get the primary category term for a listing.
	 *
	 * @param int $listing_id Listing id.
	 * @return \WP_Term|null
	 */
	public function get_listing_primary_category( int $listing_id ) {
		$terms = $this->get_listing_terms( $listing_id, $this->get_category_taxonomy() );

		return $terms[0] ?? null;
	}

	/**
	 * Get listing image url with Directorist fallbacks.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $size Image size.
	 * @return string
	 */
	public function get_listing_image_url( int $listing_id, string $size = 'full' ): string {
		if ( $listing_id <= 0 ) {
			return '';
		}

		$image_id = 0;

		if ( function_exists( 'directorist_get_listing_preview_image' ) ) {
			$preview_candidates = array_filter( (array) directorist_get_listing_preview_image( $listing_id ), 'is_numeric' );
			$image_id           = ! empty( $preview_candidates ) ? (int) reset( $preview_candidates ) : 0;
		}

		if ( $image_id <= 0 && function_exists( 'directorist_get_listing_gallery_images' ) ) {
			$gallery_candidates = array_filter( (array) directorist_get_listing_gallery_images( $listing_id ), 'is_numeric' );
			$image_id           = ! empty( $gallery_candidates ) ? (int) reset( $gallery_candidates ) : 0;
		}

		if ( $image_id <= 0 ) {
			$image_id = get_post_thumbnail_id( $listing_id );
		}

		if ( $image_id > 0 ) {
			$image_url = wp_get_attachment_image_url( $image_id, $size );

			if ( is_string( $image_url ) && '' !== $image_url ) {
				return $image_url;
			}
		}

		if ( class_exists( '\\Directorist\\Helper' ) ) {
			return (string) \Directorist\Helper::default_preview_image_src( $this->get_listing_directory_type_id( $listing_id ) );
		}

		return '';
	}

	/**
	 * Get recent listing ids for editor preview rendering.
	 *
	 * @param int $limit Max number of listings.
	 * @param int $directory_type_id Optional directory filter.
	 * @return array<int,int>
	 */
	public function get_recent_listing_ids( int $limit = 20, int $directory_type_id = 0 ): array {
		$query_args = [
			'post_type'              => $this->get_listing_post_type(),
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, $limit ),
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		];

		if ( $directory_type_id > 0 ) {
			$query_args['tax_query'] = [
				[
					'taxonomy' => $this->get_directory_taxonomy(),
					'field'    => 'term_id',
					'terms'    => [ $directory_type_id ],
				],
			];
		}

		$query = new \WP_Query( $query_args );

		return array_values(
			array_filter(
				array_map( 'absint', (array) $query->posts )
			)
		);
	}

	/**
	 * Get recent listing options for editor preview selectors.
	 *
	 * @param int $limit Max number of listings.
	 * @return array<int,string>
	 */
	public function get_recent_listing_options( int $limit = 20 ): array {
		$options = [];

		foreach ( $this->get_recent_listing_ids( $limit ) as $listing_id ) {
			$options[ $listing_id ] = $this->get_listing_title( $listing_id );
		}

		return $options;
	}

	/**
	 * Resolve a single preview listing id for editor rendering.
	 *
	 * @return int
	 */
	public function get_default_preview_listing_id(): int {
		$ids = $this->get_recent_listing_ids( 1 );

		return ! empty( $ids[0] ) ? absint( $ids[0] ) : 0;
	}

	/**
	 * Check whether a preset widget is enabled for a listing directory type.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $widget_name Widget name.
	 * @return bool
	 */
	public function is_preset_widget_allowed( int $listing_id, string $widget_name ): bool {
		$widget_name = sanitize_key( $widget_name );

		if ( $listing_id <= 0 || '' === $widget_name ) {
			return false;
		}

		$directory_type_id = $this->get_listing_directory_type_id( $listing_id );

		if ( $directory_type_id <= 0 ) {
			return true;
		}

		$submission_form_fields = $this->get_submission_form_fields( $directory_type_id );
		$fields                 = is_array( $submission_form_fields['fields'] ?? null )
			? (array) $submission_form_fields['fields']
			: ( is_array( $submission_form_fields ) ? $submission_form_fields : [] );

		if ( empty( $fields ) ) {
			return true;
		}

		foreach ( $fields as $field_data ) {
			if ( ! is_array( $field_data ) ) {
				continue;
			}

			if ( 'preset' !== (string) ( $field_data['widget_group'] ?? '' ) ) {
				continue;
			}

			if ( $widget_name === sanitize_key( (string) ( $field_data['widget_name'] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get a Directorist single listing model instance for a listing id.
	 *
	 * @param int $listing_id Listing id.
	 * @return \Directorist\Directorist_Single_Listing|null
	 */
	public function get_single_listing_instance( int $listing_id = 0 ) {
		if ( ! class_exists( '\\Directorist\\Directorist_Single_Listing' ) ) {
			return null;
		}

		$listing = \Directorist\Directorist_Single_Listing::instance( $listing_id );

		if ( ! ( $listing instanceof \Directorist\Directorist_Single_Listing ) ) {
			return null;
		}

		if ( $listing_id > 0 && (int) $listing->id !== $listing_id && method_exists( $listing, 'prepare_data' ) ) {
			$listing->id = $listing_id;
			$listing->prepare_data();
		}

		return $listing;
	}

	/**
	 * Render a Directorist single field template.
	 *
	 * @param int                 $listing_id Listing id.
	 * @param array<string,mixed> $field_data Field config.
	 * @return string
	 */
	public function render_single_listing_field( int $listing_id, array $field_data ): string {
		$listing = $this->get_single_listing_instance( $listing_id );

		if ( ! $listing ) {
			return '';
		}

		ob_start();
		$listing->field_template( $field_data );

		return trim( (string) ob_get_clean() );
	}
}
