<?php
/**
 * Structure serialization helpers.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Composition;

use DirectoristElementor\Traits\Singleton;

class StructureSerializer {
	use Singleton;

	/**
	 * Normalize branch settings.
	 *
	 * @param array<int,array<string,mixed>> $branches Raw branches.
	 * @return array<int,array<string,mixed>>
	 */
	public function normalize_branches( array $branches ): array {
		if ( empty( $branches ) ) {
			$branches = StructureDefaults::get_instance()->get_default_branches();
		}

		$normalized = [];

		foreach ( array_values( $branches ) as $index => $branch ) {
			if ( ! is_array( $branch ) ) {
				continue;
			}

			$branch_key = sanitize_key( (string) ( $branch['branch_key'] ?? '' ) );
			$view_type  = sanitize_key( (string) ( $branch['view_type'] ?? 'grid' ) );
			$label      = sanitize_text_field( (string) ( $branch['label'] ?? '' ) );

			if ( '' === $branch_key ) {
				$branch_key = 'branch-' . ( $index + 1 );
			}

			if ( ! in_array( $view_type, [ 'grid', 'list', 'map' ], true ) ) {
				$view_type = 'grid';
			}

			if ( '' === $label ) {
				$label = sprintf(
					/* translators: %d: Branch number. */
					__( 'Branch %d', 'directorist-elementor' ),
					$index + 1
				);
			}

			$normalized[] = [
				'branch_key'        => $branch_key,
				'directory_type_id' => (string) absint( $branch['directory_type_id'] ?? 0 ),
				'view_type'         => $view_type,
				'label'             => $label,
				'wrapper_design'    => is_string( $branch['wrapper_design'] ?? null ) ? (string) $branch['wrapper_design'] : '',
				'is_default'        => ! empty( $branch['is_default'] ),
				'_index'            => $index,
			];
		}

		return $normalized;
	}
}
