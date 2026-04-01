<?php
/**
 * Elementor widget registrar.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4;

use DirectoristElementor\ElementorV4\Widgets\Loop\ListingCardTemplateWidget;
use DirectoristElementor\ElementorV4\Widgets\Loop\ListingsLoopWidget;
use DirectoristElementor\Traits\Singleton;

class WidgetRegistrar {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'elementor/widgets/register', [ $this, 'register_widgets' ] );
	}

	/**
	 * Register initial widget surface.
	 *
	 * @param object $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public function register_widgets( $widgets_manager ): void {
		if ( ! Compatibility::get_instance()->is_supported() ) {
			return;
		}

		$widgets = [
			new ListingsLoopWidget(),
			new ListingCardTemplateWidget(),
		];

		foreach ( $widgets as $widget ) {
			if ( method_exists( $widgets_manager, 'register' ) ) {
				$widgets_manager->register( $widget );
				continue;
			}

			if ( method_exists( $widgets_manager, 'register_widget_type' ) ) {
				$widgets_manager->register_widget_type( $widget );
			}
		}
	}
}
