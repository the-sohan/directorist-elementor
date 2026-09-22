<?php
/**
 * Effective Elementor and Directorist catalog provider.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\AI;

// phpcs:disable Squiz.Commenting.FunctionComment,Squiz.Commenting.FunctionCommentThrowTag,Squiz.Commenting.VariableComment,WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native registry names remain exact.

use DirectoristAIPro\Builder\CatalogEditorSnapshot;
use DirectoristAIPro\Builder\CatalogEnvironment;
use DirectoristAIPro\Builder\CatalogFingerprintProvider;
use DirectoristAIPro\Builder\CatalogProvider;
use DirectoristAIPro\Builder\EditorAwareCatalogFingerprintProvider;
use DirectoristAIPro\Builder\EditorAwareCatalogProvider;
use DirectoristAIPro\Builder\ElementorControlNormalizer;
use DirectoristAIPro\Builder\ProviderCacheFingerprint;
use DirectoristAIPro\Builder\ProviderRegistration;
use DirectoristAIPro\Builder\ProviderSnapshot;
use DirectoristAIPro\Validation\ContractException;
use DirectoristElementor\Core\Plugin;

/** Reads selected live managers; the semantic manifest contains no copied controls. */
final class ElementorCatalogProvider implements CatalogProvider, CatalogFingerprintProvider, EditorAwareCatalogProvider, EditorAwareCatalogFingerprintProvider {
	private ElementorControlNormalizer $normalizer;

	public function __construct() {
		$this->normalizer = new ElementorControlNormalizer();
	}

	public function registration(): ProviderRegistration {
		return new ProviderRegistration(
			'directorist-elementor/runtime',
			'directorist-ai/elementor',
			ElementorSemanticManifest::REVISION,
			'elementor',
			'elementor',
			'4',
			'>=4.0 <5.0',
			array(
				'directorist/core'      => '>=8.9.4',
				'directorist-elementor' => '>=1.0.0 <2.0.0',
			),
			ElementorSemanticManifest::document_kinds(),
			array( 'elementor/core', 'directorist-elementor' )
		);
	}

	public function read( string $document_kind, ?string $editor_fingerprint, CatalogEnvironment $environment, ?object $directory_facts ): ProviderSnapshot {
		return $this->snapshot( $document_kind, null, $environment, $directory_facts );
	}

	public function read_with_editor( string $document_kind, CatalogEditorSnapshot $editor, CatalogEnvironment $environment, ?object $directory_facts ): ProviderSnapshot {
		$this->assert_editor_scope( $editor, $document_kind, $directory_facts );
		return $this->snapshot( $document_kind, $editor, $environment, $directory_facts );
	}

	public function cache_fingerprint( string $document_kind, ?string $editor_fingerprint, CatalogEnvironment $environment, ?object $directory_facts ): ProviderCacheFingerprint {
		return $this->fingerprints( $document_kind, null, $directory_facts );
	}

	public function cache_fingerprint_with_editor( string $document_kind, CatalogEditorSnapshot $editor, CatalogEnvironment $environment, ?object $directory_facts ): ProviderCacheFingerprint {
		$this->assert_editor_scope( $editor, $document_kind, $directory_facts );
		return $this->fingerprints( $document_kind, $editor, $directory_facts );
	}

	private function snapshot( string $document_kind, ?CatalogEditorSnapshot $editor, CatalogEnvironment $environment, ?object $directory ): ProviderSnapshot {
		$editor_elements = $this->editor_elements( $editor );
		$components      = array();
		$diagnostics     = array();
		$selected        = array();
		foreach ( ElementorSemanticManifest::identities() as $identity ) {
			if ( ! $this->identity_allowed( $identity, $document_kind, $directory ) ) {
				continue;
			}
			$native = $this->server_definition( $identity, $document_kind, $directory );
			if ( isset( $editor_elements[ $identity ] ) ) {
				$native = $this->editor_definition( $editor_elements[ $identity ], $document_kind, $directory );
			}
			if ( null === $native ) {
				$diagnostics[] = array(
					'code'      => 'component_incomplete',
					'native_id' => $identity,
				);
				continue;
			}
			if ( null !== $editor && ! $this->editor_allows( $editor, $identity ) ) {
				$native['availability'] = 'unavailable';
			}
			$semantic                            = ElementorSemanticManifest::describe( $identity, $document_kind, $directory );
			$semantic['controls']['breakpoints'] = $this->breakpoints( $editor );
			$components[]                        = $this->normalizer->normalize( $native, $semantic, array( $document_kind ) );
			$selected[]                          = $native;
		}

		$context_unresolved = $this->context_unresolved( $document_kind, $directory, $editor );
		if ( $context_unresolved ) {
			$diagnostics[] = array(
				'code'      => 'context_unresolved',
				'native_id' => 'directorist_listings_loop',
			);
		}
		$versions = array(
			'elementor'             => $environment->version( 'elementor' ) ?? $this->elementor_version(),
			'directorist/core'      => $environment->version( 'directorist/core' ) ?? $this->directorist_version(),
			'directorist-elementor' => $environment->version( 'directorist-elementor' ) ?? $this->integration_version(),
		);
		return new ProviderSnapshot(
			$versions['elementor'],
			'4',
			$context_unresolved || $diagnostics ? 'partial' : 'complete',
			$versions,
			$this->hash( array( $document_kind, $selected, $diagnostics, $versions, $directory, null === $editor ? null : $this->editor_payload( $editor ) ) ),
			$components,
			$diagnostics
		);
	}

	private function fingerprints( string $document_kind, ?CatalogEditorSnapshot $editor, ?object $directory ): ProviderCacheFingerprint {
		$server = array();
		foreach ( ElementorSemanticManifest::identities() as $identity ) {
			if ( ! $this->identity_allowed( $identity, $document_kind, $directory ) ) {
				continue;
			}
			$definition = $this->server_definition( $identity, $document_kind, $directory );
			if ( null !== $definition ) {
				$server[ $identity ] = $definition;
			}
		}
		$lane         = $this->provider_lane( $editor );
		$lane_version = $this->provider_lane_version( $lane );
		$native       = $this->hash( array( $this->elementor_version(), $lane, $lane_version, $server, null === $editor ? null : $this->editor_payload( $editor ) ) );
		$integration  = $this->hash( array( $this->integration_version(), $this->directorist_version(), $this->build_fingerprint(), $this->extension_state(), $lane, $lane_version ) );
		$rules        = $this->hash( array( ElementorSemanticManifest::fingerprint(), ElementorControlNormalizer::REVISION, $document_kind, $directory ) );
		return new ProviderCacheFingerprint( $native, $integration, $rules, $this->design_fingerprint( $editor ) );
	}

	private function server_definition( string $identity, string $document_kind, ?object $directory ): ?array {
		$plugin = $this->elementor();
		if ( null === $plugin ) {
			return null;
		}
		$element = in_array( $identity, ElementorSemanticManifest::element_identities(), true ) && isset( $plugin->elements_manager ) && method_exists( $plugin->elements_manager, 'get_element_types' )
			? $plugin->elements_manager->get_element_types( $identity )
			: null;
		$kind    = 'element';
		if ( ! is_object( $element ) && isset( $plugin->widgets_manager ) && method_exists( $plugin->widgets_manager, 'get_widget_types' ) ) {
			$element = $plugin->widgets_manager->get_widget_types( $identity );
			$kind    = 'widget';
		}
		if ( ! is_object( $element ) || ! method_exists( $element, 'get_name' ) || (string) $element->get_name() !== $identity || ! method_exists( $element, 'get_controls' ) ) {
			return null;
		}
		return array(
			'id'           => $identity,
			'kind'         => $kind,
			'controls'     => $this->controls( $element->get_controls() ),
			'child_types'  => $this->registered_children( $identity, $document_kind, $directory ),
			'availability' => 'available',
			'source_ref'   => 'elementor:live-manager',
		);
	}

	private function editor_definition( object $element, string $document_kind, ?object $directory ): array {
		$children = array_filter(
			$this->token_list( $this->native_array( $element->child_types ?? array() ) ),
			fn( string $identity ): bool => in_array( $identity, ElementorSemanticManifest::identities(), true ) && $this->identity_allowed( $identity, $document_kind, $directory )
		);
		return array(
			'id'           => (string) $element->id,
			'kind'         => (string) $element->kind,
			'controls'     => $this->controls( $this->native_array( $element->controls ?? array() ) ),
			'child_types'  => array_values( $children ),
			'availability' => 'editor_only',
			'source_ref'   => 'elementor:editor-manager',
		);
	}

	/** Retain exact selected live control facts while removing executable/non-JSON values. */
	private function controls( $controls ): array {
		$result = array();
		foreach ( is_array( $controls ) ? $controls : array() as $id => $control ) {
			if ( ! is_string( $id ) || strlen( $id ) > 256 || ! is_array( $control ) || ! preg_match( '/^_*[A-Za-z0-9][A-Za-z0-9._:\/\[\]-]*$/D', $id ) ) {
				continue;
			}
			$item = array();
			foreach ( array( 'type', 'label', 'default', 'condition', 'responsive', 'options', 'selectors' ) as $key ) {
				if ( array_key_exists( $key, $control ) ) {
					$value = $this->json_safe( $control[ $key ] );
					if ( null !== $value || null === $control[ $key ] ) {
						$item[ $key ] = $value;
					}
				}
			}
			$result[ $id ] = $item;
		}
		ksort( $result, SORT_STRING );
		return $result;
	}

	private function registered_children( string $identity, string $document_kind, ?object $directory ): array {
		$result = array();
		foreach ( ElementorSemanticManifest::child_candidates( $identity ) as $candidate ) {
			if ( $this->identity_allowed( $candidate, $document_kind, $directory ) && null !== $this->manager_kind( $candidate ) ) {
				$result[] = $candidate;
			}
		}
		return $this->token_list( $result );
	}

	private function manager_kind( string $identity ): ?string {
		$plugin = $this->elementor();
		if ( null === $plugin ) {
			return null;
		}
		if ( in_array( $identity, ElementorSemanticManifest::element_identities(), true ) && isset( $plugin->elements_manager ) && method_exists( $plugin->elements_manager, 'get_element_types' ) && is_object( $plugin->elements_manager->get_element_types( $identity ) ) ) {
			return 'element';
		}
		return isset( $plugin->widgets_manager ) && method_exists( $plugin->widgets_manager, 'get_widget_types' ) && is_object( $plugin->widgets_manager->get_widget_types( $identity ) ) ? 'widget' : null;
	}

	private function editor_elements( ?CatalogEditorSnapshot $editor ): array {
		$result = array();
		if ( null === $editor ) {
			return $result;
		}
		$payload = $this->editor_payload( $editor );
		foreach ( is_array( $payload->elements ?? null ) ? $payload->elements : array() as $key => $element ) {
			if ( is_array( $element ) ) {
				$element = (object) $element;
			}
			$id = is_object( $element ) && isset( $element->id ) ? (string) $element->id : ( is_string( $key ) ? $key : '' );
			if ( is_object( $element ) && in_array( $id, ElementorSemanticManifest::identities(), true ) ) {
				if ( isset( $result[ $id ] ) ) {
					throw new ContractException( 'evidence_stale', 'Elementor editor evidence contains duplicate identities.' );
				}
				$element->id   = $id;
				$result[ $id ] = $element;
			}
		}
		return $result;
	}

	private function identity_allowed( string $identity, string $kind, ?object $directory ): bool {
		if ( in_array( $identity, array( 'container', 'heading', 'text-editor', 'image' ), true ) ) {
			return true;
		}
		if ( 'template:single_listing' === $kind ) {
			return 0 === strpos( $identity, 'directorist_listing_card_' ) || 0 === strpos( $identity, 'directorist_single_listing_' );
		}
		if ( 0 === strpos( $identity, 'directorist_single_listing_' ) ) {
			return false;
		}
		if ( 'directorist_homepage_search_loop' === $identity || 'directorist_homepage_search' === $identity ) {
			return 'template:home_search' === $kind || 'page' === $kind;
		}
		if ( 'template:home_search' === $kind && 'directorist_listings_loop' === $identity ) {
			return false;
		}
		if ( 0 === strpos( $identity, 'directorist_listing_card_custom_' ) ) {
			$type = substr( $identity, strlen( 'directorist_listing_card_custom_' ) );
			return in_array( $type, $this->directory_custom_widgets( $directory ), true );
		}
		return true;
	}

	private function context_unresolved( string $kind, ?object $directory, ?CatalogEditorSnapshot $editor ): bool {
		if ( 'template:single_listing' === $kind && ( null === $directory || empty( $directory->directory_id ) ) ) {
			return true;
		}
		if ( null === $editor ) {
			return 'template:archive_listing' === $kind;
		}
		$payload  = $this->editor_payload( $editor );
		$expected = ElementorSemanticManifest::document_types( $kind, $directory );
		if ( ! isset( $payload->document_type ) || ! is_string( $payload->document_type ) || ! in_array( $payload->document_type, $expected, true ) ) {
			return true;
		}
		return 'template:archive_listing' === $kind && ! $this->is_configured_listings_page( $payload->document_ref ?? null );
	}

	private function is_configured_listings_page( $document_ref ): bool {
		if ( ! is_string( $document_ref ) || ! preg_match( '/^post:(\d+)$/D', $document_ref, $matches ) ) {
			return false;
		}
		$page_id = function_exists( 'directorist_get_page_id' ) ? absint( directorist_get_page_id( 'listings' ) ) : 0;
		if ( $page_id < 1 && function_exists( 'get_directorist_option' ) ) {
			$page_id = absint( get_directorist_option( 'all_listing_page' ) );
		}
		return $page_id > 0 && $page_id === (int) $matches[1];
	}

	private function assert_editor_scope( CatalogEditorSnapshot $editor, string $kind, ?object $directory ): void {
		$directory_id = null !== $directory && isset( $directory->directory_id ) ? (int) $directory->directory_id : null;
		if ( $editor->document_kind() !== $kind || $editor->directory_id() !== $directory_id ) {
			throw new ContractException( 'evidence_stale', 'Editor snapshot document scope differs from the catalog request.' );
		}
		$payload = $this->editor_payload( $editor );
		foreach ( array( 'document_ref', 'document_type', 'provider_lane', 'elements', 'breakpoints', 'epoch', 'revision', 'base_native_revision' ) as $property ) {
			if ( ! property_exists( $payload, $property ) ) {
				throw new ContractException( 'evidence_stale', 'Elementor editor evidence is incomplete.' );
			}
		}
		if ( ! in_array( $payload->provider_lane, array( 'free', 'elementor-pro', 'pro-elements' ), true ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor provider lane is invalid.' );
		}
	}

	private function editor_allows( CatalogEditorSnapshot $editor, string $identity ): bool {
		$payload = $this->editor_payload( $editor );
		$allowed = $payload->allowed_elements ?? array( '*' );
		return is_array( $allowed ) && ( in_array( '*', $allowed, true ) || in_array( $identity, $allowed, true ) );
	}

	private function breakpoints( ?CatalogEditorSnapshot $editor ): array {
		if ( null !== $editor ) {
			return $this->native_array( $this->editor_payload( $editor )->breakpoints ?? array() );
		}
		$plugin = $this->elementor();
		$result = array();
		if ( null !== $plugin && isset( $plugin->breakpoints ) && method_exists( $plugin->breakpoints, 'get_active_breakpoints' ) ) {
			foreach ( (array) $plugin->breakpoints->get_active_breakpoints() as $id => $breakpoint ) {
				$result[] = array(
					'id'        => (string) $id,
					'value'     => is_object( $breakpoint ) && method_exists( $breakpoint, 'get_value' ) ? $breakpoint->get_value() : null,
					'direction' => is_object( $breakpoint ) && method_exists( $breakpoint, 'get_direction' ) ? $breakpoint->get_direction() : null,
				);
			}
		}
		return $result;
	}

	private function design_fingerprint( ?CatalogEditorSnapshot $editor ): string {
		$plugin = $this->elementor();
		$kit    = null;
		if ( null !== $plugin && isset( $plugin->kits_manager ) && method_exists( $plugin->kits_manager, 'get_active_kit_for_frontend' ) ) {
			$active = $plugin->kits_manager->get_active_kit_for_frontend();
			if ( is_object( $active ) && method_exists( $active, 'get_settings' ) ) {
				$kit = $this->json_safe( $active->get_settings() );
			}
		}
		return $this->hash( array( get_option( 'elementor_active_kit', 0 ), $kit, $this->breakpoints( $editor ), get_option( 'stylesheet', '' ), get_option( 'template', '' ) ) );
	}

	private function provider_lane( ?CatalogEditorSnapshot $editor ): string {
		if ( null !== $editor ) {
			$lane = $this->editor_payload( $editor )->provider_lane ?? null;
			if ( in_array( $lane, array( 'free', 'elementor-pro', 'pro-elements' ), true ) ) {
				return $lane;
			}
		}
		if ( defined( 'IS_PRO_ELEMENTS' ) ) {
			return 'pro-elements';
		}
		return defined( 'ELEMENTOR_PRO_VERSION' ) ? 'elementor-pro' : 'free';
	}

	private function provider_lane_version( string $lane ): ?string {
		return 'free' === $lane || ! defined( 'ELEMENTOR_PRO_VERSION' ) ? null : (string) ELEMENTOR_PRO_VERSION;
	}

	private function directory_custom_widgets( ?object $directory ): array {
		$allowed = array( 'text', 'textarea', 'number', 'select', 'radio', 'checkbox', 'date', 'time', 'url', 'color' );
		$result  = array();
		foreach ( null !== $directory && isset( $directory->fields ) && is_array( $directory->fields ) ? $directory->fields : array() as $field ) {
			if ( is_object( $field ) && isset( $field->widget ) && is_string( $field->widget ) && in_array( $field->widget, $allowed, true ) ) {
				$result[] = $field->widget;
			}
		}
		return array_values( array_unique( $result ) );
	}

	private function extension_state(): array {
		return array( 'map' => function_exists( 'directorist_get_map_provider' ) || defined( 'DIRECTORIST_MAPS_VERSION' ) );
	}

	private function build_fingerprint(): string {
		$files = array( __FILE__, __DIR__ . '/ElementorSemanticManifest.php', dirname( __DIR__ ) . '/elementor-v4/WidgetRegistrar.php', dirname( __DIR__ ) . '/elementor-v4/ElementRegistrar.php' );
		return $this->hash( array_map( static fn( string $file ): string => is_readable( $file ) ? hash_file( 'sha256', $file ) : 'missing', $files ) );
	}

	private function editor_payload( CatalogEditorSnapshot $editor ): object {
		$payload = $editor->snapshot();
		if ( ! is_object( $payload ) ) {
			throw new ContractException( 'evidence_stale', 'Elementor editor evidence is invalid.' );
		}
		return $payload;
	}

	private function elementor(): ?object {
		if ( ! class_exists( '\\Elementor\\Plugin' ) ) {
			return null;
		}
		$plugin = \Elementor\Plugin::instance();
		return is_object( $plugin ) ? $plugin : null;
	}

	private function elementor_version(): string {
		return defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '0.0.0';
	}

	private function directorist_version(): string {
		return defined( 'ATBDP_VERSION' ) ? (string) ATBDP_VERSION : '0.0.0';
	}

	private function integration_version(): string {
		return Plugin::$version;
	}

	private function token_list( $values ): array {
		$result = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			if ( is_string( $value ) && preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:\/\[\]-]{0,255}$/D', $value ) ) {
				$result[] = $value;
			}
		}
		$result = array_values( array_unique( $result ) );
		sort( $result, SORT_STRING );
		return $result;
	}

	private function native_array( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		return array_map( fn( $item ) => $this->native_array( $item ), $value );
	}

	private function json_safe( $value ) {
		if ( is_scalar( $value ) || null === $value ) {
			return $value;
		}
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$result = array();
		foreach ( $value as $key => $item ) {
			$safe = $this->json_safe( $item );
			if ( null !== $safe || null === $item ) {
				$result[ $key ] = $safe;
			}
		}
		return $result;
	}

	private function hash( $value ): string {
		return hash( 'sha256', json_encode( $this->canonical( $value ), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION ) );
	}

	private function canonical( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$list = ! $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
		if ( ! $list ) {
			ksort( $value, SORT_STRING );
		}
		return array_map( fn( $item ) => $this->canonical( $item ), $value );
	}
}
