<?php
/**
 * Optional inspect-only Elementor graph and semantic registration.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment -- Compact optional integration hooks.

/** Native services are registered only when the companion graph contracts exist. */
final class ElementorGraphRegistrar {
	public function hooks(): void {
		( new ElementorDraftConditionGuard() )->hooks();
		add_action( 'directorist_ai_pro_register_builder_graph_providers', array( $this, 'register_provider' ) );
		add_action( 'directorist_ai_pro_register_builder_semantic_rules', array( $this, 'register_rules' ) );
		add_action( 'directorist_ai_pro_register_builder_planning_policies', array( $this, 'register_policies' ) );
		add_action( 'directorist_ai_pro_register_builder_draft_adapters', array( $this, 'register_draft_adapter' ) );
		add_action( 'directorist_ai_pro_register_builder_page_publication_adapters', array( $this, 'register_page_publication_adapter' ) );
		add_action( 'directorist_ai_pro_register_builder_template_assignment_adapters', array( $this, 'register_template_assignment_adapter' ) );
		if ( did_action( 'plugins_loaded' ) ) {
			$this->enable_scoped_live();
		} else {
			add_action( 'plugins_loaded', array( $this, 'enable_scoped_live' ), 25 );
		}
		add_filter( 'directorist_ai_pro_builder_source_targets', array( $this, 'source_targets' ), 10, 2 );
	}

	/** Register only the independently certified native Pro generation after all plugins load. */
	public function enable_scoped_live(): void {
		$host      = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$qa        = defined( 'DIRECTORIST_AI_ELEMENTOR_SCOPED_LIVE_QA' ) && true === DIRECTORIST_AI_ELEMENTOR_SCOPED_LIVE_QA && ( in_array( $host, array( '127.0.0.1', 'localhost' ), true ) || str_ends_with( $host, '.invalid' ) );
		$certified = defined( 'ELEMENTOR_VERSION' ) && '4.2.1' === ELEMENTOR_VERSION && defined( 'ELEMENTOR_PRO_VERSION' ) && '4.0.4' === ELEMENTOR_PRO_VERSION && ! defined( 'IS_PRO_ELEMENTS' );
		if ( ! $certified && ! $qa ) {
			return;
		}
		$live = new ElementorScopedLiveApplyAdapter();
		$live->hooks();
		add_action( 'elementor/editor/after_enqueue_scripts', array( $this, 'enqueue_scoped_live_editor' ), 110 );
		add_action(
			'directorist_ai_pro_register_builder_scoped_live_adapters',
			static function ( $registry ) use ( $live ): void {
				if ( interface_exists( 'DirectoristAIPro\\Builder\\BuilderScopedLiveApplyAdapter' ) && class_exists( 'DirectoristAIPro\\Builder\\BuilderScopedLiveApplyRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\BuilderScopedLiveApplyRegistry ) {
					$registry->register( $live );
				}
			}
		);
	}

	/** Load the reviewed native history command only inside the eligible Elementor editor. */
	public function enqueue_scoped_live_editor(): void {
		if ( ! class_exists( 'DirectoristAIPro\\Builder\\BuilderScopedLiveApply' ) || ! wp_script_is( 'directorist-ai-elementor-editor-snapshot', 'enqueued' ) ) {
			return;
		}
		$path   = \DirectoristElementor\Core\Plugin::$plugin_path . 'assets/js/elementor-scoped-live.js';
		$handle = 'directorist-ai-elementor-scoped-live';
		wp_enqueue_script( $handle, \DirectoristElementor\Core\Plugin::$plugin_url . 'assets/js/elementor-scoped-live.js', array( 'directorist-ai-elementor-editor-snapshot' ), hash_file( 'sha256', $path ), true );
		wp_add_inline_script(
			$handle,
			'window.directoristAIElementorLiveBoot = ' . wp_json_encode(
				array(
					'endpoint'  => rest_url( 'directorist-ai/v1/builder/live/' ),
					'dashboard' => admin_url( 'edit.php?post_type=at_biz_dir&page=directorist-ai-pro' ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
				)
			) . ';',
			'before'
		);
	}

	public function register_provider( $registry ): void {
		if ( interface_exists( 'DirectoristAIPro\\Builder\\BuilderGraphProvider' ) && class_exists( 'DirectoristAIPro\\Builder\\BuilderGraphRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\BuilderGraphRegistry ) {
			$registry->register( new NativeElementorGraphProvider() );
		}
	}

	public function register_rules( $registry ): void {
		if ( class_exists( 'DirectoristAIPro\\Builder\\SemanticRuleRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\SemanticRuleRegistry ) {
			ElementorGraphSemanticRules::register( $registry );
		}
	}

	public function register_policies( $registry ): void {
		if ( class_exists( 'DirectoristAIPro\\Builder\\BuilderPlanningPolicyRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\BuilderPlanningPolicyRegistry ) {
			ElementorCoreDraftPlanningPolicies::register( $registry );
		}
	}

	public function register_draft_adapter( $registry ): void {
		if ( class_exists( 'DirectoristAIPro\\Builder\\BuilderDraftAdapterRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\BuilderDraftAdapterRegistry ) {
			$registry->register( new ElementorDraftSerializer(), new ElementorCoreCandidateFactsFactory(), new ElementorNativeDraftWriter() );
		}
	}

	/** Offer only editable pages already saved with Elementor's native editor. */
	public function source_targets( array $targets, array $pages = array() ): array {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return $targets;
		}
		$plugin = \Elementor\Plugin::instance();
		if ( ! isset( $plugin->documents ) ) {
			return $targets;
		}
		$documents = $plugin->documents;
		foreach ( $pages as $page ) {
			$id       = (int) $page['id'];
			$document = $documents->get( $id );
			if ( ! $document instanceof \Elementor\Core\Base\Document || ! $document->is_editable_by_current_user() ) {
				continue;
			}
			$targets[] = array(
				'builder'     => 'elementor',
				'nativeKind'  => 'page',
				'nativeId'    => 'post:' . $id,
				'title'       => $page['title'],
				'status'      => $page['status'],
				'directoryId' => null,
			);
		}
		return $targets;
	}

	public function register_page_publication_adapter( $registry ): void {
		if ( class_exists( 'DirectoristAIPro\\Builder\\BuilderPagePublicationRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\BuilderPagePublicationRegistry ) {
			$registry->register( new ElementorPagePublicationAdapter() );
		}
	}

	public function register_template_assignment_adapter( $registry ): void {
		if ( interface_exists( 'DirectoristAIPro\\Builder\\BuilderTemplateAssignmentAdapter' ) && class_exists( 'DirectoristAIPro\\Builder\\BuilderTemplateAssignmentRegistry' ) && $registry instanceof \DirectoristAIPro\Builder\BuilderTemplateAssignmentRegistry ) {
			$registry->register( new ElementorTemplateAssignmentAdapter() );
		}
	}
}
