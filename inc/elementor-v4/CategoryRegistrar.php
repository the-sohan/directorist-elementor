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

		$this->promote_category_to_top( $elements_manager );
	}

	/**
	 * Move the Directorist category to the start of Elementor's category registry.
	 *
	 * @param object $elements_manager Elementor elements manager.
	 * @return void
	 */
	protected function promote_category_to_top( $elements_manager ): void {
		if ( ! method_exists( $elements_manager, 'get_categories' ) ) {
			return;
		}

		$categories = (array) $elements_manager->get_categories();

		if ( ! isset( $categories[ self::CATEGORY_SLUG ] ) ) {
			return;
		}

		$directorist_category = [
			self::CATEGORY_SLUG => $categories[ self::CATEGORY_SLUG ],
		];

		unset( $categories[ self::CATEGORY_SLUG ] );

		try {
			$reflection = new \ReflectionObject( $elements_manager );

			while ( $reflection ) {
				if ( $reflection->hasProperty( 'categories' ) ) {
					$property = $reflection->getProperty( 'categories' );
					$property->setAccessible( true );
					$property->setValue( $elements_manager, array_merge( $directorist_category, $categories ) );

					return;
				}

				$reflection = $reflection->getParentClass();
			}
		} catch ( \ReflectionException $exception ) {
			return;
		}
	}
}
