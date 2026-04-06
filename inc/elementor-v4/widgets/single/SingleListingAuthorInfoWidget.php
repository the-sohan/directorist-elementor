<?php
/**
 * Single listing author info widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleSectionWidget;
use Elementor\Controls_Manager;

class SingleListingAuthorInfoWidget extends AbstractSingleSectionWidget {

	public function get_name(): string {
		return 'directorist_single_listing_author_info';
	}

	public function get_title(): string {
		return __( 'Author Info', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-person';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'author', 'profile' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();

		$this->start_controls_section(
			'section_author_info_content',
			[
				'label' => __( 'Author Info', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'section_title',
			[
				'label'       => __( 'Section Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Author Info', 'directorist-elementor' ),
				'label_block' => true,
			]
		);

		$this->add_control(
			'display_email',
			[
				'label'   => __( 'Display Email', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'public',
				'options' => [
					'public'    => __( 'Public', 'directorist-elementor' ),
					'logged_in' => __( 'Logged In Users', 'directorist-elementor' ),
					'hidden'    => __( 'Hidden', 'directorist-elementor' ),
				],
			]
		);

		$this->end_controls_section();

		$this->register_single_section_style_controls(
			'section_author_info_style',
			__( 'Author Info', 'directorist-elementor' ),
			'.directorist-card-author-info',
			'.directorist-card-author-info .directorist-card__header__title',
			'.directorist-card-author-info .directorist-card__body, .directorist-card-author-info .directorist-single-author-info'
		);
	}

	protected function render(): void {
		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_single_section_placeholder(
				__( 'Place this widget inside a Directorist single listing template to render author information.', 'directorist-elementor' )
			);
			return;
		}

		$bridge = DirectoristBridge::get_instance();
		$bridge->ensure_single_listing_assets( 'single/section-author_info' );

		$settings     = $this->get_settings_for_display();
		$existing     = $bridge->get_single_listing_section_data( $listing_id, 'author_info' );
		$section_data = wp_parse_args(
			$existing,
			[
				'type'          => 'other_widgets',
				'widget_name'   => 'author_info',
				'label'         => __( 'Author Info', 'directorist-elementor' ),
				'display_email' => 'public',
			]
		);

		$section_data['label'] = '' !== trim( (string) ( $settings['section_title'] ?? '' ) )
			? sanitize_text_field( (string) $settings['section_title'] )
			: (string) $section_data['label'];

		$display_email = sanitize_key( (string) ( $settings['display_email'] ?? $section_data['display_email'] ?? 'public' ) );
		if ( in_array( $display_email, [ 'public', 'logged_in', 'hidden' ], true ) ) {
			$section_data['display_email'] = $display_email;
		}

		$output = $bridge->render_single_listing_section( $listing_id, $section_data );

		if ( '' === $output ) {
			if ( $this->is_editor_context() ) {
				$this->render_single_section_placeholder(
					__( 'Author information is unavailable for the current preview listing.', 'directorist-elementor' )
				);
			}
			return;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted Directorist section template output.
		echo $output;
	}
}
