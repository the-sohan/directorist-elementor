<?php
/**
 * Import the portable pricing schema on stock Pricing Plans v4 releases.
 */
namespace DirectoristElementor\ElementorV4\Templates;

use WP_Error;

defined( 'ABSPATH' ) || exit;

class PricingPlanTableImporter {
	private const PRICING_COMPONENT_SCHEMA = 'directorist-pricing-plans-v1';
	private const PRICING_IMPORT_MAP_OPTION = 'directorist_pricing_plans_template_import_map';

	/** @var array<int,string> */
	private const PRICING_PLAN_COLUMNS = [
		'title',
		'description',
		'directory_type_id',
		'allowed_listings',
		'is_allowed_unlimited_listings',
		'allowed_featured_listings',
		'is_allowed_unlimited_featured_listings',
		'fee_type',
		'price',
		'is_taxable',
		'tax_type',
		'tax_rate',
		'interval_type',
		'interval_count',
		'is_subscription_enabled',
		'is_trial_enabled',
		'trial_interval_type',
		'trial_interval_count',
		'sort_order',
		'is_published',
		'is_hidden_from_plans_list',
		'is_marked_as_recommended',
		'is_fallback',
		'listing_display_priority',
		'type',
		'is_featured',
	];

	/** @return array|WP_Error */
	public function import( array $pricing, array $args ) {
		global $wpdb;

		if ( self::PRICING_COMPONENT_SCHEMA !== (string) ( $pricing['schema_version'] ?? '' ) ) {
			return new WP_Error( 'directorist_pricing_schema_invalid', __( 'The pricing plans component uses an unsupported schema.', 'directorist-elementor' ) );
		}

		$tables = [
			'plans'          => $wpdb->prefix . 'directorist_plans',
			'features'       => $wpdb->prefix . 'directorist_plan_features',
			'configurations' => $wpdb->prefix . 'directorist_plan_app_configurations',
		];

		foreach ( $tables as $table ) {
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

			if ( $table !== $exists ) {
				return new WP_Error( 'directorist_pricing_unavailable', __( 'Pricing plans were not imported because Directorist Pricing Plans is unavailable.', 'directorist-elementor' ) );
			}
		}

		$package_id = sanitize_text_field( (string) ( $args['package_id'] ?? '' ) );
		$conflict   = in_array( (string) ( $args['conflict_behavior'] ?? 'update' ), [ 'update', 'skip', 'duplicate', 'replace' ], true )
			? (string) $args['conflict_behavior']
			: 'update';
		$term_map = isset( $args['term_id_map'] ) && is_array( $args['term_id_map'] ) ? $args['term_id_map'] : [];
		$directory_map = isset( $term_map['atbdp_listing_types'] ) && is_array( $term_map['atbdp_listing_types'] )
			? $term_map['atbdp_listing_types']
			: [];
		$stored_maps = get_option( self::PRICING_IMPORT_MAP_OPTION, [] );
		$stored_maps = is_array( $stored_maps ) ? $stored_maps : [];
		$package_map = isset( $stored_maps[ $package_id ] ) && is_array( $stored_maps[ $package_id ] )
			? $stored_maps[ $package_id ]
			: [];
		$output = [
			'imported'    => 0,
			'updated'     => 0,
			'replaced'    => 0,
			'skipped'     => 0,
			'plan_id_map' => [],
			'warnings'    => [],
		];
		$fallbacks = [];

		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'directorist_pricing_transaction_failed', __( 'The pricing plan import transaction could not be started.', 'directorist-elementor' ) );
		}

		foreach ( (array) ( $pricing['plans'] ?? [] ) as $plan ) {
			if ( ! is_array( $plan ) ) {
				continue;
			}

			$source_id = absint( $plan['source_id'] ?? 0 );
			$source_directory_id = absint( $plan['directory_type_id'] ?? 0 );
			$directory_id = absint( $directory_map[ $source_directory_id ] ?? 0 );

			if ( $source_id <= 0 || $directory_id <= 0 ) {
				$output['warnings'][] = sprintf(
					/* translators: %s: pricing plan title. */
					__( 'Pricing plan "%s" was skipped because its directory type could not be mapped.', 'directorist-elementor' ),
					sanitize_text_field( (string) ( $plan['title'] ?? $source_id ) )
				);
				++$output['skipped'];
				continue;
			}

			$existing_id = 'duplicate' === $conflict ? 0 : absint( $package_map[ $source_id ] ?? 0 );

			if ( $existing_id > 0 ) {
				$existing_id = absint( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['plans']} WHERE id = %d", $existing_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}

			if ( $existing_id > 0 && 'skip' === $conflict ) {
				$output['plan_id_map'][ $source_id ] = $existing_id;
				++$output['skipped'];
				continue;
			}

			$was_replaced = $existing_id > 0 && 'replace' === $conflict;

			if ( $existing_id > 0 && 'replace' === $conflict ) {
				if ( ! $this->delete_pricing_plan_children( $existing_id, $tables ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'directorist_pricing_children_failed', $wpdb->last_error ?: __( 'Pricing plan features could not be replaced.', 'directorist-elementor' ) );
				}

				if ( false === $wpdb->delete( $tables['plans'], [ 'id' => $existing_id ], [ '%d' ] ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'directorist_pricing_replace_failed', $wpdb->last_error ?: __( 'A pricing plan could not be replaced.', 'directorist-elementor' ) );
				}

				$existing_id = 0;
			}

			$row = $this->normalize_pricing_plan_row( $plan, $directory_id );
			$target_id = $existing_id;

			if ( $target_id > 0 ) {
				if ( false === $wpdb->update( $tables['plans'], $row, [ 'id' => $target_id ] ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'directorist_pricing_update_failed', $wpdb->last_error ?: __( 'A pricing plan could not be updated.', 'directorist-elementor' ) );
				}

				if ( ! $this->delete_pricing_plan_children( $target_id, $tables ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'directorist_pricing_children_failed', $wpdb->last_error ?: __( 'Pricing plan features could not be updated.', 'directorist-elementor' ) );
				}
				++$output['updated'];
			} else {
				if ( false === $wpdb->insert( $tables['plans'], $row ) ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error( 'directorist_pricing_insert_failed', $wpdb->last_error ?: __( 'A pricing plan could not be created.', 'directorist-elementor' ) );
				}

				$target_id = absint( $wpdb->insert_id );
				$was_replaced ? ++$output['replaced'] : ++$output['imported'];
			}

			if ( ! $this->insert_pricing_plan_children( $target_id, $plan, $tables ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'directorist_pricing_children_failed', $wpdb->last_error ?: __( 'Pricing plan features could not be restored.', 'directorist-elementor' ) );
			}

			$output['plan_id_map'][ $source_id ] = $target_id;
			$fallbacks[ $target_id ] = absint( $plan['fallback_source_plan_id'] ?? 0 );

			if ( 'duplicate' !== $conflict ) {
				$package_map[ $source_id ] = $target_id;
			}
		}

		foreach ( $fallbacks as $target_id => $fallback_source_id ) {
			$fallback_id = absint( $output['plan_id_map'][ $fallback_source_id ] ?? 0 );

			if ( false === $wpdb->update( $tables['plans'], [ 'fallback_plan_id' => $fallback_id > 0 ? $fallback_id : null ], [ 'id' => $target_id ] ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'directorist_pricing_fallback_failed', $wpdb->last_error ?: __( 'Pricing plan relationships could not be restored.', 'directorist-elementor' ) );
			}
		}

		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'directorist_pricing_commit_failed', $wpdb->last_error ?: __( 'Pricing plans could not be saved.', 'directorist-elementor' ) );
		}

		if ( 'duplicate' !== $conflict && '' !== $package_id ) {
			$stored_maps[ $package_id ] = $package_map;
			update_option( self::PRICING_IMPORT_MAP_OPTION, $stored_maps, false );
		}

		return $output;
	}

	/**
	 * Normalize one portable plan for the Pricing Plans v4 tables.
	 *
	 * @param array<string,mixed> $plan Plan payload.
	 * @param int                 $directory_id Local directory type ID.
	 * @return array<string,mixed>
	 */
	protected function normalize_pricing_plan_row( array $plan, int $directory_id ): array {
		$integer_columns = [
			'allowed_listings',
			'is_allowed_unlimited_listings',
			'allowed_featured_listings',
			'is_allowed_unlimited_featured_listings',
			'is_taxable',
			'interval_count',
			'is_subscription_enabled',
			'is_trial_enabled',
			'trial_interval_count',
			'sort_order',
			'is_published',
			'is_hidden_from_plans_list',
			'is_marked_as_recommended',
			'is_fallback',
			'listing_display_priority',
			'is_featured',
		];
		$row = [];

		foreach ( self::PRICING_PLAN_COLUMNS as $column ) {
			if ( 'directory_type_id' === $column ) {
				$row[ $column ] = $directory_id;
			} elseif ( in_array( $column, $integer_columns, true ) ) {
				$row[ $column ] = (int) ( $plan[ $column ] ?? 0 );
			} elseif ( in_array( $column, [ 'price', 'tax_rate' ], true ) ) {
				$row[ $column ] = number_format( (float) ( $plan[ $column ] ?? 0 ), 2, '.', '' );
			} elseif ( 'description' === $column ) {
				$row[ $column ] = sanitize_textarea_field( (string) ( $plan[ $column ] ?? '' ) );
			} else {
				$row[ $column ] = sanitize_text_field( (string) ( $plan[ $column ] ?? '' ) );
			}
		}

		$row['fee_type']           = in_array( $row['fee_type'], [ 'free', 'paid' ], true ) ? $row['fee_type'] : 'free';
		$row['tax_type']           = in_array( $row['tax_type'], [ 'flat', 'percent' ], true ) ? $row['tax_type'] : 'flat';
		$row['interval_type']      = in_array( $row['interval_type'], [ 'day', 'week', 'month', 'year', 'lifetime' ], true ) ? $row['interval_type'] : 'month';
		$row['trial_interval_type'] = in_array( $row['trial_interval_type'], [ 'day', 'week', 'month', 'year' ], true ) ? $row['trial_interval_type'] : 'month';
		$row['type']               = in_array( $row['type'], [ 'package', 'pay_per_listing' ], true ) ? $row['type'] : 'package';

		return $row;
	}

	/**
	 * Restore pricing plan features and application configurations.
	 *
	 * @param int                 $plan_id Local plan ID.
	 * @param array<string,mixed> $plan Plan payload.
	 * @param array<string,string> $tables Pricing table names.
	 * @return bool
	 */
	protected function insert_pricing_plan_children( int $plan_id, array $plan, array $tables ): bool {
		global $wpdb;

		foreach ( (array) ( $plan['features'] ?? [] ) as $feature ) {
			if ( ! is_array( $feature ) || '' === sanitize_key( (string) ( $feature['feature_key'] ?? '' ) ) ) {
				continue;
			}

			$data = $feature['data'] ?? null;
			$data = null === $data ? null : wp_json_encode( $data );

			if ( false === $wpdb->insert(
				$tables['features'],
				[
					'plan_id'                  => $plan_id,
					'feature_key'              => sanitize_key( (string) $feature['feature_key'] ),
					'is_enabled'               => (int) ( $feature['is_enabled'] ?? 0 ),
					'is_show_in_pricing_table' => (int) ( $feature['is_show_in_pricing_table'] ?? 0 ),
					'data'                     => $data,
					'sort_order'               => (int) ( $feature['sort_order'] ?? 0 ),
				]
			) ) {
				return false;
			}
		}

		foreach ( (array) ( $plan['app_configurations'] ?? [] ) as $configuration ) {
			if ( ! is_array( $configuration ) || '' === sanitize_key( (string) ( $configuration['type'] ?? '' ) ) ) {
				continue;
			}

			if ( false === $wpdb->insert(
				$tables['configurations'],
				[
					'plan_id'       => $plan_id,
					'type'          => sanitize_key( (string) $configuration['type'] ),
					'product_id'    => sanitize_text_field( (string) ( $configuration['product_id'] ?? '' ) ),
					'product_price' => sanitize_text_field( (string) ( $configuration['product_price'] ?? '' ) ),
				]
			) ) {
				return false;
			}
		}

		return true;
	}

	private function delete_pricing_plan_children( int $plan_id, array $tables ): bool {
		global $wpdb;
		return false !== $wpdb->delete( $tables['features'], [ 'plan_id' => $plan_id ], [ '%d' ] )
			&& false !== $wpdb->delete( $tables['configurations'], [ 'plan_id' => $plan_id ], [ '%d' ] );
	}
}
