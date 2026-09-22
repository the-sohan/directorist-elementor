<?php
/**
 * Focused semantic/provider boundary checks without a WordPress bootstrap.
 *
 * @package DirectoristElementor
 */

require dirname( __DIR__ ) . '/inc/ai/ElementorSemanticManifest.php';

use DirectoristElementor\AI\ElementorSemanticManifest;

$assertions = 0;
$assert     = static function ( bool $condition, string $message ) use ( &$assertions ): void {
	++$assertions;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};

$identities = ElementorSemanticManifest::identities();
$assert( count( $identities ) === count( array_unique( $identities ) ), 'selected native identities must be unique' );
$assert( array( 'page', 'template:single_listing', 'template:archive_listing', 'template:taxonomy_category', 'template:taxonomy_location', 'template:taxonomy_tag', 'template:author_listing', 'template:home_search' ) === ElementorSemanticManifest::document_kinds(), 'document kinds must remain exact' );
foreach ( array( 'directorist_single_listing_booking', 'directorist_single_listing_claim_listing', 'directorist_pricing_plan_title', 'directorist_listing_card_images_slider', 'directorist_listing_card_custom_html', 'directorist_listing_card_custom_file' ) as $excluded ) {
	$assert( ! in_array( $excluded, $identities, true ), 'excluded extension, pricing, media, or executable family leaked into the launch surface' );
}

$directory = (object) array(
	'directory_id' => 17,
	'fields'       => array(
		(object) array(
			'field_id'          => 'opening_note',
			'widget'            => 'text',
			'required'          => true,
			'conditional_logic' => (object) array( 'field' => 'category' ),
		),
		(object) array(
			'field_id'          => 'brand_color',
			'widget'            => 'color_picker',
			'required'          => false,
			'conditional_logic' => null,
		),
		(object) array(
			'field_id'          => 'brochure',
			'widget'            => 'file',
			'required'          => false,
			'conditional_logic' => null,
		),
	),
);
$custom    = ElementorSemanticManifest::describe( 'directorist_listing_card_custom_text', 'template:archive_listing', $directory );
$assert( array( 'opening_note' ) === $custom['directory_fields'], 'custom widgets must expose only source-owned matching primitive fields' );
$assert( in_array( 'rule:conditional-directory-field', $custom['semantic_rule_refs'], true ), 'conditional field contracts must remain explicit' );
$assert( ! in_array( 'brochure', $custom['directory_fields'], true ), 'media-heavy fields must remain excluded' );
$color = ElementorSemanticManifest::describe( 'directorist_listing_card_custom_color', 'template:archive_listing', $directory );
$assert( array( 'brand_color' ) === $color['directory_fields'], 'native custom color identity maps the Directorist color_picker field contract' );

$single = ElementorSemanticManifest::describe( 'directorist_listing_card_title', 'template:single_listing', $directory );
$assert( array( 'document:single_listing' ) === $single['declared_context'], 'single fields need one satisfiable document context' );
$assert( in_array( 'resolver:listing-field-single', $single['resolver_refs'], true ), 'single fields must use the domain resolver' );

$card = ElementorSemanticManifest::describe( 'directorist_listing_card_template', 'template:archive_listing', $directory );
$assert( in_array( 'rule:scoped-child-identities-disjoint-by-directory-view', $card['semantic_rule_refs'], true ), 'scoped card identities must remain disjoint' );
$assert( in_array( 'scoped_templates[directory_id][view]', $card['slots'], true ), 'card scope storage relationship must remain explicit without exposing raw private payloads' );
$assert( ! in_array( 'directorist_listing_card_template', ElementorSemanticManifest::child_candidates( 'directorist_listing_card_template' ), true ), 'card templates must not recursively own themselves' );
$assert( in_array( 'directorist_listings_search', ElementorSemanticManifest::child_candidates( 'directorist_listings_loop' ), true ) && ! in_array( 'directorist_listings_search', ElementorSemanticManifest::child_candidates( 'directorist_homepage_search_loop' ), true ) && in_array( 'directorist_homepage_search', ElementorSemanticManifest::child_candidates( 'directorist_homepage_search_loop' ), true ), 'ordinary and homepage loops retain their distinct native search composition' );
$assert( array( 'directorist-single-listing-directory-17' ) === ElementorSemanticManifest::document_types( 'template:single_listing', $directory ), 'single document identity must bind its directory' );
$assert( array() === ElementorSemanticManifest::document_types( 'template:single_listing', null ), 'unscoped single document identity must fail closed' );
$assert( array( 'wp-page' ) === ElementorSemanticManifest::document_types( 'template:archive_listing', $directory ), 'listing results must use the configured page document rather than an unregistered Theme Builder type' );
$archive = ElementorSemanticManifest::describe( 'directorist_listings_loop', 'template:archive_listing', $directory );
$assert( 'inapplicable' === $archive['controls']['assignment'], 'plain results page assignment must be explicitly inapplicable' );
$assert( in_array( 'rule:configured-listings-page', $archive['semantic_rule_refs'], true ), 'results page needs its native page resolver rule' );

$provider_source = file_get_contents( dirname( __DIR__ ) . '/inc/ai/ElementorCatalogProvider.php' );
$assert( is_string( $provider_source ) && false !== strpos( $provider_source, 'get_element_types' ) && false !== strpos( $provider_source, 'get_widget_types' ) && false !== strpos( $provider_source, 'get_controls' ), 'provider must derive definitions from live managers' );
$assert( false !== strpos( $provider_source, "directorist_get_page_id( 'listings' )" ), 'listing results page context must be source-bound' );
$assert( false !== strpos( $provider_source, "preg_match( '/^_*[A-Za-z0-9]" ), 'live inherited underscore-prefixed control IDs must remain eligible' );
$assert( false !== strpos( $provider_source, "'conditions'" ), 'effective Elementor condition trees must not be dropped' );
$assert( false !== strpos( $provider_source, "'directorist_listing_card_template' !== \$identity" ), 'single documents must exclude the loop-only card template container' );
$assert( false === strpos( $provider_source, 'insert_component' ) && false === strpos( $provider_source, 'set_control' ), 'provider must not certify writes' );
$assert( false !== strpos( $provider_source, "'elementor-pro'" ) && false !== strpos( $provider_source, "'pro-elements'" ), 'provider lanes must remain independent' );

echo 'Elementor provider static assertions: ' . $assertions . PHP_EOL;
