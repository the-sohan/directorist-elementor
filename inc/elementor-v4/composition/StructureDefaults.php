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
			[
				'branch_key'        => 'all-list',
				'directory_type_id' => '0',
				'view_type'         => 'list',
				'label'             => __( 'All / List', 'directorist-elementor' ),
			],
		];
	}

	/**
	 * Get default loop slot container structure.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_default_loop_children_elements(): array {
		return [
			$this->build_container( __( 'Loop Content', 'directorist-elementor' ) ),
		];
	}

	/**
	 * Get default nested child container structure.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_default_children_elements(): array {
		return [
			$this->build_container( __( 'All / Grid', 'directorist-elementor' ) ),
			$this->build_container( __( 'All / List', 'directorist-elementor' ) ),
		];
	}

	/**
	 * Build a default container tree.
	 *
	 * @param string                   $title Container title.
	 * @param array<int,array<string,mixed>> $elements Child elements.
	 * @return array<string,mixed>
	 */
	protected function build_container( string $title, array $elements = [] ): array {
		return [
			'elType'   => 'container',
			'settings' => [
				'_title'        => $title,
				'content_width' => 'full',
			],
			'elements' => $elements,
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
