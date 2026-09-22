<?php
/**
 * Optional DirectoristAI Pro provider registration.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment -- Compact optional bootstrap adapter.

/** Does nothing unless the companion's exact contracts are active. */
final class CatalogRegistrar {
	public function hooks(): void {
		add_action( 'directorist_ai_pro_register_builder_providers', array( $this, 'register' ) );
	}

	public function register( $registry ): void {
		if ( ! interface_exists( 'DirectoristAIPro\\Builder\\CatalogProvider' ) || ! interface_exists( 'DirectoristAIPro\\Builder\\EditorAwareCatalogProvider' ) || ! class_exists( 'DirectoristAIPro\\Builder\\ElementorControlNormalizer' ) || ! class_exists( 'DirectoristAIPro\\Builder\\IntegrationRegistry' ) || ! $registry instanceof \DirectoristAIPro\Builder\IntegrationRegistry ) {
			return;
		}

		$registry->register( new ElementorCatalogProvider() );
	}
}
