<?php
/**
 * Elementor widget category registrar.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4;

use DirectoristElementor\Traits\Singleton;

class CategoryRegistrar {
	use Singleton;

	/**
	 * Shared Elementor category slug.
	 *
	 * @var string
	 */
	public const CATEGORY_SLUG = 'directorist-elementor';

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'elementor/elements/categories_registered', [ $this, 'register_category' ] );

		if ( class_exists( '\\Elementor\\Plugin' ) ) {
			$plugin = \Elementor\Plugin::instance();

			if ( isset( $plugin->elements_manager ) ) {
				$this->register_category( $plugin->elements_manager );
			}
		}
	}

	/**
	 * Register the Directorist Elementor category.
	 *
	 * @param object $elements_manager Elementor elements manager.
	 * @return void
	 */
	public function register_category( $elements_manager ): void {
		if ( ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
			return;
		}

		$categories = method_exists( $elements_manager, 'get_categories' )
			? (array) $elements_manager->get_categories()
			: [];

		foreach ( $categories as $category_key => $category ) {
			if ( self::CATEGORY_SLUG === (string) $category_key ) {
				return;
			}

			if ( is_array( $category ) && self::CATEGORY_SLUG === (string) ( $category['name'] ?? $category['slug'] ?? '' ) ) {
				return;
			}
		}

		$elements_manager->add_category(
			self::CATEGORY_SLUG,
			[
				'title' => __( 'Directorist', 'directorist-elementor' ),
				'icon'  => 'fa fa-plug',
			]
		);
	}
}
