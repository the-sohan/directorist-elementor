<?php
/**
 * Isolated native Elementor page drafts after exact reviewed staging.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

use DirectoristAIPro\Builder\BuilderNativeDraftWriter;
use DirectoristAIPro\Validation\ContractException;

/** The shared effect ledger owns authorization, approval and retry policy. */
final class ElementorNativeDraftWriter implements BuilderNativeDraftWriter {
	private ElementorDraftPersistence $persistence;

	public function __construct() {
		$this->persistence = new ElementorDraftPersistence();
	}

	public function builder(): string {
		return 'elementor';
	}

	public function stage( int|string $source_identifier, string $source_content, object $graph, array $normalized_changes, string $operation_id, callable $pre_commit ): object {
		if ( ! is_int( $source_identifier ) ) {
			throw new ContractException( 'unsupported_operation', 'Elementor template draft persistence is not certified.' );
		}
		return $this->persistence->stage( $source_identifier, $source_content, $graph, $normalized_changes, $operation_id, $pre_commit );
	}

	public function reconcile( int|string $source_identifier, string $source_hash, string $draft_content_hash, string $operation_id ): object {
		if ( ! is_int( $source_identifier ) ) {
			throw new ContractException( 'unsupported_operation', 'Elementor template draft reconciliation is not certified.' );
		}
		return $this->persistence->reconcile( $source_identifier, $source_hash, $draft_content_hash, $operation_id );
	}
}
