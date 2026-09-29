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
	public const REVISION = 'p5-10-core-v2';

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
	}
}
