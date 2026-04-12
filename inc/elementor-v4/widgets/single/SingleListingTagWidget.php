<?php
/**
 * Single listing tag widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Single;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\Widgets\Base\AbstractIconTextFieldWidget;
use Elementor\Controls_Manager;

class SingleListingTagWidget extends AbstractIconTextFieldWidget {

	public function get_name(): string {
		return 'directorist_single_listing_tag';
	}

	public function get_title(): string {
		return __( 'Tag', 'directorist-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-tags';
	}

	public function get_keywords(): array {
		return array_merge( parent::get_keywords(), [ 'single', 'tag', 'tags', 'taxonomy' ] );
	}

	protected function register_widget_controls(): void {
		$this->register_icon_text_content_controls(
			'section_tag_content',
			__( 'Tag', 'directorist-elementor' ),
			[
				'default_icon'       => [
					'value'   => 'fas fa-tag',
					'library' => 'fa-solid',
				],
				'default_label_text' => __( 'Tags:', 'directorist-elementor' ),
			]
		);

		$this->start_injection( [ 'at' => 'after', 'of' => 'html_tag' ] );

		$this->add_control(
			'separator',
			[
				'label'   => __( 'Separator', 'directorist-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => ', ',
			]
		);

		$this->end_injection();

		$this->register_icon_text_style_controls(
			'section_tag_style',
			__( 'Tag', 'directorist-elementor' ),
			'.directorist-elementor-listing-card-tag'
		);
	}

	protected function render(): void {
		$listing_id = $this->resolve_listing_id();

		if ( $listing_id <= 0 ) {
			if ( $this->is_editor_context() ) {
				echo wp_kses_post(
					$this->render_placeholder(
						__( 'Tag', 'directorist-elementor' ),
						__( 'Place this widget inside Listing Card Template or a Directorist single listing template to render listing tags.', 'directorist-elementor' )
					)
				);
			}
			return;
		}

		$settings  = $this->get_settings_for_display();
		$separator = isset( $settings['separator'] ) ? sanitize_text_field( (string) $settings['separator'] ) : ', ';
		$value     = DirectoristBridge::get_instance()->get_listing_tags_label( $listing_id, '' !== $separator ? $separator : ', ' );

		if ( '' === $value ) {
			return;
		}

		$this->render_icon_text_markup(
			'directorist-elementor-listing-card-tag',
			'directorist-elementor-listing-card-field__value',
			$value,
			(string) ( $settings['html_tag'] ?? 'div' ),
			'',
			'directorist-elementor-listing-card-field__link',
			'yes' === ( $settings['show_icon'] ?? 'yes' ) ? $this->get_icon_markup( $settings['field_icon'] ?? [] ) : '',
			'yes' === ( $settings['show_label'] ?? '' ) ? (string) ( $settings['label_text'] ?? '' ) : ''
		);
	}

	/**
	 * Resolve listing id from runtime context.
	 *
	 * Keep the same single-template fallback behavior as single widgets while
	 * still using the preset-field control model.
	 *
	 * @return int
	 */
	protected function resolve_listing_id(): int {
		$context_listing_id = $this->get_current_listing_id();

		if ( $context_listing_id > 0 ) {
			return $context_listing_id;
		}

		$document_preview_listing_id = $this->resolve_single_listing_fallback_id();

		if ( $document_preview_listing_id > 0 ) {
			return $document_preview_listing_id;
		}

		if ( $this->is_editor_context() ) {
			return $this->resolve_editor_fallback_listing_id();
		}

		return 0;
	}

	/**
	 * Resolve an editor fallback listing id, scoped to a directory-specific
	 * single template when applicable.
	 *
	 * @return int
	 */
	protected function resolve_editor_fallback_listing_id(): int {
		$post_type = DirectoristBridge::get_instance()->get_listing_post_type();

		$query_args = [
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'posts_per_page'      => 1,
			'orderby'             => 'date',
			'order'               => 'DESC',
			'fields'              => 'ids',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		];

		$directory_type_id = $this->resolve_document_directory_type_id();

		if ( $directory_type_id > 0 ) {
			$query_args['meta_query'] = [
				[
					'key'     => '_directory_type',
					'value'   => (string) $directory_type_id,
					'compare' => '=',
				],
			];
		}

		$fallback_query = new \WP_Query( $query_args );
		$fallback_id    = ! empty( $fallback_query->posts ) ? (int) $fallback_query->posts[0] : 0;
		wp_reset_postdata();

		if ( $fallback_id <= 0 && $directory_type_id > 0 ) {
			unset( $query_args['meta_query'] );
			$retry_query = new \WP_Query( $query_args );
			$fallback_id = ! empty( $retry_query->posts ) ? (int) $retry_query->posts[0] : 0;
			wp_reset_postdata();
		}

		return $fallback_id;
	}

	/**
	 * Resolve the current directory-specific single document id from Elementor.
	 *
	 * @return int
	 */
	protected function resolve_document_directory_type_id(): int {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return 0;
		}

		$current_document = \Elementor\Plugin::$instance->documents->get_current();
		if ( ! $current_document || ! method_exists( $current_document, 'get_name' ) ) {
			return 0;
		}

		$doc_type = $current_document->get_name();
		$prefix   = 'directorist-single-listing-directory-';

		if ( 0 !== strpos( $doc_type, $prefix ) ) {
			return 0;
		}

		return absint( substr( $doc_type, strlen( $prefix ) ) );
	}
}
