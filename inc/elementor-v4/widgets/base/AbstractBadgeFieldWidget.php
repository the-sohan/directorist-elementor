<?php
/**
 * Base preset widget for listing badge fields.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

abstract class AbstractBadgeFieldWidget extends AbstractPresetFieldWidget {

	/**
	 * Render a simple badge wrapper.
	 *
	 * @param string $text Badge text.
	 * @param string $wrapper_class Wrapper class.
	 * @param string $badge_class Badge class.
	 * @return void
	 */
	protected function render_badge_markup( string $text, string $wrapper_class, string $badge_class ): void {
		if ( '' === trim( $text ) ) {
			return;
		}

		printf(
			'<div class="%1$s"><span class="%2$s">%3$s</span></div>',
			esc_attr( $wrapper_class ),
			esc_attr( $badge_class ),
			esc_html( $text )
		);
	}
}
