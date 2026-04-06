<?php
/**
 * Base preset widget for icon/text listing fields.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

abstract class AbstractIconTextFieldWidget extends AbstractPresetFieldWidget {

	/**
	 * Allowed HTML tags for icon/text fields.
	 *
	 * @return array<int,string>
	 */
	protected function get_allowed_text_tags(): array {
		return [ 'div', 'span', 'p', 'h3', 'h4', 'h5', 'h6' ];
	}

	/**
	 * Sanitize a requested text wrapper tag.
	 *
	 * @param string $tag Requested tag.
	 * @return string
	 */
	protected function sanitize_text_tag( string $tag ): string {
		$tag = strtolower( $tag );

		return in_array( $tag, $this->get_allowed_text_tags(), true ) ? $tag : 'div';
	}

	/**
	 * Render an icon/text wrapper with optional link.
	 *
	 * @param string               $wrapper_class Wrapper class name.
	 * @param string               $value_class Value class name.
	 * @param string               $value Value text.
	 * @param string               $tag HTML tag.
	 * @param string               $link Optional URL.
	 * @param string               $link_class Optional link class.
	 * @return void
	 */
	protected function render_icon_text_markup(
		string $wrapper_class,
		string $value_class,
		string $value,
		string $tag = 'div',
		string $link = '',
		string $link_class = ''
	): void {
		if ( '' === trim( $value ) ) {
			return;
		}

		$tag = $this->sanitize_text_tag( $tag );

		echo '<div class="' . esc_attr( $wrapper_class ) . '">';
		printf( '<%1$s class="%2$s">', esc_attr( $tag ), esc_attr( $value_class ) );

		if ( '' !== $link ) {
			printf(
				'<a class="%1$s" href="%2$s">%3$s</a>',
				esc_attr( '' !== $link_class ? $link_class : $value_class . '__link' ),
				esc_url( $link ),
				esc_html( $value )
			);
		} else {
			echo esc_html( $value );
		}

		printf( '</%s>', esc_attr( $tag ) );
		echo '</div>';
	}
}
