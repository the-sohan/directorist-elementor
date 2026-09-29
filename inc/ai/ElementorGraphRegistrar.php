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
		add_action( 'directorist_ai_pro_register_builder_graph_providers', array( $this, 'register_provider' ) );
		add_action( 'directorist_ai_pro_register_builder_semantic_rules', array( $this, 'register_rules' ) );
		add_action( 'directorist_ai_pro_register_builder_planning_policies', array( $this, 'register_policies' ) );
		add_action( 'directorist_ai_pro_register_builder_draft_adapters', array( $this, 'register_draft_adapter' ) );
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
}
