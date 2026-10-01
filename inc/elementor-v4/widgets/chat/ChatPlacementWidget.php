<?php
/**
 * Elementor placement for the shared Directorist AI chat renderer.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Chat;

use DirectoristAIPro\Chat\Placement;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractDirectoristWidget;
use Elementor\Controls_Manager;

/** Only appearance and placement settings cross into the shared renderer. */
final class ChatPlacementWidget extends AbstractDirectoristWidget {
	/** Load the shared renderer before Elementor initializes the preview. */
	public function get_script_depends(): array {
		if ( ! class_exists( Placement::class ) || ! method_exists( Placement::class, 'register_assets' ) ) {
			return array();
		}
		Placement::register_assets();
		return wp_script_is( 'directorist-ai-pro-chat', 'registered' ) ? array( 'directorist-ai-pro-chat' ) : array();
	}

	/** Match the shared renderer stylesheet to the widget lifecycle. */
	public function get_style_depends(): array {
		if ( ! class_exists( Placement::class ) || ! method_exists( Placement::class, 'register_assets' ) ) {
			return array();
		}
		Placement::register_assets();
		return wp_style_is( 'directorist-ai-pro-chat', 'registered' ) ? array( 'directorist-ai-pro-chat' ) : array();
	}

	public function get_name(): string {
		return 'directorist_ai_chat';
	}

	public function get_title(): string {
		return __( 'Directorist AI Chat', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-comments';
	}

	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_OTHERS;
	}

	protected function register_widget_controls(): void {
		$this->start_controls_section(
			'chat_placement',
			array( 'label' => __( 'Chat placement', 'directorist-elementor' ) )
		);
		$this->add_control(
			'preset_id',
			array(
				'label'       => __( 'Appearance preset', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Site default', 'directorist-elementor' ),
				'description' => __( 'Leave empty to inherit the site or directory preset.', 'directorist-elementor' ),
			)
		);
		$this->add_control(
			'directory_id',
			array(
				'label'       => __( 'Directory ID', 'directorist-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'step'        => 1,
				'default'     => 0,
				'description' => __( 'Leave at zero to use the current directory context.', 'directorist-elementor' ),
			)
		);
		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Display', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inline',
				'options' => array(
					'inline'   => __( 'Inline', 'directorist-elementor' ),
					'launcher' => __( 'Launcher', 'directorist-elementor' ),
				),
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'chat_appearance',
			array( 'label' => __( 'Appearance overrides', 'directorist-elementor' ) )
		);
		foreach ( array(
			'accent_color'     => __( 'Accent color', 'directorist-elementor' ),
			'background_color' => __( 'Background color', 'directorist-elementor' ),
			'text_color'       => __( 'Text color', 'directorist-elementor' ),
		) as $key => $label ) {
			$this->add_control( $key, array( 'label' => $label, 'type' => Controls_Manager::COLOR ) );
		}
		$this->add_control( 'border_radius', array( 'label' => __( 'Corner radius', 'directorist-elementor' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'max' => 32, 'step' => 1 ) );
		$this->add_control( 'max_width', array( 'label' => __( 'Maximum width', 'directorist-elementor' ), 'type' => Controls_Manager::NUMBER, 'min' => 280, 'max' => 900, 'step' => 1 ) );
		$this->end_controls_section();
	}

	protected function render(): void {
		if ( ! class_exists( Placement::class ) ) {
			echo '<div class="directorist-ai-chat-unavailable" role="status">' . esc_html__( 'Directorist AI Chat is unavailable.', 'directorist-elementor' ) . '</div>';
			return;
		}
		$raw = $this->get_settings_for_display();
		$settings = array(
			'mode'        => 'launcher' === ( $raw['mode'] ?? null ) ? 'launcher' : 'inline',
			'instance_id' => 'elementor-' . $this->get_id(),
		);
		if ( is_string( $raw['preset_id'] ?? null ) && '' !== trim( $raw['preset_id'] ) ) {
			$preset_id = sanitize_key( $raw['preset_id'] );
			if ( '' !== $preset_id ) {
				$settings['preset_id'] = $preset_id;
			}
		}
		if ( isset( $raw['directory_id'] ) && is_scalar( $raw['directory_id'] ) && ctype_digit( (string) $raw['directory_id'] ) && (int) $raw['directory_id'] > 0 ) {
			$settings['directory_id'] = (string) (int) $raw['directory_id'];
		}
		$style = array();
		foreach ( array( 'accent_color', 'background_color', 'text_color' ) as $key ) {
			if ( is_string( $raw[ $key ] ?? null ) && preg_match( '/^#[a-fA-F0-9]{6}$/D', $raw[ $key ] ) ) {
				$style[ $key ] = $raw[ $key ];
			}
		}
		foreach ( array( 'border_radius' => array( 0, 32 ), 'max_width' => array( 280, 900 ) ) as $key => $range ) {
			if ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) && ctype_digit( (string) $raw[ $key ] ) ) {
				$value = (int) $raw[ $key ];
				if ( $value >= $range[0] && $value <= $range[1] ) {
					$style[ $key ] = $value;
				}
			}
		}
		if ( $style ) {
			$settings['style'] = $style;
		}
		// Placement owns escaping, actor scope and a unique mount for each render.
		echo Placement::render( $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
