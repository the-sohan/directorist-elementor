<?php
/**
 * Branch resolution rules for listing card composition.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Composition;

use DirectoristElementor\Traits\Singleton;

class BranchResolver {
	use Singleton;

	/**
	 * Resolve the best branch for the active directory and view.
	 *
	 * @param array<int,array<string,mixed>> $branches Branch collection.
	 * @param int                            $directory_type_id Active directory type id.
	 * @param string                         $view_type Active view type.
	 * @return array<string,mixed>
	 */
	public function resolve( array $branches, int $directory_type_id = 0, string $view_type = 'grid' ): array {
		$branches  = StructureSerializer::get_instance()->normalize_branches( $branches );
		$view_type = in_array( $view_type, [ 'grid', 'list', 'map' ], true ) ? $view_type : 'grid';

		$candidates = [
			[ $directory_type_id, $view_type ],
			[ $directory_type_id, 'grid' ],
			[ 0, $view_type ],
			[ 0, 'grid' ],
		];

		foreach ( $candidates as $candidate ) {
			foreach ( $branches as $branch ) {
				if (
					(int) $branch['directory_type_id'] === (int) $candidate[0]
					&& (string) $branch['view_type'] === (string) $candidate[1]
				) {
					return $branch;
				}
			}
		}

		return $branches[0] ?? [];
	}
}
