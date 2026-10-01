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
		add_filter( 'directorist_ai_pro_builder_source_targets', array( $this, 'source_targets' ), 10, 2 );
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
