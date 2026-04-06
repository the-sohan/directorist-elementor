<?php
/**
 * Directorist theme builder integration.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\ThemeBuilder;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\ThemeBuilder\Conditions\DirectoristListingArchiveCondition;
use DirectoristElementor\ElementorV4\ThemeBuilder\Conditions\DirectoristListingCondition;
use DirectoristElementor\ElementorV4\ThemeBuilder\Documents\DirectorySingleListing;
use DirectoristElementor\ElementorV4\ThemeBuilder\Documents\ListingCategoryArchive;
use DirectoristElementor\ElementorV4\ThemeBuilder\Documents\ListingLocationArchive;
use DirectoristElementor\ElementorV4\ThemeBuilder\Documents\ListingTagArchive;
use DirectoristElementor\ElementorV4\ThemeBuilder\Documents\SingleListing;
use DirectoristElementor\Traits\Singleton;

class ThemeBuilderSupport {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		if ( ! $this->is_available() ) {
			return;
		}

		add_action( 'elementor/documents/register', [ $this, 'register_documents' ] );
		add_action( 'elementor/theme/register_conditions', [ $this, 'register_conditions' ] );
		add_filter( 'elementor_pro/utils/get_public_post_types', [ $this, 'register_listing_post_type' ] );
		add_filter( 'elementor-pro/site-editor/data/template', [ $this, 'filter_site_editor_template_data' ] );
	}

	/**
	 * Check whether Elementor Theme Builder is available.
	 *
	 * @return bool
	 */
	protected function is_available(): bool {
		return class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' );
	}

	/**
	 * Ensure Directorist listing post type is exposed to Theme Builder helpers.
	 *
	 * @param array<string,string> $post_types Public post types.
	 * @return array<string,string>
	 */
	public function register_listing_post_type( array $post_types ): array {
		$post_type_object = get_post_type_object( DirectoristBridge::get_instance()->get_listing_post_type() );

		if ( $post_type_object ) {
			$post_types[ $post_type_object->name ] = (string) ( $post_type_object->labels->singular_name ?? $post_type_object->label );
		}

		return $post_types;
	}

	/**
	 * Register the Directorist single-listing theme document.
	 *
	 * @param object $documents_manager Elementor documents manager.
	 * @return void
	 */
	public function register_documents( $documents_manager ): void {
		if ( ! is_object( $documents_manager ) || ! method_exists( $documents_manager, 'register_document_type' ) ) {
			return;
		}

		$documents_manager->register_document_type( SingleListing::get_type(), SingleListing::class );
		$this->register_directory_single_documents( $documents_manager );
		$documents_manager->register_document_type( ListingCategoryArchive::get_type(), ListingCategoryArchive::class );
		$documents_manager->register_document_type( ListingLocationArchive::get_type(), ListingLocationArchive::class );
		$documents_manager->register_document_type( ListingTagArchive::get_type(), ListingTagArchive::class );
	}

	/**
	 * Register Directorist Theme Builder conditions.
	 *
	 * @param object $conditions_manager Elementor Theme Builder conditions manager.
	 * @return void
	 */
	public function register_conditions( $conditions_manager ): void {
		if ( ! is_object( $conditions_manager ) || ! method_exists( $conditions_manager, 'get_condition' ) ) {
			return;
		}

		$general_condition = $conditions_manager->get_condition( 'general' );

		if ( ! $general_condition || ! method_exists( $general_condition, 'register_sub_condition' ) ) {
			return;
		}

		if ( ! $conditions_manager->get_condition( DirectoristListingCondition::NAME ) ) {
			$general_condition->register_sub_condition( new DirectoristListingCondition() );
		}

		if ( ! $conditions_manager->get_condition( DirectoristListingArchiveCondition::NAME ) ) {
			$general_condition->register_sub_condition( new DirectoristListingArchiveCondition() );
		}
	}

	/**
	 * Register one Theme Builder single-template document type per directory.
	 *
	 * @param object $documents_manager Elementor documents manager.
	 * @return void
	 */
	protected function register_directory_single_documents( $documents_manager ): void {
		$directory_terms = get_terms(
			[
				'taxonomy'   => DirectoristBridge::get_instance()->get_directory_taxonomy(),
				'hide_empty' => false,
			]
		);

		if ( is_wp_error( $directory_terms ) || empty( $directory_terms ) ) {
			return;
		}

		foreach ( $directory_terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$class_name = $this->ensure_directory_single_document_class( $term );

			if ( '' === $class_name ) {
				continue;
			}

			$type = 'directorist-single-listing-directory-' . absint( $term->term_id );
			$documents_manager->register_document_type( $type, $class_name );
		}
	}

	/**
	 * Ensure the runtime class exists for a directory-specific single template.
	 *
	 * @param \WP_Term $term Directory term.
	 * @return string
	 */
	protected function ensure_directory_single_document_class( \WP_Term $term ): string {
		$class_name = __NAMESPACE__ . '\\Documents\\SingleListingDirectory_' . absint( $term->term_id );

		if ( ! class_exists( $class_name ) ) {
			eval( 'namespace ' . __NAMESPACE__ . '\\Documents; class SingleListingDirectory_' . absint( $term->term_id ) . ' extends \\DirectoristElementor\\ElementorV4\\ThemeBuilder\\Documents\\DirectorySingleListing {}' );
		}

		if ( ! class_exists( $class_name ) ) {
			return '';
		}

		DirectorySingleListing::register_directory_config(
			$class_name,
			[
				'type'              => 'directorist-single-listing-directory-' . absint( $term->term_id ),
				'title'             => sprintf(
					/* translators: %s: Directory type name. */
					esc_html__( 'Single Listing: %s', 'directorist-elementor' ),
					$term->name
				),
				'plural_title'      => sprintf(
					/* translators: %s: Directory type name. */
					esc_html__( 'Single Listings: %s', 'directorist-elementor' ),
					$term->name
				),
				'directory_type_id' => absint( $term->term_id ),
			]
		);

		return $class_name;
	}

	/**
	 * Replace opaque condition instance ids with human-readable Directorist term
	 * labels inside the Site Editor template cards.
	 *
	 * Directory-scoped single templates also hide the instances footer because
	 * their condition is intrinsic to the document type.
	 *
	 * @param array<string,mixed> $data Normalized Site Editor template payload.
	 * @return array<string,mixed>
	 */
	public function filter_site_editor_template_data( array $data ): array {
		if ( ! empty( $data['type'] ) && 0 === strpos( (string) $data['type'], 'directorist-single-listing-directory-' ) ) {
			$data['showInstances'] = false;
		}

		if ( empty( $data['conditions'] ) || ! is_array( $data['conditions'] ) ) {
			return $data;
		}

		$instances = is_array( $data['instances'] ?? null ) ? $data['instances'] : [];

		foreach ( $data['conditions'] as $condition ) {
			if ( ! is_array( $condition ) ) {
				continue;
			}

			$instance_key = sanitize_key( (string) ( $condition['sub'] ?? $condition['name'] ?? '' ) );
			$instance_label = $this->resolve_site_editor_condition_label( $condition );

			if ( '' === $instance_key || '' === $instance_label ) {
				continue;
			}

			$instances[ $instance_key ] = $instance_label;
		}

		if ( ! empty( $instances ) ) {
			$data['instances'] = $instances;
		}

		return $data;
	}

	/**
	 * Resolve a human-readable Site Editor instance label.
	 *
	 * @param array<string,mixed> $condition Parsed condition payload.
	 * @return string
	 */
	protected function resolve_site_editor_condition_label( array $condition ): string {
		$sub_name = sanitize_key( (string) ( $condition['sub'] ?? '' ) );
		$sub_id   = absint( $condition['subId'] ?? 0 );

		if ( $sub_id <= 0 ) {
			return '';
		}

		switch ( $sub_name ) {
			case 'directorist_listing_directory':
				return $this->build_term_condition_label(
					$sub_id,
					DirectoristBridge::get_instance()->get_directory_taxonomy(),
					__( 'In Directory Type', 'directorist-elementor' )
				);

			case 'directorist_listing_category_archive':
				return $this->build_term_condition_label(
					$sub_id,
					DirectoristBridge::get_instance()->get_category_taxonomy(),
					__( 'In Listing Category', 'directorist-elementor' )
				);

			case 'directorist_listing_location_archive':
				return $this->build_term_condition_label(
					$sub_id,
					DirectoristBridge::get_instance()->get_location_taxonomy(),
					__( 'In Listing Location', 'directorist-elementor' )
				);

			case 'directorist_listing_tag_archive':
				return $this->build_term_condition_label(
					$sub_id,
					DirectoristBridge::get_instance()->get_tag_taxonomy(),
					__( 'In Listing Tag', 'directorist-elementor' )
				);
		}

		return '';
	}

	/**
	 * Build an instance label from a term id and taxonomy.
	 *
	 * @param int    $term_id Term id.
	 * @param string $taxonomy Taxonomy slug.
	 * @param string $prefix Label prefix.
	 * @return string
	 */
	protected function build_term_condition_label( int $term_id, string $taxonomy, string $prefix ): string {
		if ( $term_id <= 0 || '' === $taxonomy ) {
			return '';
		}

		$term = get_term( $term_id, $taxonomy );

		if ( ! $term instanceof \WP_Term ) {
			return '';
		}

		return sprintf( '%1$s: %2$s', $prefix, $term->name );
	}
}
