<?php
/**
 * Base single listing widget.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Widgets\Base;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\CategoryRegistrar;
use Elementor\Controls_Manager;

abstract class AbstractSingleListingWidget extends AbstractLoopAwareWidget {

	/**
	 * Single listing widgets belong to the "Others Fields" category by default.
	 *
	 * @return string
	 */
	protected function get_directorist_category_slug(): string {
		return CategoryRegistrar::CATEGORY_OTHERS;
	}

	/**
	 * Register shared preview controls for single listing widgets.
	 *
	 * @return void
	 */
	protected function register_single_listing_preview_controls(): void {
		$options = DirectoristBridge::get_instance()->get_recent_listing_options(20);

		$this->start_controls_section(
			'section_single_listing_preview',
			[
				'label' => __( 'Preview', 'directorist-elementor' ),
			]
		);

		if ( empty( $options ) ) {
			$this->add_control(
				'preview_listing_notice',
				[
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'No published Directorist listings were found for editor preview.', 'directorist-elementor' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				]
			);
		} else {
			$this->add_control(
				'preview_listing_id',
				[
					'label'       => __( 'Preview Listing', 'directorist-elementor' ),
					'type'        => Controls_Manager::SELECT2,
					'label_block' => true,
					'options'     => $options,
				]
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Resolve listing id from runtime context.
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
			$settings = $this->get_settings_for_display();
			$preview_listing_id = absint( $settings['preview_listing_id'] ?? 0 );

			if ( $preview_listing_id > 0 ) {
				return $preview_listing_id;
			}
		}

		return 0;
	}

	/**
	 * Resolve directory type id from runtime context.
	 *
	 * @return int
	 */
	protected function resolve_directory_type_id(): int {
		$context_directory_type_id = $this->get_current_directory_type_id();

		if ( $context_directory_type_id > 0 ) {
			return $context_directory_type_id;
		}

		$listing_id = $this->resolve_listing_id();

		return DirectoristBridge::get_instance()->get_listing_directory_type_id( $listing_id );
	}
}
