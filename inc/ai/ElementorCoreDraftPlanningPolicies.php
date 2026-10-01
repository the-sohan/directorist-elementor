<?php
/**
 * Bounded insert schemas for installed Elementor core draft components.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Generic.Formatting.MultipleStatementAlignment,Squiz.Commenting.FunctionComment,WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Closed schema declarations.

use DirectoristAIPro\Builder\BuilderPlanningPolicyRegistry;

/** Static schema is available at early bootstrap; native managers decide execution. */
final class ElementorCoreDraftPlanningPolicies {
	public const REVISION = 'p5-11-core-v8';

	public static function register( BuilderPlanningPolicyRegistry $registry ): void {
		$plain = (object) array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 2048, 'pattern' => '^[^<>]*$' );
		$empty = (object) array( 'type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false );
		foreach ( array(
			array( 'container', $empty ),
			array( 'heading', (object) array( 'type' => 'object', 'properties' => (object) array( 'title' => $plain ), 'required' => array( 'title' ), 'additionalProperties' => false ) ),
			array( 'text-editor', (object) array( 'type' => 'object', 'properties' => (object) array( 'editor' => $plain ), 'required' => array( 'editor' ), 'additionalProperties' => false ) ),
			array( 'image', (object) array( 'type' => 'object', 'properties' => (object) array( 'attachment_id' => (object) array( 'type' => 'integer', 'minimum' => 1 ) ), 'required' => array( 'attachment_id' ), 'additionalProperties' => false ) ),
		) as $row ) {
			$controls = array();
			if ( 'heading' === $row[0] || 'text-editor' === $row[0] ) {
				$controls[] = (object) array( 'path' => 'heading' === $row[0] ? 'title' : 'editor', 'value_schema' => $plain, 'field_types' => array(), 'private' => false );
			}
			$registry->register(
				(object) array(
					'provider_id'              => 'elementor/core',
					'native_id'                => $row[0],
					'revision'                 => self::REVISION,
					'insert_attributes_schema' => $row[1],
					'controls'                 => $controls,
					'existing_variants'        => array(),
					'allow_new_variants'       => false,
					'variant_plan_schema'      => $empty,
				)
			);
		}
		// The first Loop derives its directory/view from the exact selected scope;
		// child widgets inherit a saved native composition. The model supplies no controls.
		foreach ( array( 'directorist_listings_loop', 'directorist_listing_card_template', 'directorist_listings_header', 'directorist_listings_filters', 'directorist_listings_pagination', 'directorist_search_directory_types', 'directorist_search_submit_button', 'directorist_search_more_filters_button', 'directorist_listing_card_title', 'directorist_listing_card_thumbnail', 'directorist_listing_card_excerpt', 'directorist_listing_card_pricing', 'directorist_listing_card_address', 'directorist_listing_card_category', 'directorist_listing_card_location' ) as $native ) {
			$registry->register(
				(object) array(
					'provider_id'              => 'directorist-elementor',
					'native_id'                => $native,
					'revision'                 => self::REVISION,
					'insert_attributes_schema' => $empty,
					'controls'                 => 'directorist_listings_header' === $native ? array( (object) array( 'path' => 'listings_count_text', 'value_schema' => $plain, 'field_types' => array(), 'private' => false ) ) : array(),
					'existing_variants'        => array(),
					'allow_new_variants'       => false,
					'variant_plan_schema'      => $empty,
				)
			);
		}
	}
}
