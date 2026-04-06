<?php
/**
 * Single listing FormGent form widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractExtensionWidget;
use Elementor\Controls_Manager;

class SingleListingFormgentFormWidget extends AbstractExtensionWidget {

	public function get_name(): string {
		return 'directorist_single_listing_formgent_form';
	}

	public function get_title(): string {
		return __( 'FormGent Form', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-form-horizontal';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'formgent', 'form', 'extension' ] );
	}

	protected function get_extension_slug(): string {
		return 'formgent';
	}

	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();
		$form_options = DirectoristBridge::get_instance()->get_formgent_form_options();

		$this->start_controls_section(
			'section_formgent_content',
			[
				'label' => __( 'FormGent Form', 'directorist-elementor' ),
			]
		);

		if ( empty( $form_options ) ) {
			$this->add_control(
				'formgent_forms_notice',
				[
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'No FormGent forms were found. Create a form first to use this widget.', 'directorist-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				]
			);
		} else {
			$this->add_control(
				'form_id',
				[
					'label'       => __( 'Form', 'directorist-elementor' ),
					'type'        => Controls_Manager::SELECT2,
					'default'     => (string) ( array_key_first( $form_options ) ?? '' ),
					'options'     => $form_options,
					'label_block' => true,
					'description' => __( 'Select the FormGent form to render inside the single listing template.', 'directorist-elementor' ),
				]
			);
		}

		$this->end_controls_section();
	}

	protected function render_extension_widget( int $listing_id ): void {
		$form_id = trim( (string) ( $this->get_settings_for_display()['form_id'] ?? '' ) );

		if ( '' === $form_id ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'Set a Form ID to render the FormGent form.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$output = DirectoristBridge::get_instance()->render_single_listing_field(
			$listing_id,
			[
				'widget_group' => 'other_widgets',
				'widget_name'  => 'formgent-form',
				'value'        => sanitize_text_field( $form_id ),
			]
		);

		if ( '' === $output ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'FormGent output is unavailable for the current preview listing.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
