<?php
/**
 * Exact native text patch for one saved Elementor Listings Loop scope.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment,WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Closed native patch proof uses compact internal arrays.

use DirectoristAIPro\Validation\ContractException;
use DirectoristAIPro\Validation\JsonCanonicalizer;

/** A patch is eligible only when every other native element and hidden setting is identical. */
final class ElementorScopedLivePatch {
	private JsonCanonicalizer $canonical;

	public function __construct() {
		$this->canonical = new JsonCanonicalizer();
	}

	/**
	 * Derive one supported native command from independently saved source/candidate trees.
	 *
	 * @param array $source Saved source elements.
	 * @param array $candidate Saved reviewed candidate elements.
	 * @param int   $directory_id Exact selected Directorist directory.
	 * @return object Closed command and full-tree proof.
	 */
	public function inspect( array $source, array $candidate, int $directory_id ): object {
		if ( $directory_id < 1 || count( $source ) > 80 || ! array_is_list( $source ) || ! array_is_list( $candidate ) ) {
			throw new ContractException( 'scope_conflict', 'The Elementor page scope is unavailable.' );
		}
		$before = $this->canonical->encode( $source );
		$after  = $this->canonical->encode( $candidate );
		if ( strlen( $before ) > 1048576 || strlen( $after ) > 1048576 || hash_equals( $before, $after ) ) {
			throw new ContractException( 'scope_conflict', 'One changed Elementor text control is required.' );
		}
		$changes = array();
		$this->walk( $source, $candidate, array(), null, $directory_id, $changes, 0 );
		if ( 1 !== count( $changes ) ) {
			throw new ContractException( 'scope_conflict', 'The Elementor candidate changes more than one text control.' );
		}
		$change = $changes[0];
		return (object) array(
			'element_id'           => $change['element_id'],
			'setting'              => $change['setting'],
			'before'               => $change['before'],
			'after'                => $change['after'],
			'directory_id'         => $directory_id,
			'view'                 => 'grid',
			'element_path'         => $change['path'],
			'before_tree_hash'     => hash( 'sha256', $before ),
			'after_tree_hash'      => hash( 'sha256', $after ),
			'protected_tree_hash'  => hash( 'sha256', $this->canonical->encode( $this->without_text( $source, $change['path'], $change['setting'] ) ) ),
		);
	}

	/** Require identical structure, identities, settings, and hidden state around one text control. */
	private function walk( array $source, array $candidate, array $path, ?array $scope, int $directory_id, array &$changes, int $depth ): void {
		if ( $depth > 12 || count( $source ) !== count( $candidate ) || ! array_is_list( $source ) || ! array_is_list( $candidate ) ) {
			throw new ContractException( 'scope_conflict', 'Elementor tree structure differs from the reviewed source.' );
		}
		foreach ( $source as $index => $original ) {
			$next = $candidate[ $index ];
			if ( ! is_array( $original ) || ! is_array( $next ) || ! is_string( $original['id'] ?? null ) || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,127}$/D', $original['id'] ) || ! is_array( $original['elements'] ?? null ) || ! is_array( $next['elements'] ?? null ) || ! is_array( $original['settings'] ?? null ) || ! is_array( $next['settings'] ?? null ) ) {
				throw new ContractException( 'scope_conflict', 'Elementor element identity is unavailable.' );
			}
			$element_path = array_merge( $path, array( $index ) );
			$local_scope  = $scope;
			if ( 'directorist_listings_loop' === ( $original['elType'] ?? null ) ) {
				$directory = $original['settings']['active_directory_type_id'] ?? null;
				$view      = $original['settings']['active_view_type'] ?? null;
				$local_scope = array( 'directory_id' => (string) $directory, 'view' => $view );
			}
			$left  = $original;
			$right = $next;
			unset( $left['elements'], $right['elements'] );
			$setting = 'heading' === ( $original['widgetType'] ?? null ) ? 'title' : ( 'text-editor' === ( $original['widgetType'] ?? null ) ? 'editor' : ( 'directorist_listings_header' === ( $original['widgetType'] ?? null ) ? 'listings_count_text' : null ) );
			if ( null !== $setting && isset( $left['settings'][ $setting ], $right['settings'][ $setting ] ) && $left['settings'][ $setting ] !== $right['settings'][ $setting ] ) {
				$before = $left['settings'][ $setting ];
				$after  = $right['settings'][ $setting ];
				if ( 'widget' !== ( $original['elType'] ?? null ) || $local_scope !== array( 'directory_id' => (string) $directory_id, 'view' => 'grid' ) || ! is_string( $before ) || ! is_string( $after ) || '' === trim( $after ) || strlen( $after ) > 2048 || 1 !== preg_match( '//u', $after ) || preg_match( '/[<>\x00-\x1f\x7f]/', $after ) || count( $changes ) > 0 ) {
					throw new ContractException( 'scope_conflict', 'The edited Elementor text is outside the selected Grid scope.' );
				}
				$changes[] = array( 'element_id' => $original['id'], 'setting' => $setting, 'before' => $before, 'after' => $after, 'path' => $element_path );
				unset( $left['settings'][ $setting ], $right['settings'][ $setting ] );
			}
			if ( ! hash_equals( $this->canonical->encode( $left ), $this->canonical->encode( $right ) ) ) {
				throw new ContractException( 'scope_conflict', 'A protected Elementor setting changed.' );
			}
			$this->walk( $original['elements'], $next['elements'], $element_path, $local_scope, $directory_id, $changes, $depth + 1 );
		}
	}

	/** Hash all state except the reviewed text control, including hidden serialized scopes. */
	private function without_text( array $tree, array $path, string $setting ): array {
		$slot =& $tree;
		foreach ( $path as $index ) {
			$element =& $slot[ $index ];
			$slot =& $element['elements'];
		}
		unset( $element['settings'][ $setting ] );
		return $tree;
	}
}
