<?php
/**
 * Closed Elementor graph declarations derived from launch identities.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,Squiz.Commenting.VariableComment,WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Closed declarative native rules.

use DirectoristAIPro\Builder\SemanticRuleRegistry;

/** Native managers and Directorist facts remain the source of effective controls. */
final class ElementorGraphSemanticRules {
	public const REVISION            = 'p5-09-v1';
	public const SOURCE_ID           = 'directorist-elementor';
	public const EXTERNAL_KEY        = 'directorist-ai|elementor-external-document';
	public const FIELD_PROVIDER      = 'elementor-field';
	public const DEPENDENCY_PROVIDER = 'elementor-dependency';
	public const OPAQUE_KEY          = 'elementor/opaque|opaque-element';

	public static function register( SemanticRuleRegistry $registry ): void {
		$components = self::components();
		foreach ( $components as $key ) {
			$registry->register_component( self::component_rule( $key ) );
		}
		foreach ( $components as $source ) {
			foreach ( $components as $target ) {
				if ( self::allows_child( $source, $target ) ) {
					$policy = 'directorist-ai|elementor-scope' === $target || 'directorist-ai|elementor-scope' === $source || 'directorist-elementor|directorist_listing_card_template' === $source || in_array( $target, array( 'directorist-elementor|directorist_listings_loop', 'directorist-elementor|directorist_homepage_search_loop' ), true ) ? 'target' : 'exact';
					$registry->register_relationship( self::relationship_rule( 'contains', $source, $target, null, array(), array(), $policy ) );
				}
			}
		}
		$providers = array_filter( $components, static fn( string $key ): bool => self::provides_context( $key ) );
		$consumers = array_filter( $components, static fn( string $key ): bool => null !== self::context_id( $key ) );
		foreach ( $providers as $source ) {
			foreach ( $consumers as $target ) {
				$context = self::context_id( $target );
				if ( self::provides_context_id( $source, $context ) ) {
					$registry->register_relationship( self::relationship_rule( 'context', $source, $target, $context, array(), array(), 'target' ) );
				}
				if ( 0 === strpos( $target, 'directorist-elementor|directorist_listing_card_custom_' ) && self::provides_context_id( $source, 'directorist.query' ) ) {
					$registry->register_relationship( self::relationship_rule( 'context', $source, $target, 'directorist.query', array(), array(), 'target' ) );
				}
			}
		}
		foreach ( $components as $source ) {
			if ( 0 !== strpos( $source, 'directorist-elementor|' ) ) {
				continue;
			}
			foreach ( array( self::DEPENDENCY_PROVIDER . '|directorist', self::DEPENDENCY_PROVIDER . '|directorist-elementor' ) as $target ) {
				$registry->register_relationship( self::relationship_rule( 'dependency', $source, $target, null, array(), array( substr( $target, strlen( self::DEPENDENCY_PROVIDER . '|' ) ) ) ) );
			}
			if ( 0 === strpos( $source, 'directorist-elementor|directorist_listing_card_custom_' ) ) {
				foreach ( $components as $target ) {
					if ( 0 === strpos( $target, self::FIELD_PROVIDER . '|' ) ) {
						$types = self::field_types( substr( $target, strlen( self::FIELD_PROVIDER . '|' ) ), substr( $source, strlen( 'directorist-elementor|directorist_listing_card_custom_' ) ) );
						if ( $types ) {
							$registry->register_relationship( self::relationship_rule( 'field', $source, $target, null, $types ) );
						}
					}
				}
			}
		}
		foreach ( $components as $source ) {
			if ( self::EXTERNAL_KEY !== $source ) {
				$registry->register_relationship( self::relationship_rule( 'template', $source, self::EXTERNAL_KEY ) );
				$registry->register_relationship( self::relationship_rule( 'style', $source, self::EXTERNAL_KEY ) );
			}
		}
	}

	public static function components(): array {
		$result = array( 'directorist-ai|elementor-document', 'directorist-ai|elementor-scope', self::EXTERNAL_KEY, self::OPAQUE_KEY, self::DEPENDENCY_PROVIDER . '|directorist', self::DEPENDENCY_PROVIDER . '|directorist-elementor' );
		foreach ( ElementorSemanticManifest::identities() as $identity ) {
			$result[] = self::key( $identity );
		}
		if ( defined( 'ATBDP_DIRECTORY_TYPE' ) && function_exists( 'directorist_get_listing_form_fields' ) ) {
			$terms = get_terms( array( 'taxonomy' => ATBDP_DIRECTORY_TYPE, 'hide_empty' => false, 'fields' => 'ids' ) );
			foreach ( is_array( $terms ) ? $terms : array() as $directory_id ) {
				foreach ( (array) directorist_get_listing_form_fields( (int) $directory_id, array( 'source' => 'directorist_ai' ) ) as $field ) {
					$id = sanitize_key( (string) ( $field['field_key'] ?? $field['widget_key'] ?? '' ) );
					if ( '' !== $id ) {
						$result[] = self::FIELD_PROVIDER . '|' . $id;
					}
				}
			}
		}
		return array_values( array_unique( $result ) );
	}

	public static function key( string $identity ): string {
		return ( in_array( $identity, array( 'container', 'heading', 'text-editor', 'image' ), true ) ? 'elementor/core' : 'directorist-elementor' ) . '|' . $identity;
	}

	public static function component_id( string $key ): string {
		return 'el-component-' . substr( hash( 'sha256', $key ), 0, 24 );
	}

	public static function relationship_id( string $kind, string $source, string $target, ?string $context = null ): string {
		return 'el-' . substr( $kind, 0, 1 ) . '-' . substr( hash( 'sha256', implode( '|', array( $kind, $source, $target, (string) $context ) ) ), 0, 24 );
	}

	public static function required_context_id( string $key ): ?string {
		return self::context_id( $key );
	}

	private static function component_rule( string $key ): object {
		list( $provider, $native ) = explode( '|', $key, 2 );
		$context                   = self::context_id( $key );
		$breakpoints               = array( null, 'desktop' );
		if ( class_exists( '\\Elementor\\Plugin' ) ) {
			$plugin = \Elementor\Plugin::instance();
			if ( isset( $plugin->breakpoints ) && method_exists( $plugin->breakpoints, 'get_active_breakpoints' ) ) {
				$breakpoints = array_merge( $breakpoints, array_keys( (array) $plugin->breakpoints->get_active_breakpoints() ) );
			}
		}
		$breakpoints = array_values( array_unique( $breakpoints ) );
		return (object) array(
			'id'                    => self::component_id( $key ),
			'revision'              => self::REVISION,
			'provider_id'           => $provider,
			'native_id'             => $native,
			'allowed_views'         => array( null, 'grid', 'list', 'map', 'single' ),
			'allowed_breakpoints'   => $breakpoints,
			'allowed_interactions'  => array( null, 'normal', 'hover' ),
			'requires_contexts'     => null === $context || 0 === strpos( $native, 'directorist_listing_card_custom_' ) ? array() : array( $context ),
			'requires_dependencies' => 'directorist-elementor' === $provider ? array( 'directorist', 'directorist-elementor' ) : array(),
			'conditional_controls'  => array(),
			'opaque_context_safe'   => 'elementor/opaque' !== $provider,
		);
	}

	private static function relationship_rule( string $kind, string $source, string $target, ?string $context = null, array $field_types = array(), array $dependencies = array(), string $scope_policy = 'exact' ): object {
		return (object) array(
			'id'             => self::relationship_id( $kind, $source, $target, $context ),
			'revision'       => self::REVISION,
			'kind'           => $kind,
			'source_rule_id' => self::component_id( $source ),
			'target_rule_id' => self::component_id( $target ),
			'context_id'     => $context,
			'field_types'    => $field_types,
			'dependency_ids' => $dependencies,
			'reference_mode' => 'template' === $kind ? 'render' : 'none',
			'scope_policy'   => $scope_policy,
			'resolver_id'    => 'context' === $kind ? 'elementor-render-context' : ( 'template' === $kind ? 'elementor-template-reference' : 'elementor-element-tree' ),
			'source_ref'     => (object) array( 'kind' => 'source', 'id' => self::SOURCE_ID ),
		);
	}

	private static function allows_child( string $source, string $target ): bool {
		if ( in_array( $target, array( 'directorist-ai|elementor-document', self::EXTERNAL_KEY ), true ) || 0 === strpos( $target, self::DEPENDENCY_PROVIDER . '|' ) || 0 === strpos( $target, self::FIELD_PROVIDER . '|' ) ) {
			return false;
		}
		if ( 'directorist-ai|elementor-document' === $source ) {
			return 'directorist-ai|elementor-scope' === $target || 0 === strpos( $target, 'elementor/core|' ) || 0 === strpos( $target, 'directorist-elementor|' ) || self::OPAQUE_KEY === $target;
		}
		if ( 'directorist-ai|elementor-scope' === $source ) {
			return 'directorist-ai|elementor-scope' !== $target && ( 0 === strpos( $target, 'elementor/core|' ) || 0 === strpos( $target, 'directorist-elementor|' ) || self::OPAQUE_KEY === $target );
		}
		if ( self::OPAQUE_KEY === $source ) {
			return 0 === strpos( $target, 'elementor/core|' ) || 0 === strpos( $target, 'directorist-elementor|' ) || self::OPAQUE_KEY === $target;
		}
		if ( in_array( $source, array( 'elementor/core|container', 'directorist-elementor|directorist_listings_loop', 'directorist-elementor|directorist_homepage_search_loop', 'directorist-elementor|directorist_listing_card_template', 'directorist-elementor|directorist_listings_search', 'directorist-elementor|directorist_homepage_search' ), true ) ) {
			return self::OPAQUE_KEY === $target || in_array( substr( $target, strpos( $target, '|' ) + 1 ), ElementorSemanticManifest::child_candidates( substr( $source, strpos( $source, '|' ) + 1 ) ), true );
		}
		return false;
	}

	private static function context_id( string $key ): ?string {
		if ( 'directorist-elementor|directorist_listing_card_template' === $key || 0 === strpos( $key, 'directorist-elementor|directorist_listing_card_' ) || 0 === strpos( $key, 'directorist-elementor|directorist_single_listing_' ) ) {
			return 'directorist.listing';
		}
		if ( in_array( $key, array( 'directorist-elementor|directorist_listings_header', 'directorist-elementor|directorist_listings_search', 'directorist-elementor|directorist_listings_filters', 'directorist-elementor|directorist_listings_pagination', 'directorist-elementor|directorist_search_directory_types', 'directorist-elementor|directorist_search_submit_button', 'directorist-elementor|directorist_search_more_filters_button' ), true ) ) {
			return 'directorist.query';
		}
		return null;
	}

	private static function field_types( string $field_id, string $widget ): array {
		$types  = array();
		$widget = 'color' === $widget ? 'color_picker' : $widget;
		if ( class_exists( '\\DirectoristElementor\\ElementorV4\\Bridge\\DirectoristBridge' ) ) {
			$bridge = \DirectoristElementor\ElementorV4\Bridge\DirectoristBridge::get_instance();
			foreach ( $bridge->get_custom_submission_fields( 0, $widget ) as $field ) {
				if ( sanitize_key( (string) ( $field['field_key'] ?? '' ) ) === $field_id ) {
					$types[] = sanitize_key( (string) ( $field['type'] ?? $widget ) );
				}
			}
		}
		$types = array_values( array_unique( $types ) );
		sort( $types, SORT_STRING );
		return $types;
	}

	private static function provides_context( string $key ): bool {
		return in_array( $key, array( 'directorist-ai|elementor-document', 'directorist-ai|elementor-scope', 'directorist-elementor|directorist_listings_loop', 'directorist-elementor|directorist_homepage_search_loop', 'directorist-elementor|directorist_listing_card_template', 'directorist-elementor|directorist_listings_search', 'directorist-elementor|directorist_homepage_search' ), true );
	}

	private static function provides_context_id( string $source, string $context ): bool {
		if ( 'directorist.listing' === $context ) {
			return in_array( $source, array( 'directorist-ai|elementor-document', 'directorist-ai|elementor-scope', 'directorist-elementor|directorist_listings_loop', 'directorist-elementor|directorist_homepage_search_loop', 'directorist-elementor|directorist_listing_card_template' ), true );
		}
		return 'directorist.query' === $context && in_array( $source, array( 'directorist-elementor|directorist_listings_loop', 'directorist-elementor|directorist_homepage_search_loop', 'directorist-elementor|directorist_listings_search', 'directorist-elementor|directorist_homepage_search' ), true );
	}
}
