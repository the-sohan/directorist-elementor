<?php
/**
 * Base custom field widget for listing-card composition.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use Elementor\Controls_Manager;

abstract class AbstractCustomFieldWidget extends AbstractIconTextFieldWidget {

	/**
	 * Custom field widgets belong to the custom field category.
	 *
	 * @return string
	 */
	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_CUSTOM;
	}

	/**
	 * Custom field widgets should not inherit preset keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return [ 'directorist', 'directory', 'listing', 'card', 'custom' ];
	}

	/**
	 * Get the Directorist custom widget type handled by the widget.
	 *
	 * @return string
	 */
	abstract protected function get_custom_field_widget_name(): string;

	/**
	 * Register shared content controls for custom field widgets.
	 *
	 * @param string $section_id Elementor section id.
	 * @param string $label Section label.
	 * @param array  $args Optional control defaults.
	 * @return void
	 */
	protected function register_custom_field_content_controls( string $section_id, string $label, array $args = [] ): void {
		$defaults = [
			'default_icon'       => [
				'value'   => 'fas fa-circle',
				'library' => 'fa-solid',
			],
			'default_tag'        => 'div',
			'default_show_icon'  => 'yes',
			'default_show_label' => '',
			'default_label_text' => '',
			'supports_link'      => false,
		];
		$args     = array_merge( $defaults, $args );
		$options  = DirectoristBridge::get_instance()->get_custom_field_control_options( $this->get_custom_field_widget_name() );

		$this->start_controls_section(
			$section_id,
			[
				'label' => $label,
			]
		);

		if ( empty( $options ) ) {
			$this->add_control(
				'custom_field_notice',
				[
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'No matching custom fields were found across your directory types yet.', 'directorist-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				]
			);
		} else {
			$this->add_control(
				'custom_field',
				[
					'label'       => __( 'Custom Field', 'directorist-elementor' ),
					'type'        => Controls_Manager::SELECT2,
					'default'     => '',
					'options'     => $options,
					'label_block' => true,
					'description' => __( 'Choose which custom field this widget should render.', 'directorist-elementor' ),
				]
			);
		}

		$this->add_control(
			'show_icon',
			[
				'label'        => __( 'Show Icon', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => $args['default_show_icon'],
			]
		);

		$this->add_control(
			'field_icon',
			[
				'label'       => __( 'Icon', 'directorist-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'default'     => $args['default_icon'],
				'skin'        => 'inline',
				'label_block' => false,
				'condition'   => [
					'show_icon' => 'yes',
				],
			]
		);

		$this->add_control(
			'show_label',
			[
				'label'        => __( 'Show Label', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => 'yes',
				'default'      => $args['default_show_label'],
			]
		);

		$this->add_control(
			'label_text',
			[
				'label'       => __( 'Label Text', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $args['default_label_text'],
				'placeholder' => __( 'Defaults to the selected field label', 'directorist-elementor' ),
				'condition'   => [
					'show_label' => 'yes',
				],
			]
		);

		$this->add_control(
			'html_tag',
			[
				'label'   => __( 'HTML Tag', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => $args['default_tag'],
				'options' => [
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
				],
			]
		);

		if ( ! empty( $args['supports_link'] ) ) {
			$this->add_control(
				'link_to_value',
				[
					'label'        => __( 'Link Value', 'directorist-elementor' ),
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => __( 'Yes', 'directorist-elementor' ),
					'label_off'    => __( 'No', 'directorist-elementor' ),
					'return_value' => 'yes',
					'default'      => 'yes',
				]
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Get the selected custom field definition.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_selected_custom_field_definition(): array {
		$settings = $this->get_settings_for_display();

		return DirectoristBridge::get_instance()->resolve_custom_field_definition(
			(string) ( $settings['custom_field'] ?? '' ),
			$this->get_custom_field_widget_name()
		);
	}

	/**
	 * Resolve the label text to render for the selected field.
	 *
	 * @param array<string,mixed> $field_definition Selected field definition.
	 * @param array<string,mixed> $settings Widget settings.
	 * @return string
	 */
	protected function get_custom_field_label_text( array $field_definition, array $settings ): string {
		if ( 'yes' !== ( $settings['show_label'] ?? '' ) ) {
			return '';
		}

		$custom_label = trim( (string) ( $settings['label_text'] ?? '' ) );

		if ( '' !== $custom_label ) {
			return $custom_label;
		}

		return trim( (string) ( $field_definition['label'] ?? '' ) );
	}

	/**
	 * Get the base CSS class used by the custom widget.
	 *
	 * @return string
	 */
	protected function get_custom_field_base_class(): string {
		$slug = str_replace( 'directorist_listing_card_', '', $this->get_name() );

		return 'directorist-elementor-listing-card-' . str_replace( '_', '-', sanitize_key( $slug ) );
	}

	/**
	 * Get the base selector for style controls.
	 *
	 * @return string
	 */
	protected function get_custom_field_base_selector(): string {
		return '.' . $this->get_custom_field_base_class();
	}

	/**
	 * Render a standard custom-field placeholder.
	 *
	 * @param string $description Placeholder description.
	 * @return void
	 */
	protected function render_custom_field_context_placeholder( string $description ): void {
		if ( ! $this->is_editor_context() ) {
			return;
		}

		echo wp_kses_post(
			$this->render_placeholder(
				$this->get_title(),
				$description
			)
		);
	}
}
