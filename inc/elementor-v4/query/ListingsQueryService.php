<?php
/**
 * Listing query service.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Query;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Context\EditorContext;
use DirectoristElementor\Traits\Singleton;

class ListingsQueryService {
	use Singleton;

	/**
	 * Build preview listing ids from widget settings.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param int                 $limit Max results.
	 * @param string              $instance_id Runtime instance id.
	 * @return array<int,int>
	 */
	public function resolve_preview_listing_ids( array $settings = [], int $limit = 3, string $instance_id = '' ): array {
		$result = $this->query_listings( $settings, max( 1, $limit ), $instance_id );

		return $result['ids'];
	}

	/**
	 * Query listing ids with Directorist_Listings as the primary runtime.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @param int|null            $limit Optional hard limit.
	 * @param string              $instance_id Runtime instance id.
	 * @return array<string,mixed>
	 */
	public function query_listings( array $settings = [], ?int $limit = null, string $instance_id = '' ): array {
		$query_args       = QueryArgsBuilder::get_instance()->build( $settings );
		$query_args       = $this->apply_default_template_context( $query_args );
		$directorist_atts = $this->build_directorist_atts( $query_args, $instance_id, $limit );
		$controller       = $this->create_directorist_controller( $directorist_atts );

		if ( $controller ) {
			return $this->normalize_directorist_result( $controller, $query_args, $directorist_atts, $instance_id );
		}

		return $this->query_listings_fallback( $query_args, $settings, $limit, $instance_id, $directorist_atts );
	}

	/**
	 * Apply archive/theme-builder context to default queries.
	 *
	 * @param array<string,mixed> $query_args Normalized query args.
	 * @return array<string,mixed>
	 */
	protected function apply_default_template_context( array $query_args ): array {
		if (
			'default' !== (string) ( $query_args['query_mode'] ?? 'default' ) ||
			EditorContext::get_instance()->is_editor_request()
		) {
			return $query_args;
		}

		$queried_object = get_queried_object();

		if ( ! $queried_object instanceof \WP_Term ) {
			return $query_args;
		}

		$bridge = DirectoristBridge::get_instance();

		switch ( $queried_object->taxonomy ) {
			case $bridge->get_directory_taxonomy():
				$query_args['directory_type_ids']     = [ (int) $queried_object->term_id ];
				$query_args['default_directory_type'] = (int) $queried_object->term_id;
				break;

			case $bridge->get_category_taxonomy():
				$query_args['category'] = [ (int) $queried_object->term_id ];
				break;

			case $bridge->get_location_taxonomy():
				$query_args['location'] = [ (int) $queried_object->term_id ];
				break;

			case $bridge->get_tag_taxonomy():
				$query_args['tag'] = [ (int) $queried_object->term_id ];
				break;
		}

		return $query_args;
	}

	/**
	 * Build the Directorist listings atts array from normalized widget settings.
	 *
	 * @param array<string,mixed> $query_args Normalized query args.
	 * @param string              $instance_id Runtime instance id.
	 * @param int|null            $limit Optional hard limit.
	 * @return array<string,mixed>
	 */
	protected function build_directorist_atts( array $query_args, string $instance_id = '', ?int $limit = null ): array {
		$posts_per_page       = null !== $limit ? max( 1, $limit ) : (int) $query_args['listings_per_page'];
		$directory_type_ids   = array_values( array_map( 'absint', (array) ( $query_args['directory_type_ids'] ?? [] ) ) );
		$directory_type_slugs = $this->resolve_term_slugs( $directory_type_ids, DirectoristBridge::get_instance()->get_directory_taxonomy() );
		$category_slugs       = $this->resolve_term_slugs( (array) ( $query_args['category'] ?? [] ), DirectoristBridge::get_instance()->get_category_taxonomy() );
		$location_slugs       = $this->resolve_term_slugs( (array) ( $query_args['location'] ?? [] ), DirectoristBridge::get_instance()->get_location_taxonomy() );
		$tag_slugs            = $this->resolve_term_slugs( (array) ( $query_args['tag'] ?? [] ), DirectoristBridge::get_instance()->get_tag_taxonomy() );
		$atts                 = [
			'view'                => (string) ( $query_args['view'] ?? 'grid' ),
			'columns'             => $this->resolve_column_width( (int) ( $query_args['columns'] ?? 3 ) ),
			'listings_per_page'   => $posts_per_page,
			'orderby'             => (string) ( $query_args['orderby'] ?? 'date' ),
			'order'               => (string) ( $query_args['order'] ?? 'DESC' ),
			'pagination_type'     => (string) ( $query_args['pagination_type'] ?? 'numbered' ),
			'featured_only'       => ! empty( $query_args['featured_only'] ) ? 'yes' : '',
			'popular_only'        => ! empty( $query_args['popular_only'] ) ? 'yes' : '',
			'logged_in_user_only' => ! empty( $query_args['logged_in_user_only'] ) ? 'yes' : '',
			'_current_page'       => 'search_result',
		];

		if ( '' !== $instance_id ) {
			$atts['instance_id'] = $instance_id;
		}

		if ( ! empty( $directory_type_slugs ) ) {
			$atts['directory_type'] = implode( ',', $directory_type_slugs );
		}

		if ( ! empty( $query_args['default_directory_type'] ) ) {
			$atts['default_directory_type'] = absint( $query_args['default_directory_type'] );
		}

		if (
			'custom' === (string) ( $query_args['query_mode'] ?? 'default' ) &&
			'selective' === (string) ( $query_args['query_type'] ?? 'regular' ) &&
			! empty( $query_args['ids'] )
		) {
			$atts['ids'] = implode( ',', array_map( 'absint', (array) $query_args['ids'] ) );
		} else {
			if ( ! empty( $category_slugs ) ) {
				$atts['category'] = implode( ',', $category_slugs );
			}

			if ( ! empty( $location_slugs ) ) {
				$atts['location'] = implode( ',', $location_slugs );
			}

			if ( ! empty( $tag_slugs ) ) {
				$atts['tag'] = implode( ',', $tag_slugs );
			}
		}

		return $atts;
	}

	/**
	 * Instantiate the Directorist listings controller when available.
	 *
	 * @param array<string,mixed> $directorist_atts Controller atts.
	 * @return object|null
	 */
	protected function create_directorist_controller( array $directorist_atts ) {
		$class_name = '\\Directorist\\Directorist_Listings';

		if ( ! class_exists( $class_name ) ) {
			return null;
		}

		return new $class_name( $directorist_atts, 'listing' );
	}

	/**
	 * Normalize the controller result into the plugin runtime shape.
	 *
	 * @param object              $controller Directorist listings controller.
	 * @param array<string,mixed> $query_args Normalized query args.
	 * @param array<string,mixed> $directorist_atts Controller atts.
	 * @param string              $instance_id Runtime instance id.
	 * @return array<string,mixed>
	 */
	protected function normalize_directorist_result( $controller, array $query_args, array $directorist_atts, string $instance_id = '' ): array {
		$active_directory    = $this->resolve_active_directory_type_id( $query_args, $controller );
		$directory_type_ids  = array_values( array_map( 'absint', (array) ( $query_args['directory_type_ids'] ?? [] ) ) );
		$directory_taxonomy  = DirectoristBridge::get_instance()->get_directory_taxonomy();
		$directory_type_slugs = $this->resolve_term_slugs( $directory_type_ids, $directory_taxonomy );
		$category_slugs      = $this->resolve_term_slugs( (array) ( $query_args['category'] ?? [] ), DirectoristBridge::get_instance()->get_category_taxonomy() );
		$location_slugs      = $this->resolve_term_slugs( (array) ( $query_args['location'] ?? [] ), DirectoristBridge::get_instance()->get_location_taxonomy() );
		$tag_slugs           = $this->resolve_term_slugs( (array) ( $query_args['tag'] ?? [] ), DirectoristBridge::get_instance()->get_tag_taxonomy() );

		if ( $active_directory > 0 && empty( $directory_type_ids ) ) {
			$directory_type_ids   = [ $active_directory ];
			$directory_type_slugs = $this->resolve_term_slugs( $directory_type_ids, $directory_taxonomy );
		}

		$controller->options['pagination_type'] = (string) ( $query_args['pagination_type'] ?? 'numbered' );

		if ( $active_directory > 0 ) {
			$controller->directory_type_id    = $active_directory;
			$controller->current_listing_type = method_exists( $controller, 'get_current_listing_type' )
				? (int) $controller->get_current_listing_type()
				: $active_directory;
			$controller->atts['directory_type_id']    = $active_directory;
			$controller->atts['default_directory_type'] = $active_directory;
		}

		if ( ! empty( $directory_type_slugs ) ) {
			$controller->atts['directory_type']     = implode( ',', $directory_type_slugs );
			$controller->atts['directory_type_ids'] = implode( ',', $directory_type_ids );
		}

		if ( ! empty( $category_slugs ) ) {
			$controller->atts['category'] = implode( ',', $category_slugs );
		}

		if ( ! empty( $location_slugs ) ) {
			$controller->atts['location'] = implode( ',', $location_slugs );
		}

		if ( ! empty( $tag_slugs ) ) {
			$controller->atts['tag'] = implode( ',', $tag_slugs );
		}

		if ( ! empty( $query_args['ids'] ) ) {
			$controller->atts['ids'] = implode( ',', array_map( 'absint', (array) $query_args['ids'] ) );
		}

		if ( '' !== $instance_id ) {
			$controller->atts['instance_id'] = $instance_id;
		}

		$controller->atts['_current_page']       = 'search_result';
		$controller->atts['view']                = (string) ( $directorist_atts['view'] ?? 'grid' );
		$controller->atts['columns']             = (int) ( $directorist_atts['columns'] ?? 4 );
		$controller->atts['listings_columns']    = (int) ( $query_args['columns'] ?? 3 );
		$controller->atts['listings_per_page']   = (int) ( $directorist_atts['listings_per_page'] ?? 6 );
		$controller->atts['orderby']             = (string) ( $query_args['orderby'] ?? 'date' );
		$controller->atts['order']               = (string) ( $query_args['order'] ?? 'DESC' );
		$controller->atts['pagination_type']     = (string) ( $query_args['pagination_type'] ?? 'numbered' );
		$controller->atts['featured_only']       = ! empty( $query_args['featured_only'] ) ? 'yes' : '';
		$controller->atts['popular_only']        = ! empty( $query_args['popular_only'] ) ? 'yes' : '';
		$controller->atts['logged_in_user_only'] = ! empty( $query_args['logged_in_user_only'] ) ? 'yes' : '';
		$controller->atts['query_mode']          = (string) ( $query_args['query_mode'] ?? 'default' );
		$controller->atts['query_type']          = (string) ( $query_args['query_type'] ?? 'regular' );
		$controller->atts['directorist_elementor_source'] = 'listings-loop';

		$query_results = isset( $controller->query_results ) && is_object( $controller->query_results )
			? $controller->query_results
			: null;
		$listing_ids   = method_exists( $controller, 'post_ids' ) ? (array) $controller->post_ids() : [];

		return [
			'ids'                      => array_values( array_map( 'absint', $listing_ids ) ),
			'total'                    => (int) ( $query_results?->total ?? 0 ),
			'max_pages'                => (int) ( $query_results?->total_pages ?? 1 ),
			'current_page'             => (int) ( $query_results?->current_page ?? 1 ),
			'query_args'               => $query_args,
			'directorist_atts'         => $directorist_atts,
			'data_atts'                => is_array( $controller->atts ) ? $controller->atts : [],
			'query_state'              => $this->build_query_state( $query_args, $active_directory ),
			'active_directory_type_id' => $active_directory,
			'active_view'              => (string) ( $directorist_atts['view'] ?? 'grid' ),
			'controller'               => $controller,
		];
	}

	/**
	 * Query listing ids with a lightweight WP_Query fallback.
	 *
	 * @param array<string,mixed> $directorist_args Normalized Directorist args.
	 * @param array<string,mixed> $settings Raw widget settings.
	 * @param int|null            $limit Optional hard limit.
	 * @param string              $instance_id Runtime instance id.
	 * @param array<string,mixed> $directorist_atts Controller atts.
	 * @return array<string,mixed>
	 */
	protected function query_listings_fallback(
		array $directorist_args,
		array $settings = [],
		?int $limit = null,
		string $instance_id = '',
		array $directorist_atts = []
	): array {
		$post_type      = DirectoristBridge::get_instance()->get_listing_post_type();
		$posts_per_page = null !== $limit ? max( 1, $limit ) : (int) $directorist_args['listings_per_page'];
		$query_args     = [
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
		$active_directory = absint( $directorist_args['default_directory_type'] ?? 0 );

		$data_atts = array_merge(
			$directorist_atts,
			[
				'listings_columns'             => (int) ( $directorist_args['columns'] ?? 3 ),
				'directorist_elementor_source' => 'listings-loop',
			]
		);

		if ( '' !== $instance_id ) {
			$data_atts['instance_id'] = $instance_id;
		}

		return [
			'ids'                      => array_values( array_map( 'absint', $query->posts ) ),
			'total'                    => (int) $query->found_posts,
			'max_pages'                => (int) $query->max_num_pages,
			'current_page'             => (int) max( 1, $query->get( 'paged', 1 ) ),
			'query_args'               => $directorist_args,
			'directorist_atts'         => $directorist_atts,
			'data_atts'                => $data_atts,
			'query_state'              => $this->build_query_state( $directorist_args, $active_directory ),
			'active_directory_type_id' => $active_directory,
			'active_view'              => (string) ( $directorist_args['view'] ?? 'grid' ),
			'controller'               => null,
			'wp_query'                 => $query,
		];
	}

	/**
	 * Build runtime query state for JS and child widgets.
	 *
	 * @param array<string,mixed> $query_args Normalized query args.
	 * @param int                 $active_directory Active directory type id.
	 * @return array<string,mixed>
	 */
	protected function build_query_state( array $query_args, int $active_directory ): array {
		return [
			'queryMode'              => (string) ( $query_args['query_mode'] ?? 'default' ),
			'queryType'              => (string) ( $query_args['query_type'] ?? 'regular' ),
			'directoryTypeIds'       => array_values( array_map( 'absint', (array) ( $query_args['directory_type_ids'] ?? [] ) ) ),
			'defaultDirectoryTypeId' => $active_directory,
			'view'                   => (string) ( $query_args['view'] ?? 'grid' ),
			'columns'                => (int) ( $query_args['columns'] ?? 3 ),
			'listingsPerPage'        => (int) ( $query_args['listings_per_page'] ?? 6 ),
			'paginationType'         => (string) ( $query_args['pagination_type'] ?? 'numbered' ),
			'featuredOnly'           => ! empty( $query_args['featured_only'] ),
			'popularOnly'            => ! empty( $query_args['popular_only'] ),
			'loggedInUserOnly'       => ! empty( $query_args['logged_in_user_only'] ),
			'listingIds'             => array_values( array_map( 'absint', (array) ( $query_args['ids'] ?? [] ) ) ),
			'categoryIds'            => array_values( array_map( 'absint', (array) ( $query_args['category'] ?? [] ) ) ),
			'locationIds'            => array_values( array_map( 'absint', (array) ( $query_args['location'] ?? [] ) ) ),
			'tagIds'                 => array_values( array_map( 'absint', (array) ( $query_args['tag'] ?? [] ) ) ),
		];
	}

	/**
	 * Resolve the active directory type for the current controller state.
	 *
	 * @param array<string,mixed> $query_args Normalized query args.
	 * @param object              $controller Directorist listings controller.
	 * @return int
	 */
	protected function resolve_active_directory_type_id( array $query_args, $controller ): int {
		$active_directory = absint( $query_args['default_directory_type'] ?? 0 );

		if ( $active_directory <= 0 && ! empty( $controller->current_listing_type ) ) {
			$active_directory = absint( $controller->current_listing_type );
		}

		if ( $active_directory <= 0 && ! empty( $query_args['directory_type_ids'][0] ) ) {
			$active_directory = absint( $query_args['directory_type_ids'][0] );
		}

		if ( $active_directory <= 0 && function_exists( 'directorist_get_default_directory' ) ) {
			$active_directory = absint( directorist_get_default_directory() );
		}

		return $active_directory;
	}

	/**
	 * Resolve term slugs from a taxonomy/id list pair.
	 *
	 * @param array<int,mixed> $term_ids Term ids.
	 * @param string           $taxonomy Taxonomy name.
	 * @return array<int,string>
	 */
	protected function resolve_term_slugs( array $term_ids, string $taxonomy ): array {
		$resolved_slugs = [];

		foreach ( array_values( array_map( 'absint', $term_ids ) ) as $term_id ) {
			if ( $term_id <= 0 ) {
				continue;
			}

			$term = get_term( $term_id, $taxonomy );

			if ( $term instanceof \WP_Term && '' !== (string) $term->slug ) {
				$resolved_slugs[] = (string) $term->slug;
			}
		}

		return array_values( array_unique( $resolved_slugs ) );
	}

	/**
	 * Convert requested grid columns into Directorist column-width values.
	 *
	 * @param int $columns Requested columns count.
	 * @return int
	 */
	protected function resolve_column_width( int $columns ): int {
		$columns = max( 1, min( 4, $columns ) );

		return max( 1, (int) round( 12 / $columns ) );
	}
}
