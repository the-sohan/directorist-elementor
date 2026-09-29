<?php
/**
 * Fresh facts for a saved Elementor page with core-only inserted nodes.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

use DirectoristAIPro\Builder\BuilderCandidateRelationshipFactsFactory;
use DirectoristAIPro\Builder\BuilderGraphInspectionRequest;
use DirectoristAIPro\Builder\CandidateRelationshipFactsProvider;

/** The request is recreated for each reviewed effect fence. */
final class ElementorCoreCandidateFactsFactory implements BuilderCandidateRelationshipFactsFactory {
	public function builder(): string {
		return 'elementor';
	}

	public function create( BuilderGraphInspectionRequest $request ): CandidateRelationshipFactsProvider {
		return new ElementorCoreCandidateFactsProvider( $request );
	}
}
