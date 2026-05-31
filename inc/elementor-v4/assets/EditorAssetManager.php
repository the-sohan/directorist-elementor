<?php
/**
 * Elementor editor asset manager.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Assets;

use DirectoristElementor\ElementorV4\Bridge\DirectoristBridge;
use DirectoristElementor\Core\Plugin;
use DirectoristElementor\Traits\Singleton;
use Elementor\Plugin as ElementorPlugin;

class EditorAssetManager {
	use Singleton;

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		add_action( 'elementor/editor/before_enqueue_scripts', [ $this, 'enqueue_nested_editor_scripts' ] );
		add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'enqueue_editor_scripts' ] );
		add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'enqueue_editor_styles' ] );
	}

	/**
	 * Enqueue nested-elements editor bindings before Elementor bootstraps canvas views.
	 *
	 * @return void
	 */
	public function enqueue_nested_editor_scripts(): void {
		if ( ! ElementorPlugin::$instance->experiments->is_feature_active( 'nested-elements', true ) ) {
			return;
		}

		$asset_relative_path = 'assets/js/directorist-nested-editor.js';

		wp_enqueue_script(
			'directorist-elementor-v4-nested-editor',
			Plugin::$plugin_url . $asset_relative_path,
			[ 'jquery', 'elementor-editor', 'nested-elements' ],
			$this->resolve_asset_version( $asset_relative_path ),
			true
		);

		wp_add_inline_script(
			'directorist-elementor-v4-nested-editor',
			'window.directoristElementorV4Editor = ' . wp_json_encode( $this->get_editor_config() ) . ';',
			'before'
		);
	}

	/**
	 * Enqueue editor-only behavior for context-aware widget availability.
	 *
	 * @return void
	 */
	public function enqueue_editor_scripts(): void {
		// The single-map preview is rendered over AJAX, so its frontend map assets
		// must already be available inside the editor canvas before the HTML swap.
		DirectoristBridge::get_instance()->ensure_single_listing_assets( 'single/fields/map' );

		$asset_relative_path = 'assets/js/editor-context.js';

		wp_enqueue_script(
			'directorist-elementor-v4-editor',
			Plugin::$plugin_url . $asset_relative_path,
			[ 'jquery', 'elementor-editor' ],
			$this->resolve_asset_version( $asset_relative_path ),
			true
		);

		wp_add_inline_script(
			'directorist-elementor-v4-editor',
			'window.directoristElementorV4Editor = window.directoristElementorV4Editor || ' . wp_json_encode( $this->get_editor_config() ) . ';',
			'before'
		);
	}

	/**
	 * Add minimal styles for scaffold widgets in the editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_styles(): void {
		wp_add_inline_style(
			'elementor-editor',
			AssetManager::get_inline_styles()
		);
	}

	/**
	 * Build shared editor config for client-side branch UX.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_editor_config(): array {
		return [
			'directoryOptions' => array_map(
				'strval',
				DirectoristBridge::get_instance()->get_directory_options()
			),
			'directorySlugOptions' => array_map(
				'strval',
				DirectoristBridge::get_instance()->get_directory_slug_options()
			),
			'viewLabels'       => [
				'grid' => __( 'Grid', 'directorist-elementor' ),
				'list' => __( 'List', 'directorist-elementor' ),
				'map'  => __( 'Map', 'directorist-elementor' ),
			],
			'listingPostType'  => (string) DirectoristBridge::get_instance()->get_listing_post_type(),
			'strings'          => [
				'directoryFallback'  => __( 'Directory', 'directorist-elementor' ),
				'firstSelectedDirectory' => __( 'Use First Selected Directory', 'directorist-elementor' ),
				'cardTemplateTitle'  => __( 'Listing Card Template', 'directorist-elementor' ),
				'activeBranchPrefix' => __( 'Editing', 'directorist-elementor' ),
				'editingGridCard'    => __( 'Editing Grid Card', 'directorist-elementor' ),
				'editingListCard'    => __( 'Editing List Card', 'directorist-elementor' ),
				'editingMapCard'     => __( 'Editing Map Card', 'directorist-elementor' ),
			],
			'preview'          => [
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'directorist_elementor_v4_preview' ),
				'actions' => [
					'loop'            => 'directorist_elementor_v4_preview_loop',
					'cardTemplate'    => 'directorist_elementor_v4_preview_card_template',
					'loopUtility'     => 'directorist_elementor_v4_preview_loop_utility',
					'singleMap'       => 'directorist_elementor_v4_preview_single_map',
					'relatedListings' => 'directorist_elementor_v4_preview_related_listings',
					'taxonomyArchive' => 'directorist_elementor_v4_preview_taxonomy_archive',
					'pricingPlans'    => 'directorist_elementor_v4_preview_pricing_plans',
					'authorProfile'   => 'directorist_elementor_v4_preview_author_profile',
				],
			],
		];
	}

	/**
	 * Resolve a stable asset version with local cache busting in development.
	 *
	 * @param string $relative_path Asset path relative to the plugin root.
	 * @return string
	 */
	protected function resolve_asset_version( string $relative_path ): string {
		$asset_path = trailingslashit( Plugin::$plugin_path ) . ltrim( $relative_path, '/\\' );

		if ( file_exists( $asset_path ) ) {
			return (string) filemtime( $asset_path );
		}

		return Plugin::$version;
	}
}
