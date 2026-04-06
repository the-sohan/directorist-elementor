<?php
/**
 * Single listing share widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractSingleActionWidget;
use Elementor\Controls_Manager;

class SingleListingShareWidget extends AbstractSingleActionWidget {

	public function get_name(): string {
		return 'directorist_single_listing_share';
	}

	public function get_title(): string {
		return __( 'Share', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-share-arrow';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'share', 'social' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_single_listing_preview_controls();
		$this->register_single_action_content_controls(
			'section_share_content',
			__( 'Share', 'directorist-elementor' ),
			[
				'default_label' => __( 'Share', 'directorist-elementor' ),
				'default_icon'  => [
					'value'   => 'fas fa-share-alt',
					'library' => 'fa-solid',
				],
			]
		);

		$this->start_controls_section(
			'section_share_options',
			[
				'label' => __( 'Share Options', 'directorist-elementor' ),
			]
		);

		$this->add_control(
			'view_type',
			[
				'label'   => __( 'View Type', 'directorist-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'popup',
				'options' => [
					'popup'  => __( 'Popup', 'directorist-elementor' ),
					'inline' => __( 'Inline', 'directorist-elementor' ),
					'block'  => __( 'Block', 'directorist-elementor' ),
				],
			]
		);

		$this->end_controls_section();

		$this->register_single_action_style_controls(
			'section_share_style',
			__( 'Share Button', 'directorist-elementor' ),
			'.directorist-gbi-share-trigger'
		);
	}

	protected function render(): void {
		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			$this->render_single_action_placeholder(
				__( 'Place this widget inside a Directorist single listing template to render the Share action.', 'directorist-elementor' )
			);
			return;
		}

		$bridge  = DirectoristBridge::get_instance();
		$listing = $bridge->get_single_listing_instance( $listing_id );

		if ( ! $listing || ! method_exists( $listing, 'social_share_data' ) ) {
			return;
		}

		$bridge->ensure_single_listing_assets( 'single/fields/share' );

		$settings = $this->get_settings_for_display();
		$parts    = $this->get_single_action_parts(
			$settings,
			[
				'label' => __( 'Share', 'directorist-elementor' ),
				'icon'  => [
					'value'   => 'fas fa-share-alt',
					'library' => 'fa-solid',
				],
			]
		);
		$view_type = sanitize_key( (string) ( $settings['view_type'] ?? 'popup' ) );
		$view_type = in_array( $view_type, [ 'popup', 'inline', 'block' ], true ) ? $view_type : 'popup';

		$social_links = (array) $bridge->with_listing_post_context(
			$listing_id,
			static function () use ( $listing ): array {
				return (array) $listing->social_share_data();
			}
		);

		if ( empty( $social_links ) ) {
			if ( $this->is_editor_context() ) {
				$this->render_single_action_placeholder(
					__( 'No share destinations are available for the current preview listing.', 'directorist-elementor' )
				);
			}
			return;
		}

		echo '<div class="directorist-elementor-single-action directorist-elementor-single-action--share">';
		printf(
			'<div class="directorist-social-share directorist-gbi-share directorist-gbi-share-view-%1$s"><button type="button" class="%2$s" aria-label="%3$s">%4$s</button><ul class="directorist-social-share-links">',
			esc_attr( $view_type ),
			esc_attr( 'directorist-single-listing-action directorist-btn directorist-btn-sm directorist-btn-light directorist-gbi-share-trigger' ),
			esc_attr( $parts['label'] ),
			wp_kses_post( $parts['content'] )
		);

		foreach ( $social_links as $social ) {
			if ( ! is_array( $social ) ) {
				continue;
			}

			$link  = (string) ( $social['link'] ?? '#' );
			$icon  = (string) ( $social['icon'] ?? 'las la-share-alt' );
			$title = (string) ( $social['title'] ?? '' );

			echo '<li class="directorist-social-links__item"><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">';
			if ( function_exists( 'directorist_icon' ) ) {
				ob_start();
				directorist_icon( $icon );
				echo wp_kses_post( (string) ob_get_clean() );
			}
			echo esc_html( $title );
			echo '</a></li>';
		}

		echo '</ul></div></div>';
	}
}
