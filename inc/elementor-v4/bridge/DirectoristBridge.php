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
	 * Get a normalized listing meta value using fallback keys.
	 *
	 * @param int              $listing_id Listing id.
	 * @param array<int,string> $meta_keys Candidate meta keys.
	 * @return string
	 */
	public function get_listing_meta_value( int $listing_id, array $meta_keys ): string {
		if ( $listing_id <= 0 ) {
			return '';
		}

		foreach ( $meta_keys as $meta_key ) {
			$meta_key = (string) $meta_key;

			if ( '' === $meta_key ) {
				continue;
			}

			$value = get_post_meta( $listing_id, $meta_key, true );

			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return trim( (string) $value );
			}
		}

		return '';
	}

	/**
	 * Get listing address.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_address( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'address', '_address' ] );
	}

	/**
	 * Get listing email.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_email( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'email', '_email' ] );
	}

	/**
	 * Get listing phone.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_phone( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'phone', '_phone' ] );
	}

	/**
	 * Get listing secondary phone.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_phone_two( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'phone2', '_phone2' ] );
	}

	/**
	 * Get listing fax.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_fax( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'fax', '_fax' ] );
	}

	/**
	 * Get listing website.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_website( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'website', '_website' ] );
	}

	/**
	 * Get listing zip/post code.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_zip_code( int $listing_id ): string {
		return $this->get_listing_meta_value( $listing_id, [ 'zip', '_zip' ] );
	}

	/**
	 * Get listing category labels.
	 *
	 * @param int $listing_id Listing id.
	 * @return array<int,string>
	 */
	public function get_listing_category_labels( int $listing_id ): array {
		$terms = $this->get_listing_terms( $listing_id, $this->get_category_taxonomy() );

		return array_values(
			array_filter(
				array_map(
					static fn( \WP_Term $term ): string => (string) $term->name,
					$terms
				)
			)
		);
	}

	/**
	 * Get a comma-separated category label string.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $separator Label separator.
	 * @return string
	 */
	public function get_listing_categories_label( int $listing_id, string $separator = ', ' ): string {
		return implode( $separator, $this->get_listing_category_labels( $listing_id ) );
	}

	/**
	 * Get the primary category label for a listing.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_primary_category_label( int $listing_id ): string {
		$term = $this->get_listing_primary_category( $listing_id );

		return $term instanceof \WP_Term ? (string) $term->name : '';
	}

	/**
	 * Get normalized listing price HTML.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function get_listing_price_html( int $listing_id ): string {
		if ( $listing_id <= 0 ) {
			return '';
		}

		$price       = get_post_meta( $listing_id, '_price', true );
		$price_range = get_post_meta( $listing_id, '_price_range', true );

		if ( '' !== (string) $price_range && function_exists( 'atbdp_display_price_range' ) ) {
			$markup = atbdp_display_price_range( $price_range );

			return is_string( $markup ) ? trim( $markup ) : '';
		}

		if ( '' !== (string) $price && function_exists( 'atbdp_display_price' ) ) {
			$markup = atbdp_display_price( $price, false, '', '', '', false );

			return is_string( $markup ) ? trim( $markup ) : '';
		}

		return '';
	}

	/**
	 * Get normalized listing rating value.
	 *
	 * @param int $listing_id Listing id.
	 * @return float
	 */
	public function get_listing_rating_value( int $listing_id ): float {
		if ( $listing_id <= 0 || ! function_exists( 'directorist_get_listing_rating' ) ) {
			return 0.0;
		}

		return (float) directorist_get_listing_rating( $listing_id );
	}

	/**
	 * Get normalized listing review count.
	 *
	 * @param int $listing_id Listing id.
	 * @return int
	 */
	public function get_listing_review_count( int $listing_id ): int {
		if ( $listing_id <= 0 || ! function_exists( 'directorist_get_listing_review_count' ) ) {
			return 0;
		}

		return absint( directorist_get_listing_review_count( $listing_id ) );
	}

	/**
	 * Get formatted listing posted date.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $format Optional date format.
	 * @return string
	 */
	public function get_listing_posted_date( int $listing_id, string $format = '' ): string {
		if ( $listing_id <= 0 ) {
			return '';
		}

		return get_the_date( '' !== $format ? $format : get_option( 'date_format' ), $listing_id ) ?: '';
	}

	/**
	 * Get listing views count.
	 *
	 * @param int $listing_id Listing id.
	 * @return int
	 */
	public function get_listing_views_count( int $listing_id ): int {
		if ( $listing_id <= 0 ) {
			return 0;
		}

		if ( function_exists( 'directorist_get_listing_views_count' ) ) {
			return absint( directorist_get_listing_views_count( $listing_id ) );
		}

		return absint( get_post_meta( $listing_id, '_atbdp_post_views_count', true ) );
	}

	/**
	 * Get the current listing author avatar URL.
	 *
	 * @param int $listing_id Listing id.
	 * @param int $size Avatar size.
	 * @return string
	 */
	public function get_listing_author_avatar_url( int $listing_id, int $size = 96 ): string {
		if ( $listing_id <= 0 ) {
			return '';
		}

		$author_id = absint( get_post_field( 'post_author', $listing_id ) );

		if ( $author_id <= 0 ) {
			return '';
		}

		return (string) get_avatar_url(
			$author_id,
			[
				'size' => max( 24, $size ),
			]
		);
	}

	/**
	 * Determine whether a listing is featured.
	 *
	 * @param int $listing_id Listing id.
	 * @return bool
	 */
	public function is_listing_featured( int $listing_id ): bool {
		if ( $listing_id <= 0 ) {
			return false;
		}

		if ( class_exists( '\\Directorist\\Helper' ) && method_exists( '\\Directorist\\Helper', 'is_featured' ) ) {
			return (bool) \Directorist\Helper::is_featured( $listing_id );
		}

		return (bool) get_post_meta( $listing_id, '_featured', true );
	}

	/**
	 * Determine whether a listing is popular.
	 *
	 * @param int $listing_id Listing id.
	 * @return bool
	 */
	public function is_listing_popular( int $listing_id ): bool {
		if ( $listing_id <= 0 ) {
			return false;
		}

		if ( class_exists( '\\Directorist\\Helper' ) && method_exists( '\\Directorist\\Helper', 'is_popular' ) ) {
			return (bool) \Directorist\Helper::is_popular( $listing_id );
		}

		return false;
	}

	/**
	 * Determine whether a listing should display the "new" badge.
	 *
	 * @param int $listing_id Listing id.
	 * @return bool
	 */
	public function is_listing_new( int $listing_id ): bool {
		if ( $listing_id <= 0 ) {
			return false;
		}

		if ( class_exists( '\\Directorist\\Helper' ) && method_exists( '\\Directorist\\Helper', 'is_new' ) ) {
			return (bool) \Directorist\Helper::is_new( $listing_id );
		}

		return false;
	}

	/**
	 * Determine whether the current user has favorited the listing.
	 *
	 * @param int $listing_id Listing id.
	 * @return bool
	 */
	public function is_listing_favorited_by_current_user( int $listing_id ): bool {
		if ( $listing_id <= 0 || ! is_user_logged_in() || ! function_exists( 'directorist_get_user_favorites' ) ) {
			return false;
		}

		return in_array( $listing_id, directorist_get_user_favorites( get_current_user_id() ), true );
	}

	/**
	 * Get normalized badge labels for the listing.
	 *
	 * @param int $listing_id Listing id.
	 * @return array<string,string>
	 */
	public function get_listing_badge_labels( int $listing_id ): array {
		$labels = [];

		if ( $this->is_listing_featured( $listing_id ) ) {
			$labels['featured'] = (string) get_directorist_option( 'featured_listing_title', __( 'Featured', 'directorist' ) );
		}

		if ( $this->is_listing_new( $listing_id ) ) {
			$labels['new'] = class_exists( '\\Directorist\\Helper' ) && method_exists( '\\Directorist\\Helper', 'new_badge_text' )
				? (string) \Directorist\Helper::new_badge_text()
				: (string) get_directorist_option( 'new_badge_text', __( 'New', 'directorist' ) );
		}

		if ( $this->is_listing_popular( $listing_id ) ) {
			$labels['popular'] = class_exists( '\\Directorist\\Helper' ) && method_exists( '\\Directorist\\Helper', 'popular_badge_text' )
				? (string) \Directorist\Helper::popular_badge_text()
				: (string) get_directorist_option( 'popular_badge_text', __( 'Popular', 'directorist' ) );
		}

		return $labels;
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
	 * Execute a callback within a listing post context.
	 *
	 * @template T
	 *
	 * @param int         $listing_id Listing id.
	 * @param callable():T $callback  Callback to execute.
	 * @return mixed
	 */
	public function with_listing_post_context( int $listing_id, callable $callback ) {
		$listing_post_type = $this->get_listing_post_type();
		$listing_post      = get_post( $listing_id );

		if ( ! ( $listing_post instanceof \WP_Post ) || $listing_post->post_type !== $listing_post_type ) {
			return $callback();
		}

		$previous_post = get_post();
		$did_switch    = ! ( $previous_post instanceof \WP_Post ) || (int) $previous_post->ID !== (int) $listing_post->ID;

		if ( $did_switch ) {
			$GLOBALS['post'] = $listing_post;
			setup_postdata( $listing_post );
		}

		try {
			return $callback();
		} finally {
			if ( ! $did_switch ) {
			} elseif ( $previous_post instanceof \WP_Post ) {
				$GLOBALS['post'] = $previous_post;
				setup_postdata( $previous_post );
			} else {
				wp_reset_postdata();
			}
		}
	}

	/**
	 * Ensure Directorist single-listing assets are loaded.
	 *
	 * @param string $template Optional template key for conditional scripts.
	 * @return void
	 */
	public function ensure_single_listing_assets( string $template = '' ): void {
		if ( ! class_exists( '\\Directorist\\Asset_Loader\\Asset_Loader' ) ) {
			return;
		}

		if ( method_exists( '\\Directorist\\Asset_Loader\\Asset_Loader', 'register_scripts' ) ) {
			\Directorist\Asset_Loader\Asset_Loader::register_scripts();
		}

		if ( method_exists( '\\Directorist\\Asset_Loader\\Asset_Loader', 'enqueue_styles' ) ) {
			\Directorist\Asset_Loader\Asset_Loader::enqueue_styles();
		}

		if ( '' !== $template && method_exists( '\\Directorist\\Asset_Loader\\Asset_Loader', 'load_template_scripts' ) ) {
			\Directorist\Asset_Loader\Asset_Loader::load_template_scripts( $template );
		}

		if ( method_exists( '\\Directorist\\Asset_Loader\\Asset_Loader', 'enqueue_single_listing_scripts' ) ) {
			\Directorist\Asset_Loader\Asset_Loader::enqueue_single_listing_scripts();
		}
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
	 * Get header widget configuration from the Directorist single listing model.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $key Widget key.
	 * @param string $group Header placeholder group.
	 * @param string $subgroup Header placeholder subgroup.
	 * @return array<string,mixed>
	 */
	public function get_single_listing_header_widget( int $listing_id, string $key, string $group, string $subgroup ): array {
		$listing = $this->get_single_listing_instance( $listing_id );

		if ( ! $listing || ! method_exists( $listing, 'listing_header' ) ) {
			return [];
		}

		$widget_data = $listing->listing_header( $key, $group, $subgroup );

		return is_array( $widget_data ) ? $widget_data : [];
	}

	/**
	 * Get section configuration from the Directorist single listing model.
	 *
	 * @param int    $listing_id Listing id.
	 * @param string $widget_name Section widget name.
	 * @return array<string,mixed>
	 */
	public function get_single_listing_section_data( int $listing_id, string $widget_name ): array {
		$listing = $this->get_single_listing_instance( $listing_id );

		if ( ! $listing || ! is_array( $listing->content_data ?? null ) ) {
			return [];
		}

		foreach ( $listing->content_data as $section_data ) {
			if ( ! is_array( $section_data ) ) {
				continue;
			}

			if ( $widget_name === sanitize_key( (string) ( $section_data['widget_name'] ?? '' ) ) ) {
				return $section_data;
			}
		}

		return [];
	}

	/**
	 * Resolve related listing ids for a single listing section configuration.
	 *
	 * @param int                 $listing_id Listing id.
	 * @param array<string,mixed> $section_data Related listings section config.
	 * @return array<int,int>
	 */
	public function get_related_listing_ids( int $listing_id, array $section_data = [] ): array {
		$listing = $this->get_single_listing_instance( $listing_id );

		if ( ! $listing || ! method_exists( $listing, 'get_related_listings' ) ) {
			return [];
		}

		$related_collection = $this->with_listing_post_context(
			$listing_id,
			static function () use ( $listing, $section_data ) {
				return $listing->get_related_listings( $section_data );
			}
		);

		if ( ! is_object( $related_collection ) || ! method_exists( $related_collection, 'post_ids' ) ) {
			return [];
		}

		$related_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', (array) $related_collection->post_ids() )
				)
			)
		);

		return array_values(
			array_diff( $related_ids, [ $listing_id ] )
		);
	}

	/**
	 * Render a Directorist single section template.
	 *
	 * @param int                 $listing_id Listing id.
	 * @param array<string,mixed> $section_data Section config.
	 * @return string
	 */
	public function render_single_listing_section( int $listing_id, array $section_data ): string {
		$listing = $this->get_single_listing_instance( $listing_id );

		if ( ! $listing ) {
			return '';
		}

		return (string) $this->with_listing_post_context(
			$listing_id,
			static function () use ( $listing, $section_data ): string {
				ob_start();
				$listing->section_template( $section_data );

				return trim( (string) ob_get_clean() );
			}
		);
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

		return (string) $this->with_listing_post_context(
			$listing_id,
			static function () use ( $listing, $field_data ): string {
				ob_start();
				$listing->field_template( $field_data );

				return trim( (string) ob_get_clean() );
			}
		);
	}
}
