<?php
/**
 * Single listing contact owner form widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleSectionWidget;
use Elementor\Controls_Manager;

class SingleListingContactOwnerFormWidget extends AbstractSingleSectionWidget {

	public function get_name(): string {
		return 'directorist_single_listing_contact_owner_form';
	}

	public function get_title(): string {
		return __( 'Contact Owner Form', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-mail';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'contact', 'owner', 'form' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();

		$this->start_controls_section(
			'section_contact_owner_content',
			[
				'label' => __( 'Contact Owner Form', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'section_title',
			[
				'label'       => __( 'Section Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Contact Listings Owner Form', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->add_control(
			'section_icon',
			[
				'label'       => __( 'Section Icon', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'las la-phone',
				'placeholder' => 'las la-phone',
			]
		);

		$this->add_control(
			'contact_name_enable',
			[
				'label'        => __( 'Enable Name Field', 'directorist-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'directorist-elementor' ),
				'label_off'    => __( 'No', 'directorist-elementor' ),
				'return_value' => '1',
				'default'      => '1',
			]
		);

		$this->add_control(
			'contact_name_placeholder',
			[
				'label'       => __( 'Name Placeholder', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Name', 'directorist-elementor' ),
				'label_block' => true,
				'condition'   => [
					'contact_name_enable' => '1',
				],
			]
		);

		$this->add_control(
			'contact_email_placeholder',
			[
				'label'       => __( 'Email Placeholder', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Email', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->add_control(
			'contact_message_placeholder',
			[
				'label'       => __( 'Message Placeholder', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Message...', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->end_controls_section();

		$this->register_single_section_style_controls(
			'section_contact_owner_style',
			__( 'Contact Owner Form', 'directorist-elementor' ),
			'.directorist-card-contact-owner',
			'.directorist-card-contact-owner .directorist-card__header__title',
			'.directorist-card-contact-owner .directorist-card__body'
		);
	}

	protected function render(): void {
		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_single_section_placeholder(
				__( 'Place this widget inside a Directorist single listing template to render the contact owner form.', 'directorist-elementor' )
			);
			return;
		}

		$bridge = DirectoristBridge::get_instance();
		$bridge->ensure_single_listing_assets( 'single/section-contact_listings_owner' );

		$settings     = $this->get_settings_for_display();
		$existing     = $bridge->get_single_listing_section_data( $listing_id, 'contact_listings_owner' );
		$section_data = wp_parse_args(
			$existing,
			[
				'type'        => 'other_widgets',
				'widget_name' => 'contact_listings_owner',
				'label'       => __( 'Contact Listings Owner Form', 'directorist-elementor' ),
				'icon'        => 'las la-phone',
				'fields'      => [
					'contact_name' => [
						'widget_child_name' => 'contact_name',
						'enable'            => true,
						'placeholder'       => __( 'Name', 'directorist-elementor' ),
					],
					'contact_email' => [
						'widget_child_name' => 'contact_email',
						'placeholder'       => __( 'Email', 'directorist-elementor' ),
					],
					'contact_message' => [
						'widget_child_name' => 'contact_message',
						'placeholder'       => __( 'Message...', 'directorist-elementor' ),
					],
				],
			]
		);

		$section_data['label'] = '' !== trim( (string) ( $settings['section_title'] ?? '' ) )
			? sanitize_text_field( (string) $settings['section_title'] )
			: (string) $section_data['label'];
		$section_data['icon'] = '' !== trim( (string) ( $settings['section_icon'] ?? '' ) )
			? sanitize_text_field( (string) $settings['section_icon'] )
			: (string) $section_data['icon'];

		if ( empty( $section_data['fields'] ) || ! is_array( $section_data['fields'] ) ) {
			$section_data['fields'] = [];
		}

		$this->upsert_contact_field(
			$section_data['fields'],
			'contact_name',
			[
				'enable'      => ! empty( $settings['contact_name_enable'] ),
				'placeholder' => sanitize_text_field( (string) ( $settings['contact_name_placeholder'] ?? __( 'Name', 'directorist-elementor' ) ) ),
			]
		);

		$this->upsert_contact_field(
			$section_data['fields'],
			'contact_email',
			[
				'placeholder' => sanitize_text_field( (string) ( $settings['contact_email_placeholder'] ?? __( 'Email', 'directorist-elementor' ) ) ),
			]
		);

		$this->upsert_contact_field(
			$section_data['fields'],
			'contact_message',
			[
				'placeholder' => sanitize_text_field( (string) ( $settings['contact_message_placeholder'] ?? __( 'Message...', 'directorist-elementor' ) ) ),
			]
		);

		$output = $bridge->render_single_listing_section( $listing_id, $section_data );

		if ( '' === $output ) {
			if ( $this->is_editor_context() ) {
				$this->render_single_section_placeholder(
					__( 'Contact form is unavailable for the current preview listing.', 'directorist-elementor' )
				);
			}
			return;
		}

		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Upsert a contact owner field config.
	 *
	 * @param array<int|string,array<string,mixed>> $fields Contact field collection.
	 * @param string                                $widget_child_name Field key.
	 * @param array<string,mixed>                   $overrides Overrides.
	 * @return void
	 */
	protected function upsert_contact_field( array &$fields, string $widget_child_name, array $overrides ): void {
		$field_index = null;

		foreach ( $fields as $index => $field_data ) {
			if ( ! is_array( $field_data ) ) {
				continue;
			}

			if ( $widget_child_name === (string) ( $field_data['widget_child_name'] ?? '' ) ) {
				$field_index = $index;
				break;
			}
		}

		if ( null === $field_index ) {
			$field_index = $widget_child_name;
			$fields[ $field_index ] = [
				'widget_child_name' => $widget_child_name,
			];
		}

		$fields[ $field_index ] = array_merge( $fields[ $field_index ], $overrides );
	}
}
