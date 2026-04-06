<?php
/**
 * Elementor widget registrar.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4;

use DirectoristElementor\ElementorV4\Widgets\Extensions\SocialFieldsWidget;
use DirectoristElementor\ElementorV4\Widgets\FieldsPreset\ListingCardLocationWidget;
use DirectoristElementor\ElementorV4\Widgets\FieldsPreset\ListingCardThumbnailWidget;
use DirectoristElementor\ElementorV4\Widgets\FieldsPreset\ListingCardTitleWidget;
use DirectoristElementor\ElementorV4\Widgets\Loop\ListingCardTemplateWidget;
use DirectoristElementor\ElementorV4\Widgets\Loop\ListingsFiltersWidget;
use DirectoristElementor\ElementorV4\Widgets\Loop\ListingsHeaderWidget;
use DirectoristElementor\ElementorV4\Widgets\Loop\ListingsPaginationWidget;
use DirectoristElementor\ElementorV4\Widgets\Loop\ListingsSearchWidget;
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

		if ( class_exists( '\\Elementor\\Plugin' ) ) {
			$plugin = \Elementor\Plugin::instance();

			if ( isset( $plugin->widgets_manager ) ) {
				$this->register_widgets( $plugin->widgets_manager );
			}
		}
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
			new ListingsSearchWidget(),
			new ListingsHeaderWidget(),
			new ListingsFiltersWidget(),
			new ListingsPaginationWidget(),
			new ListingCardTemplateWidget(),
			new ListingCardThumbnailWidget(),
			new ListingCardTitleWidget(),
			new ListingCardLocationWidget(),
			new SocialFieldsWidget(),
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
