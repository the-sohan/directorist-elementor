<?php
/**
 * Strict comparison of original active card copies.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment -- Bounded source comparison.

use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;
use DirectoristAIPro\Validation\JsonDecoder;

/** Only witnessed native absence/default envelopes differ; original source stays typed. */
final class NativeElementorActiveScopeComparator {
	private JsonCanonicalizer $canonical;
	private int $nodes = 0;

	public function __construct() {
		$this->canonical = new JsonCanonicalizer();
	}

	public function equivalent( array $visible, array $stored ): bool {
		$decoder = new JsonDecoder( 2097152, 48 );
		$decoder->check( $visible );
		$decoder->check( $stored );
		$this->nodes = 0;
		return $this->children( $visible, $stored, 0 );
	}

	private function children( array $left, array $right, int $depth ): bool {
		if ( $depth > 40 || $this->nodes + count( $left ) > 1900 ) {
			throw new ContractException( 'needs_expansion', 'Elementor active copies exceed their graph bound.' );
		}
		if ( ! $this->list_array( $left ) || ! $this->list_array( $right ) || count( $left ) !== count( $right ) ) {
			return false;
		}
		$this->nodes += count( $left );
		foreach ( $left as $index => $node ) {
			if ( ! $node instanceof \stdClass || ! $right[ $index ] instanceof \stdClass || ! $this->node( $node, $right[ $index ], $depth ) ) {
				return false;
			}
		}
		return true;
	}

	private function node( \stdClass $left, \stdClass $right, int $depth ): bool {
		foreach ( array( 'id', 'elType', 'widgetType' ) as $identity ) {
			$has_left = property_exists( $left, $identity );
			if ( property_exists( $right, $identity ) !== $has_left || ( $has_left && $left->{$identity} !== $right->{$identity} ) ) {
				return false;
			}
		}
		if ( ! $this->recognized( $left ) ) {
			return $this->same( $left, $right );
		}
		$keys       = array_keys( get_object_vars( $left ) );
		$other_keys = array_keys( get_object_vars( $right ) );
		foreach ( array( 'isInner', 'isLocked', 'interactions' ) as $key ) {
			$has_left = property_exists( $left, $key );
			if ( property_exists( $right, $key ) === $has_left ) {
				continue;
			}
			$value   = $has_left ? $left->{$key} : $right->{$key};
			$default = 'interactions' === $key
				? ( $value instanceof \stdClass && array() === get_object_vars( $value ) )
				: ( false === $value && ( 'isInner' !== $key || 'widget' === $left->{'elType'} ) );
			if ( $default ) {
				// Only local key views change; original typed source remains intact.
				$keys       = array_values( array_diff( $keys, array( $key ) ) );
				$other_keys = array_values( array_diff( $other_keys, array( $key ) ) );
			}
		}
		sort( $keys, SORT_STRING );
		sort( $other_keys, SORT_STRING );
		if ( $keys !== $other_keys ) {
			return false;
		}
		foreach ( $keys as $key ) {
			if ( 'elements' === $key ) {
				if ( ! is_array( $left->elements ) || ! is_array( $right->elements ) || ! $this->children( $left->elements, $right->elements, $depth + 1 ) ) {
					return false;
				}
			} elseif ( 'settings' === $key && $this->empty_native_map( $left->settings ) && $this->empty_native_map( $right->settings ) ) {
				// Native JS toJSON emits {}; native PHP get_raw_data emits [] for this map.
				continue;
			} elseif ( ! $this->same( $left->{$key}, $right->{$key} ) ) {
				return false;
			}
		}
		return true;
	}

	private function recognized( \stdClass $node ): bool {
		$plugin = \Elementor\Plugin::instance();
		$type   = $node->{'elType'} ?? null;
		if ( 'widget' === $type ) {
			$native = $node->{'widgetType'} ?? null;
			return is_string( $native ) && in_array( $native, ElementorSemanticManifest::identities(), true ) && ! in_array( $native, ElementorSemanticManifest::element_identities(), true ) && is_object( $plugin->widgets_manager->get_widget_types( $native ) );
		}
		return is_string( $type ) && in_array( $type, ElementorSemanticManifest::element_identities(), true ) && is_object( $plugin->elements_manager->get_element_types( $type ) );
	}

	private function empty_native_map( $value ): bool {
		return array() === $value || ( $value instanceof \stdClass && array() === get_object_vars( $value ) );
	}

	private function same( $left, $right ): bool {
		return $this->canonical->encode( $left ) === $this->canonical->encode( $right );
	}

	private function list_array( array $value ): bool {
		return array_keys( $value ) === ( $value ? range( 0, count( $value ) - 1 ) : array() );
	}
}
