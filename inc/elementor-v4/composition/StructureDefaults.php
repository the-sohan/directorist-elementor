<?php
/**
 * Structure defaults for Elementor composition widgets.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Composition;

use DirectoristElementor\Traits\Singleton;

class StructureDefaults {
	use Singleton;

	/**
	 * Get default branch configuration.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function get_default_branches(): array {
		return [
			[
				'branch_key'        => 'all-grid',
				'directory_type_id' => '0',
				'view_type'         => 'grid',
				'label'             => __( 'All / Grid', 'directorist-elementor' ),
			],
		];
	}

	/**
	 * Get default nested child container structure.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_default_children_elements(): array {
		return [
			[
				'elType'   => 'container',
				'settings' => [
					'_title'        => __( 'All / Grid', 'directorist-elementor' ),
					'content_width' => 'full',
				],
				'elements' => [],
			],
		];
	}

	/**
	 * Get hard fallback card markup.
	 *
	 * @return string
	 */
	public function get_fallback_card_markup(): string {
		return sprintf(
			'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">%s</p><p>%s</p></div>',
			esc_html__( 'Listing card template', 'directorist-elementor' ),
			esc_html__( 'Add Directorist field widgets inside the selected branch container.', 'directorist-elementor' )
		);
	}
}
