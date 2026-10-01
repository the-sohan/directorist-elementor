<?php
/**
 * Semantic relationships for the launch Elementor surface.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment -- Compact immutable semantic manifest.

/** Native managers own controls and defaults; this map owns bounded relationships. */
final class ElementorSemanticManifest {
	public const REVISION = 'p5-08-v1';

	public static function document_kinds(): array {
		return array( 'page', 'template:single_listing', 'template:archive_listing', 'template:taxonomy_category', 'template:taxonomy_location', 'template:taxonomy_tag', 'template:author_listing', 'template:home_search' );
	}

	/** Selected native identities. No control schema or default is stored here. */
	public static function identities(): array {
		$core        = array( 'container', 'heading', 'text-editor', 'image' );
		$composition = array( 'directorist_listings_loop', 'directorist_homepage_search_loop', 'directorist_listing_card_template', 'directorist_listings_header', 'directorist_listings_search', 'directorist_listings_filters', 'directorist_listings_pagination', 'directorist_homepage_search', 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button' );
		$preset      = array( 'title', 'thumbnail', 'excerpt', 'pricing', 'address', 'category', 'location', 'phone', 'phone_two', 'email', 'website', 'zip_code', 'posted_date', 'rating' );
		$primitive   = array( 'text', 'textarea', 'number', 'select', 'radio', 'checkbox', 'date', 'time', 'url', 'color' );
		$single      = array( 'directorist_single_listing_description', 'directorist_single_listing_tag' );
		return array_values(
			array_unique(
				array_merge(
					$core,
					$composition,
					array_map( static fn( string $name ): string => 'directorist_listing_card_' . $name, $preset ),
					array_map( static fn( string $name ): string => 'directorist_listing_card_custom_' . $name, $primitive ),
					$single
				)
			)
		);
	}

	public static function element_identities(): array {
		return array( 'container', 'directorist_listings_loop', 'directorist_homepage_search_loop', 'directorist_listing_card_template', 'directorist_listings_search', 'directorist_homepage_search' );
	}

	/** Semantic roles for one selected identity and one exact document request. */
	public static function describe( string $identity, string $document_kind, ?object $directory ): array {
		$core = in_array( $identity, array( 'container', 'heading', 'text-editor', 'image' ), true );
		$map  = array(
			'source_provider_id'   => $core ? 'elementor/core' : 'directorist-elementor',
			'declared_context'     => array(),
			'semantic_rule_refs'   => $core ? array( 'rule:elementor-native-containment' ) : array( 'rule:directorist-elementor-context' ),
			'resolver_refs'        => array(),
			'slots'                => array(),
			'dependencies'         => $core ? array() : array(
				'directorist/core'      => '>=8.9.4',
				'directorist-elementor' => '>=1.0.0 <2.0.0',
			),
			'directory_fields'     => array(),
			'unsupported_controls' => array(),
			'controls'             => array(),
		);
		if ( 'template:archive_listing' === $document_kind ) {
			$map['semantic_rule_refs'][]      = 'rule:configured-listings-page';
			$map['semantic_rule_refs'][]      = 'rule:plain-page-template-assignment-inapplicable';
			$map['controls']['assignment']    = 'inapplicable';
			$map['controls']['page_resolver'] = 'resolver:directorist-listings-page';
		}
		if ( $core ) {
			if ( 'container' === $identity ) {
				$map['slots'][] = 'elements';
			}
			if ( 'image' === $identity ) {
				$map['semantic_rule_refs'][]   = 'rule:existing-authorized-attachment-only';
				$map['resolver_refs'][]        = 'resolver:wordpress-attachment';
				$map['unsupported_controls'][] = 'generated-or-imported-media';
			}
			return $map;
		}

		$map['controls'] = array_replace(
			$map['controls'],
			array(
				'responsive_resolver' => 'resolver:elementor-native-breakpoints',
				'inactive_controls'   => 'preserve',
			)
		);
		if ( 'directorist_listing_card_template' === $identity ) {
			$map['declared_context'][]   = 'ancestor:directorist_listings_loop';
			$map['semantic_rule_refs'][] = 'rule:card-template-active-loop-descendant';
			$map['semantic_rule_refs'][] = 'rule:scoped-child-identities-disjoint-by-directory-view';
			$map['slots']                = array( 'elements', 'scoped_templates[directory_id][view]' );
			$map['resolver_refs'][]      = 'resolver:listing-card-variant';
		} elseif ( in_array( $identity, array( 'directorist_listings_header', 'directorist_listings_filters', 'directorist_listings_pagination' ), true ) ) {
			$map['declared_context'][]   = 'ancestor:directorist_listings_loop';
			$map['semantic_rule_refs'][] = 'rule:direct-loop-context';
			$map['semantic_rule_refs'][] = 'rule:loop-ancestry-not-numeric-equality';
			$map['resolver_refs'][]      = 'resolver:listing-loop-context';
		} elseif ( in_array( $identity, array( 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button' ), true ) ) {
			$map['declared_context'][]   = 'ancestor:directorist_search_composition';
			$map['semantic_rule_refs'][] = 'rule:search-container-child';
			$map['resolver_refs'][]      = 'resolver:mapped-search-field';
		} elseif ( in_array( $identity, array( 'directorist_listings_loop', 'directorist_homepage_search_loop' ), true ) ) {
			$map['slots'][]              = 'elements';
			$map['semantic_rule_refs'][] = 'rule:loop-query-directory-context';
			$map['resolver_refs'][]      = 'resolver:listing-query';
		} elseif ( in_array( $identity, array( 'directorist_listings_search', 'directorist_homepage_search' ), true ) ) {
			$map['slots'][]              = 'elements';
			$map['semantic_rule_refs'][] = 'rule:search-composition-context';
			$map['resolver_refs'][]      = 'resolver:search-composition';
		} elseif ( 0 === strpos( $identity, 'directorist_listing_card_' ) ) {
			$single                      = 'template:single_listing' === $document_kind;
			$map['declared_context'][]   = $single ? 'document:single_listing' : 'ancestor:directorist_listing_card_template';
			$map['semantic_rule_refs'][] = $single ? 'rule:single-listing-context' : 'rule:listing-field-card-descendant';
			$map['resolver_refs'][]      = $single ? 'resolver:listing-field-single' : 'resolver:listing-field-card';
			$map['resolver_refs'][]      = 'resolver:listing-field-search-mapped';
			if ( 0 === strpos( $identity, 'directorist_listing_card_custom_' ) ) {
				$field_type                                      = substr( $identity, strlen( 'directorist_listing_card_custom_' ) );
				$contracts                                       = self::custom_fields( $directory, $field_type );
				$map['directory_fields']                         = array_map( static fn( object $field ): string => $field->field_id, $contracts );
				$map['controls']['directory_field_contracts']    = $contracts;
				$map['controls']['directory_field_widget_owner'] = $field_type;
				if ( array_filter( $contracts, static fn( object $field ): bool => null !== $field->conditional_logic ) ) {
					$map['semantic_rule_refs'][] = 'rule:conditional-directory-field';
				}
			}
			if ( null !== $directory && isset( $directory->directory_id ) ) {
				$map['resolver_refs'][] = 'resolver:directory-' . (int) $directory->directory_id;
			}
		} elseif ( 0 === strpos( $identity, 'directorist_single_listing_' ) ) {
			$map['declared_context'][]   = 'document:single_listing';
			$map['semantic_rule_refs'][] = 'rule:single-listing-context';
			$map['resolver_refs'][]      = 'resolver:listing-field-single';
		}

		return $map;
	}

	/** Candidate child types are retained only when the live manager exposes them. */
	public static function child_candidates( string $identity ): array {
		if ( 'container' === $identity ) {
			return self::identities();
		}
		if ( 'directorist_listings_loop' === $identity ) {
			return array( 'container', 'directorist_listing_card_template', 'directorist_listings_header', 'directorist_listings_search', 'directorist_listings_filters', 'directorist_listings_pagination' );
		}
		if ( 'directorist_homepage_search_loop' === $identity ) {
			return array( 'container', 'directorist_search_directory_types', 'directorist_homepage_search', 'directorist_listings_header', 'directorist_listing_card_template', 'directorist_listings_pagination' );
		}
		if ( 'directorist_listing_card_template' === $identity ) {
			return array_values( array_filter( self::identities(), static fn( string $candidate ): bool => 'container' === $candidate || ( 'directorist_listing_card_template' !== $candidate && 0 === strpos( $candidate, 'directorist_listing_card_' ) ) ) );
		}
		if ( in_array( $identity, array( 'directorist_listings_search', 'directorist_homepage_search' ), true ) ) {
			return array( 'container', 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button' );
		}
		return array();
	}

	public static function document_types( string $document_kind, ?object $directory ): array {
		$map = array(
			'page'                       => array( 'wp-page' ),
			'template:archive_listing'   => array( 'wp-page' ),
			'template:taxonomy_category' => array( 'directorist-listing-category-archive' ),
			'template:taxonomy_location' => array( 'directorist-listing-location-archive' ),
			'template:taxonomy_tag'      => array( 'directorist-listing-tag-archive' ),
			'template:author_listing'    => array( 'directorist-listing-author-archive' ),
			'template:home_search'       => array( 'directorist-home-search-result' ),
		);
		if ( 'template:single_listing' === $document_kind ) {
			return null !== $directory && isset( $directory->directory_id ) ? array( 'directorist-single-listing-directory-' . (int) $directory->directory_id ) : array();
		}
		return $map[ $document_kind ] ?? array();
	}

	private static function custom_fields( ?object $directory, string $field_type ): array {
		$result = array();
		foreach ( null !== $directory && isset( $directory->fields ) && is_array( $directory->fields ) ? $directory->fields : array() as $field ) {
			$accepted = 'color' === $field_type ? array( 'color', 'color_picker' ) : array( $field_type );
			if ( ! $field instanceof \stdClass || ! isset( $field->field_id, $field->widget ) || ! in_array( $field->widget, $accepted, true ) ) {
				continue;
			}
			$result[] = (object) array(
				'field_id'          => (string) $field->field_id,
				'required'          => (bool) ( $field->required ?? false ),
				'conditional_logic' => $field->conditional_logic ?? null,
			);
		}
		usort( $result, static fn( object $left, object $right ): int => $left->field_id <=> $right->field_id );
		return $result;
	}

	public static function fingerprint(): string {
		$rules = array();
		foreach ( self::document_kinds() as $document_kind ) {
			foreach ( self::identities() as $identity ) {
				$rules[ $document_kind ][ $identity ] = self::describe( $identity, $document_kind, null );
			}
		}
		return hash( 'sha256', json_encode( array( self::REVISION, $rules ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ) );
	}
}
