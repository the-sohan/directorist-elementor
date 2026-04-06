<?php
/**
 * Directorist single-listing Theme Builder document.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\ThemeBuilder\Documents;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\ElementorV4\ThemeBuilder\Conditions\DirectoristListingCondition;
use Elementor\Controls_Manager;
use Elementor\DB;
use ElementorPro\Modules\ThemeBuilder\Documents\Single_Base;
use ElementorPro\Modules\ThemeBuilder\Documents\Theme_Document;
use ElementorPro\Modules\ThemeBuilder\Documents\Theme_Page_Document;
use ElementorPro\Modules\ThemeBuilder\Module as ThemeBuilderModule;

class SingleListing extends Single_Base {
	/**
	 * Get document properties.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_properties() {
		$properties = parent::get_properties();

		$properties['location']       = 'single';
		$properties['condition_type'] = DirectoristListingCondition::NAME;
		$properties['export_group']   = Theme_Document::EXPORT_GROUP;

		return $properties;
	}

	/**
	 * Get document type.
	 *
	 * @return string
	 */
	public static function get_type() {
		return 'directorist-single-listing';
	}

	/**
	 * Get document title.
	 *
	 * @return string
	 */
	public static function get_title() {
		return esc_html__( 'Single Listing', 'directorist-elementor' );
	}

	/**
	 * Get document plural title.
	 *
	 * @return string
	 */
	public static function get_plural_title() {
		return esc_html__( 'Single Listings', 'directorist-elementor' );
	}

	/**
	 * Site Editor icon.
	 *
	 * @return string
	 */
	protected static function get_site_editor_icon() {
		return 'eicon-single-post';
	}

	/**
	 * Site Editor tooltip content.
	 *
	 * @return array<string,string>
	 */
	protected static function get_site_editor_tooltip_data() {
		return [
			'title'     => esc_html__( 'What is a Single Listing Template?', 'directorist-elementor' ),
			'content'   => esc_html__( 'A single listing template lets you design the layout for Directorist listing pages and reuse it across all listings or specific directory types.', 'directorist-elementor' ),
			'tip'       => esc_html__( 'Create one default listing template, then add more templates with directory-type conditions for specialized layouts.', 'directorist-elementor' ),
			'docs'      => '',
			'video_url' => '',
		];
	}

	/**
	 * Single-listing templates are fully custom; they do not require the core
	 * Post Content widget the generic Single document expects.
	 *
	 * @param string $status Data status.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_elements_data( $status = DB::STATUS_PUBLISH ) {
		return Theme_Page_Document::get_elements_data( $status );
	}

	/**
	 * Save the template type and ensure a new template defaults to "all
	 * Directorist listings" if the user has not chosen a more specific
	 * condition yet.
	 *
	 * @return void
	 */
	public function save_template_type() {
		parent::save_template_type();

		if ( ! class_exists( '\\ElementorPro\\Modules\\ThemeBuilder\\Module' ) ) {
			return;
		}

		$conditions_manager = ThemeBuilderModule::instance()->get_conditions_manager();

		if ( ! $conditions_manager || ! empty( $conditions_manager->get_document_conditions( $this ) ) ) {
			return;
		}

		$conditions_manager->save_conditions(
			$this->get_main_id(),
			[
				[
					'include',
					DirectoristListingCondition::NAME,
				],
			]
		);
	}

	/**
	 * Register preview defaults for Directorist listings.
	 *
	 * @return void
	 */
	protected function register_controls() {
		parent::register_controls();

		$this->update_control(
			'preview_type',
			[
				'type'    => Controls_Manager::HIDDEN,
				'default' => 'single/' . DirectoristBridge::get_instance()->get_listing_post_type(),
			]
		);

		$latest_posts = get_posts(
			[
				'posts_per_page' => 1,
				'post_type'      => DirectoristBridge::get_instance()->get_listing_post_type(),
				'post_status'    => 'publish',
			]
		);

		if ( ! empty( $latest_posts[0] ) ) {
			$this->update_control(
				'preview_id',
				[
					'default' => (int) $latest_posts[0]->ID,
				]
			);
		}
	}

	/**
	 * Remote library category.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_remote_library_config() {
		$config = parent::get_remote_library_config();

		$config['category'] = 'single listing';

		return $config;
	}
}
