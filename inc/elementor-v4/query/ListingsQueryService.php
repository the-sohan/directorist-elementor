<?php
/**
 * Listing query service.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Query;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\Traits\Singleton;

class ListingsQueryService {
	use Singleton;

	/**
	 * Build preview listing ids from widget settings.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param int                 $limit Max results.
	 * @return array<int,int>
	 */
	public function resolve_preview_listing_ids( array $settings = [], int $limit = 3 ): array {
		$result = $this->query_listings( $settings, max( 1, $limit ) );

		return $result['ids'];
	}

	/**
	 * Query listing ids with a lightweight WP_Query fallback.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param int|null            $limit Optional hard limit.
	 * @return array<string,mixed>
	 */
	public function query_listings( array $settings = [], ?int $limit = null ): array {
		$directorist_args = QueryArgsBuilder::get_instance()->build( $settings );
		$post_type        = DirectoristBridge::get_instance()->get_listing_post_type();
		$posts_per_page   = null !== $limit ? max( 1, $limit ) : (int) $directorist_args['listings_per_page'];

		$query_args = [
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => $posts_per_page,
			'orderby'                => 'rand' === $directorist_args['orderby'] ? 'rand' : $directorist_args['orderby'],
			'order'                  => $directorist_args['order'],
			'fields'                 => 'ids',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => true,
		];

		if ( 'selective' === $directorist_args['query_type'] && ! empty( $directorist_args['ids'] ) ) {
			$query_args['post__in'] = $directorist_args['ids'];
			$query_args['orderby']  = 'post__in';
		}

		$tax_query = [];

		if ( ! empty( $directorist_args['directory_type_ids'] ) ) {
			$tax_query[] = [
				'taxonomy' => DirectoristBridge::get_instance()->get_directory_taxonomy(),
				'field'    => 'term_id',
				'terms'    => $directorist_args['directory_type_ids'],
			];
		}

		if ( ! empty( $directorist_args['category'] ) ) {
			$tax_query[] = [
				'taxonomy' => DirectoristBridge::get_instance()->get_category_taxonomy(),
				'field'    => 'term_id',
				'terms'    => $directorist_args['category'],
			];
		}

		if ( ! empty( $directorist_args['location'] ) ) {
			$tax_query[] = [
				'taxonomy' => DirectoristBridge::get_instance()->get_location_taxonomy(),
				'field'    => 'term_id',
				'terms'    => $directorist_args['location'],
			];
		}

		if ( ! empty( $directorist_args['tag'] ) ) {
			$tax_query[] = [
				'taxonomy' => DirectoristBridge::get_instance()->get_tag_taxonomy(),
				'field'    => 'term_id',
				'terms'    => $directorist_args['tag'],
			];
		}

		if ( ! empty( $tax_query ) ) {
			$query_args['tax_query'] = $tax_query;
		}

		/**
		 * Filters the fallback WP_Query args used by the Elementor scaffold.
		 *
		 * @param array<string,mixed> $query_args       WP_Query args.
		 * @param array<string,mixed> $directorist_args Normalized Directorist args.
		 * @param array<string,mixed> $settings         Raw widget settings.
		 */
		$query_args = (array) apply_filters( 'directorist_elementor/listings_query_args', $query_args, $directorist_args, $settings );

		$query = new \WP_Query( $query_args );

		return [
			'ids'          => array_values( array_map( 'absint', $query->posts ) ),
			'total'        => (int) $query->found_posts,
			'max_pages'    => (int) $query->max_num_pages,
			'query_args'   => $directorist_args,
			'wp_query'     => $query,
		];
	}
}
