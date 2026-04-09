<?php
/**
 * Temporary template override context for Elementor map card rendering.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Render;

use DirectoristElementor\ElementorV4\Widgets\Loop\ListingCardTemplateWidget;
use DirectoristElementor\Traits\Singleton;

class MapCardTemplateContext {
	use Singleton;

	/**
	 * Active card template widget stack.
	 *
	 * @var array<int,ListingCardTemplateWidget>
	 */
	protected array $widget_stack = [];

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_filter( 'directorist_template_file_path', [ $this, 'filter_template_file_path' ], 10, 3 );
	}

	/**
	 * Push the active card template widget before Directorist renders map cards.
	 *
	 * @param ListingCardTemplateWidget $widget Card template widget.
	 * @return void
	 */
	public function push( ListingCardTemplateWidget $widget ): void {
		$this->widget_stack[] = $widget;
	}

	/**
	 * Pop the active card template widget after Directorist finishes rendering.
	 *
	 * @return void
	 */
	public function pop(): void {
		array_pop( $this->widget_stack );
	}

	/**
	 * Get the currently active card template widget.
	 *
	 * @return ListingCardTemplateWidget|null
	 */
	public function current_widget(): ?ListingCardTemplateWidget {
		$widget = end( $this->widget_stack );

		return $widget instanceof ListingCardTemplateWidget ? $widget : null;
	}

	/**
	 * Render map card markup from the active card template widget.
	 *
	 * @param int $listing_id Listing id.
	 * @return string
	 */
	public function render_current_map_card_markup( int $listing_id = 0 ): string {
		$widget = $this->current_widget();

		if ( ! $widget ) {
			return '';
		}

		return $widget->render_map_card_markup_for_listing( $listing_id );
	}

	/**
	 * Override Directorist map card templates only while Elementor map rendering is active.
	 *
	 * @param string               $file Resolved template file path.
	 * @param string               $template_name Directorist template name.
	 * @param array<string,mixed>  $args Template args.
	 * @return string
	 */
	public function filter_template_file_path( string $file, string $template_name, array $args = [] ): string {
		if ( ! $this->current_widget() ) {
			return $file;
		}

		$overrides = [
			'archive/fields/openstreet-map' => dirname( __DIR__, 3 ) . '/templates/directorist/archive/fields/openstreet-map.php',
			'archive/fields/google-map'     => dirname( __DIR__, 3 ) . '/templates/directorist/archive/fields/google-map.php',
		];

		if ( empty( $overrides[ $template_name ] ) ) {
			return $file;
		}

		$override = $overrides[ $template_name ];

		return file_exists( $override ) ? $override : $file;
	}
}
