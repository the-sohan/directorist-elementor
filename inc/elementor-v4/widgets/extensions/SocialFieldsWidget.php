<?php
/**
 * Social/share extension widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Extensions;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractExtensionWidget;
use Elementor\Controls_Manager;

class SocialFieldsWidget extends AbstractExtensionWidget {

	/**
	 * Social fields follow Gutenberg's preset field grouping.
	 *
	 * @return string
	 */
	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_PRESET;
	}

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'directorist_social_fields';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Social Fields', 'directorist-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-share-arrow';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int,string>
	 */
	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'social', 'share', 'extension' ] );
	}

	/**
	 * Get required extension slug.
	 *
	 * @return string
	 */
	protected function get_extension_slug(): string {
		return 'social';
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();

		$this->start_controls_section(
			'section_social_content',
			[
				'label' => __( 'Content', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'section_title',
			[
				'label'       => __( 'Section Title', 'directorist-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Social Info', 'directorist-elementor' ),
				'placeholder' => __( 'Social Info', 'directorist-elementor' ),
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render active extension output.
	 *
	 * @param int $listing_id Listing id.
	 * @return void
	 */
	protected function render_extension_widget( int $listing_id ): void {
		$share_allowed       = DirectoristBridge::get_instance()->is_preset_widget_allowed( $listing_id, 'share' );
		$social_info_allowed = DirectoristBridge::get_instance()->is_preset_widget_allowed( $listing_id, 'social_info' );

		if ( ! $share_allowed && ! $social_info_allowed ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'The current directory schema does not expose share or social info for this listing.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$content = '';

		if ( $share_allowed ) {
			$content = DirectoristBridge::get_instance()->render_single_listing_field(
				$listing_id,
				[
					'widget_group' => 'other_widgets',
					'widget_name'  => 'share',
				]
			);
		}

		if ( '' === $content && $social_info_allowed ) {
			$content = DirectoristBridge::get_instance()->render_single_listing_field(
				$listing_id,
				[
					'widget_group' => 'other_widgets',
					'widget_name'  => 'social_info',
				]
			);
		}

		if ( '' === $content ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						$this->get_title(),
						__( 'No social content was found for the current preview listing.', 'directorist-elementor' )
					)
				);
			}

			return;
		}

		$section_title = sanitize_text_field( (string) ( $this->get_settings_for_display()['section_title'] ?? '' ) );

		echo '<div class="directorist-elementor-extension directorist-elementor-extension--social">';

		if ( '' !== $section_title ) {
			printf(
				'<header class="directorist-elementor-extension__header"><h3 class="directorist-elementor-extension__title">%s</h3></header>',
				esc_html( $section_title )
			);
		}

		echo '<div class="directorist-elementor-extension__content">';
		echo wp_kses_post( $content );
		echo '</div>';
		echo '</div>';
	}
}
