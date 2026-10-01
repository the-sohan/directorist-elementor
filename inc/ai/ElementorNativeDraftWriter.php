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
		if ( is_string( $source_identifier ) && preg_match( '/^post:([1-9][0-9]*)$/D', $source_identifier, $match ) && in_array( $graph->document->native_kind ?? null, array( 'template:single_listing', 'template:archive_listing', 'template:taxonomy_category', 'template:taxonomy_location', 'template:taxonomy_tag', 'template:author_listing', 'template:home_search' ), true ) ) {
			return $this->persistence->stage( (int) $match[1], $source_content, $graph, $normalized_changes, $operation_id, $pre_commit );
		}
		if ( ! is_int( $source_identifier ) || 'page' !== ( $graph->document->native_kind ?? null ) ) {
			throw new ContractException( 'unsupported_operation', 'Elementor draft needs a saved page or certified template source.' );
		}
		return $this->persistence->stage( $source_identifier, $source_content, $graph, $normalized_changes, $operation_id, $pre_commit );
	}

	public function reconcile( int|string $source_identifier, string $source_hash, string $draft_content_hash, string $operation_id ): object {
		if ( is_string( $source_identifier ) && preg_match( '/^post:([1-9][0-9]*)$/D', $source_identifier, $match ) ) {
			return $this->persistence->reconcile( (int) $match[1], $source_hash, $draft_content_hash, $operation_id, true );
		}
		if ( ! is_int( $source_identifier ) ) {
			throw new ContractException( 'unsupported_operation', 'Elementor draft source identifier is invalid.' );
		}
		return $this->persistence->reconcile( $source_identifier, $source_hash, $draft_content_hash, $operation_id );
	}
}
