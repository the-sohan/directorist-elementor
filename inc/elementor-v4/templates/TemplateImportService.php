<?php
/**
 * Template import orchestration service.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Templates;

use DirectoristElementor\Traits\Singleton;
use WP_Error;
use ZipArchive;

class TemplateImportService {
	use Singleton;

	private const DEFERRED_THEME_BUILDER_REFRESH_OPTION = 'directorist_elementor_deferred_theme_builder_refresh';

	/**
	 * Pricing plan IDs imported from the active package.
	 *
	 * @var array<int,int>
	 */
	protected array $active_pricing_plan_id_map = [];

	/**
	 * Import a selected catalog item.
	 *
	 * @param array<string,mixed> $item Catalog item detail.
	 * @param array<string,mixed> $args Import args.
	 * @return array<string,mixed>|WP_Error
	 */
	public function import_item( array $item, array $args = [] ) {
		$downloaded_file = PackageDownloader::get_instance()->download( $item );

		if ( is_wp_error( $downloaded_file ) ) {
			return $downloaded_file;
		}

		$args['catalog_item'] = $item;

		return $this->import_downloaded_package( $downloaded_file, $args );
	}

	/**
	 * Import an already downloaded package.
	 *
	 * @param string              $package_file Zip package file.
	 * @param array<string,mixed> $args Import args.
	 * @return array<string,mixed>|WP_Error
	 */
	public function import_downloaded_package( string $package_file, array $args = [] ) {
		$package_dir = '';

		try {
			$verification = PackageVerifier::get_instance()->verify_archive_paths( $package_file );

			if ( is_wp_error( $verification ) ) {
				return $verification;
			}

			$zip_manifest = $this->read_zip_manifest( $package_file );

			if ( is_wp_error( $zip_manifest ) ) {
				return $zip_manifest;
			}

			if ( $this->is_elementor_kit_manifest( $zip_manifest, $args ) ) {
				return $this->import_elementor_kit_package( $package_file, $zip_manifest, $args );
			}

			$package_dir = $this->create_temp_directory();

			if ( is_wp_error( $package_dir ) ) {
				return $package_dir;
			}

			$unzipped = $this->unzip_package( $package_file, $package_dir );

			if ( is_wp_error( $unzipped ) ) {
				return $unzipped;
			}

			$manifest = PackageVerifier::get_instance()->read_manifest( $package_dir );

			if ( is_wp_error( $manifest ) ) {
				return $manifest;
			}

			$requirements = ExtensionRequirementService::get_instance()->verify_manifest( $manifest );

			if ( is_wp_error( $requirements ) ) {
				return $requirements;
			}

			$file_check = PackageVerifier::get_instance()->verify_manifest_file_checksums( $package_dir, $manifest );

			if ( is_wp_error( $file_check ) ) {
				return $file_check;
			}

			$adapter = ElementorTemplateAdapter::get_instance();

			if ( ! $adapter->can_import_package( $manifest ) ) {
				return new WP_Error( 'directorist_elementor_import_wrong_adapter', __( 'No compatible importer is available for this package.', 'directorist-elementor' ) );
			}

			$preflight = $adapter->preflight( $manifest );

			if ( empty( $preflight['passed'] ) ) {
				return new WP_Error(
					'directorist_elementor_import_preflight_failed',
					implode( ' ', array_map( 'sanitize_text_field', (array) ( $preflight['errors'] ?? [] ) ) )
				);
			}

			$session = new ImportSession(
				sanitize_text_field( (string) ( $manifest['package_id'] ?? '' ) ),
				sanitize_text_field( (string) ( $manifest['package_version'] ?? '1.0.0' ) )
			);

			$result = $adapter->import_builder_items( $session, $package_dir, $manifest, $args );

			$status = empty( $result['errors'] ) ? 'success' : 'partial';
			ImportSessionLogger::get_instance()->store( $session, $status, __( 'Directorist Elementor template import completed.', 'directorist-elementor' ) );

			return [
				'status'  => $status,
				'message' => __( 'Directorist Elementor template import completed.', 'directorist-elementor' ),
				'result'  => $result,
				'session' => $session->to_array(),
				'report'  => $this->build_import_report( $session, $result, $args ),
			];
		} finally {
			$this->cleanup_file( $package_file );

			if ( '' !== $package_dir ) {
				$this->cleanup_directory( $package_dir );
			}
		}
	}

	/**
	 * Import an Elementor-native kit package through Elementor's importer.
	 *
	 * @param string              $package_file Zip package file.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param array<string,mixed> $args Import args.
	 * @return array<string,mixed>|WP_Error
	 */
	protected function import_elementor_kit_package( string $package_file, array $manifest, array $args = [] ) {
		if ( ! class_exists( '\Elementor\App\Modules\ImportExport\Processes\Import' ) ) {
			return new WP_Error( 'directorist_elementor_kit_importer_missing', __( 'Elementor kit importer is not available.', 'directorist-elementor' ) );
		}

		$requirements = ExtensionRequirementService::get_instance()->verify_manifest( $manifest );

		if ( is_wp_error( $requirements ) ) {
			return $requirements;
		}

		$directorist       = isset( $manifest['directorist'] ) && is_array( $manifest['directorist'] ) ? $manifest['directorist'] : [];
		$catalog_item      = isset( $args['catalog_item'] ) && is_array( $args['catalog_item'] ) ? $args['catalog_item'] : [];
		$package_id        = sanitize_text_field( (string) ( $directorist['package_id'] ?? $manifest['name'] ?? $catalog_item['id'] ?? '' ) );
		$package_version   = sanitize_text_field( (string) ( $manifest['package_version'] ?? $catalog_item['version'] ?? '1.0.0' ) );
		$import_args       = $this->normalize_elementor_kit_import_args( $manifest, $args );
		$homepage_snapshot = $this->capture_homepage_settings();

		$native_manifest   = $this->prepare_elementor_native_import_manifest( $manifest );
		$manifest_replaced = $this->replace_zip_manifest( $package_file, $native_manifest );

		if ( is_wp_error( $manifest_replaced ) ) {
			return $manifest_replaced;
		}

		$session            = new ImportSession( $package_id, $package_version );
		$safe_remote_filter = $this->get_safe_remote_host_filter();
		add_filter( 'http_request_host_is_external', $safe_remote_filter, 10, 3 );

		try {
			$include         = $this->get_elementor_kit_import_include( $manifest, $import_args );
			$import_settings = [
				'id'       => $package_id,
				'referrer' => 'kit-library',
				'include'  => $include,
			];

			if ( in_array( 'content', $include, true ) ) {
				$import_settings['selectedCustomPostTypes'] = $this->get_elementor_kit_custom_post_types( $manifest );
			}

			if ( in_array( 'plugins', $include, true ) && ! empty( $manifest['plugins'] ) && is_array( $manifest['plugins'] ) ) {
				$import_settings['plugins'] = $manifest['plugins'];
			}

			$import = new \Elementor\App\Modules\ImportExport\Processes\Import(
				$package_file,
				$import_settings
			);

			$import->register_default_runners();
			$elementor_session_id = method_exists( $import, 'get_session_id' ) ? (string) $import->get_session_id() : '';
			$raw_result            = $import->run();
			$result                = $this->finalize_elementor_kit_import( $session, $manifest, $raw_result, $package_file, $import_args, $elementor_session_id );
		} catch ( \Throwable $error ) {
			ImportSessionLogger::get_instance()->store( $session, 'failed', $error->getMessage() );

			return new WP_Error( 'directorist_elementor_kit_import_failed', $error->getMessage() );
		} finally {
			if ( empty( $import_args['set_homepage'] ) ) {
				$this->restore_homepage_settings( $homepage_snapshot );
			}

			remove_filter( 'http_request_host_is_external', $safe_remote_filter, 10 );
		}

		$status = empty( $result['errors'] ) ? 'success' : 'partial';

		ImportSessionLogger::get_instance()->store( $session, $status, __( 'Directorist Elementor template import completed.', 'directorist-elementor' ) );

		return [
			'status'  => $status,
			'message' => __( 'Directorist Elementor template import completed.', 'directorist-elementor' ),
			'result'  => $result,
			'session' => $session->to_array(),
			'report'  => $this->build_import_report( $session, $result, $import_args ),
		];
	}

	/**
	 * Build a concise, user-facing record of what an import changed.
	 *
	 * @param ImportSession       $session Completed import session.
	 * @param array<string,mixed> $result Import result.
	 * @param array<string,mixed> $args Normalized import options.
	 * @return array<string,mixed>
	 */
	protected function build_import_report( ImportSession $session, array $result, array $args ): array {
		$created          = $this->build_import_report_groups( $session->get_created() );
		$updated          = $this->build_import_report_groups( $session->get_updated() );
		$conditions_count = 0;

		foreach ( array_merge( $session->get_created()['elementor_library'] ?? [], $session->get_updated()['elementor_library'] ?? [] ) as $post_id ) {
			if ( ! empty( get_post_meta( absint( $post_id ), '_elementor_conditions', true ) ) ) {
				$conditions_count++;
			}
		}

		$homepage_id           = absint( get_option( 'page_on_front' ) );
		$site_settings_on      = ! empty( $args['apply_site_settings'] );
		$site_settings_result  = isset( $result['raw'] ) && is_array( $result['raw'] ) ? $result['raw'] : $result;
		$site_settings_applied = $site_settings_on && ! empty( $site_settings_result['site-settings'] );
		$conditions_on         = ! empty( $args['apply_template_conditions'] ) || ! empty( $args['activate_templates'] );
		$conditions_stored     = $conditions_on && $conditions_count > 0;
		$theme_builder_active  = class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' );
		$conditions_applied    = $conditions_stored && $theme_builder_active;
		$homepage_on           = ! empty( $args['set_homepage'] );
		$homepage_applied      = $homepage_on
			&& $homepage_id > 0
			&& $session->get_package_id() === (string) get_post_meta( $homepage_id, '_directorist_import_package_id', true );

		return [
			'package_id'      => $session->get_package_id(),
			'package_version' => $session->get_package_version(),
			'site_url'        => home_url( '/' ),
			'created'         => $created,
			'updated'         => $updated,
			'warnings'        => array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $result['warnings'] ?? [] ) ) ) ),
			'totals'          => [
				'created'  => array_sum( array_column( $created, 'count' ) ),
				'updated'  => array_sum( array_column( $updated, 'count' ) ),
				'skipped'  => absint( $result['skipped'] ?? 0 ),
				'replaced' => absint( $result['replaced'] ?? 0 ),
			],
			'components'      => isset( $result['components'] ) && is_array( $result['components'] ) ? $result['components'] : [],
			'site_changes'    => array_merge(
				[
				[
					'key'    => 'site_settings',
					'status' => $site_settings_applied ? 'applied' : ( $site_settings_on ? 'unchanged' : 'preserved' ),
					'label'  => __( 'Elementor site settings', 'directorist-elementor' ),
					'detail' => $site_settings_applied
						? __( 'Imported colors, typography, and layout settings were applied.', 'directorist-elementor' )
						: ( $site_settings_on
							? __( 'The package did not contain site settings to apply.', 'directorist-elementor' )
							: __( 'Existing Elementor site settings were preserved.', 'directorist-elementor' ) ),
				],
				[
					'key'    => 'template_conditions',
					'status' => $conditions_applied ? 'applied' : ( $conditions_on ? 'unchanged' : 'preserved' ),
					'label'  => __( 'Template conditions', 'directorist-elementor' ),
					'detail' => $conditions_applied
						? sprintf(
							/* translators: %d: number of templates with active conditions. */
							_n( '%d template condition was activated.', '%d template conditions were activated.', $conditions_count, 'directorist-elementor' ),
							$conditions_count
						)
						: ( $conditions_stored
							? sprintf(
								/* translators: %d: number of templates with stored conditions. */
								_n( '%d template condition was imported but remains inactive until Elementor Pro Theme Builder is available.', '%d template conditions were imported but remain inactive until Elementor Pro Theme Builder is available.', $conditions_count, 'directorist-elementor' ),
								$conditions_count
							)
							: ( $conditions_on
							? __( 'The package did not contain template conditions to activate.', 'directorist-elementor' )
							: __( 'Existing template conditions were preserved.', 'directorist-elementor' ) ) ),
				],
				[
					'key'      => 'homepage',
					'status'   => $homepage_applied ? 'applied' : ( $homepage_on ? 'unchanged' : 'preserved' ),
					'label'    => __( 'Homepage', 'directorist-elementor' ),
					'detail'   => $homepage_applied
						? sprintf(
							/* translators: %s: imported homepage title. */
							__( 'Set to %s.', 'directorist-elementor' ),
							get_the_title( $homepage_id ) ?: __( 'the imported homepage', 'directorist-elementor' )
						)
						: ( $homepage_on
							? __( 'The package did not declare an imported homepage.', 'directorist-elementor' )
							: __( 'The existing homepage setting was preserved.', 'directorist-elementor' ) ),
					'view_url' => $homepage_applied ? get_permalink( $homepage_id ) : '',
				],
				],
				$this->build_component_report_changes( (array) ( $result['components'] ?? [] ) )
			),
		];
	}

	/**
	 * Describe portable Directorist data imported alongside builder content.
	 *
	 * @param array<string,mixed> $components Component import results.
	 * @return array<int,array<string,string>>
	 */
	protected function build_component_report_changes( array $components ): array {
		if ( empty( $components['pricing_plans'] ) || ! is_array( $components['pricing_plans'] ) ) {
			return [];
		}

		$result   = $components['pricing_plans'];
		$imported = absint( $result['imported'] ?? 0 );
		$updated  = absint( $result['updated'] ?? 0 );
		$skipped  = absint( $result['skipped'] ?? 0 );
		$replaced = absint( $result['replaced'] ?? 0 );

		return [
			[
				'key'    => 'pricing_plans',
				'status' => $imported + $updated + $replaced > 0 ? 'applied' : 'unchanged',
				'label'  => __( 'Pricing plans', 'directorist-elementor' ),
				'detail' => sprintf(
					/* translators: 1: created plans, 2: updated plans, 3: replaced plans, 4: skipped plans. */
					__( '%1$d created, %2$d updated, %3$d replaced, and %4$d skipped.', 'directorist-elementor' ),
					$imported,
					$updated,
					$replaced,
					$skipped
				),
			],
		];
	}

	/**
	 * Group imported post IDs by post type for the completion report.
	 *
	 * @param array<string,array<int>> $objects Imported object IDs by type.
	 * @return array<int,array<string,mixed>>
	 */
	protected function build_import_report_groups( array $objects ): array {
		$groups = [];

		foreach ( $objects as $post_type => $post_ids ) {
			$post_type_object = get_post_type_object( $post_type );
			$items            = [];

			foreach ( array_values( array_unique( array_map( 'absint', (array) $post_ids ) ) ) as $post_id ) {
				$post = get_post( $post_id );

				if ( ! $post instanceof \WP_Post ) {
					continue;
				}

				$items[] = [
					'id'       => $post_id,
					'title'    => get_the_title( $post_id ) ?: __( '(Untitled)', 'directorist-elementor' ),
					'edit_url' => get_edit_post_link( $post_id, 'raw' ) ?: '',
					'view_url' => 'publish' === $post->post_status ? get_permalink( $post_id ) : '',
				];
			}

			if ( empty( $items ) ) {
				continue;
			}

			$groups[] = [
				'type'  => sanitize_key( (string) $post_type ),
				'label' => $post_type_object && isset( $post_type_object->labels->name )
					? (string) $post_type_object->labels->name
					: ucwords( str_replace( [ '-', '_' ], ' ', (string) $post_type ) ),
				'count' => count( $items ),
				'items' => $items,
			];
		}

		usort(
			$groups,
			static function ( array $first, array $second ): int {
				return strcasecmp( (string) $first['label'], (string) $second['label'] );
			}
		);

		return $groups;
	}

	/**
	 * Add Directorist tracking metadata and clear Elementor caches after kit import.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param array<string,mixed> $raw_result Raw Elementor import result.
	 * @param string              $package_file Zip package file.
	 * @param array<string,mixed> $args Import args.
	 * @param string              $elementor_session_id Elementor native import session id.
	 * @return array<string,mixed>
	 */
	protected function finalize_elementor_kit_import( ImportSession $session, array $manifest, array $raw_result, string $package_file, array $args = [], string $elementor_session_id = '' ): array {
		$imported_posts      = $this->collect_elementor_kit_imported_posts( $raw_result, $elementor_session_id );
		$media_id_map        = $this->collect_elementor_kit_media_id_map( $raw_result );
		$media_reconcile     = $this->record_elementor_kit_media( $session, $media_id_map );
		$media_id_map        = $media_reconcile['media_id_map'];
		$duplicate_media_ids = $media_reconcile['duplicate_ids'];
		$media_id_map        = $this->import_missing_directorist_listing_media( $session, $manifest, $imported_posts, $media_id_map );
		$failed              = $this->collect_elementor_kit_import_errors( $raw_result );
		$warnings            = array_merge(
			$this->collect_unavailable_content_type_warnings( $manifest, $args ),
			$this->collect_nonportable_elementor_css_warnings( $manifest, $package_file )
		);
		$template_meta      = isset( $manifest['directorist']['templates'] ) && is_array( $manifest['directorist']['templates'] ) ? $manifest['directorist']['templates'] : [];
		$document_meta      = isset( $manifest['directorist']['documents'] ) && is_array( $manifest['directorist']['documents'] ) ? $manifest['directorist']['documents'] : [];
		$activate_templates = ! empty( $args['activate_templates'] );
		$conflict_behavior  = $this->normalize_conflict_behavior( (string) ( $args['conflict_behavior'] ?? 'update' ) );
		$term_id_map        = $this->collect_elementor_kit_term_id_map( $raw_result );
		$post_date_map      = $this->read_elementor_kit_post_dates( $package_file, $imported_posts );
		$processed          = 0;
		$skipped            = 0;
		$replaced           = 0;

		$this->record_elementor_kit_term_id_map( $session, $term_id_map );
		$media_id_map = $this->restore_imported_taxonomy_media( $session, $manifest, $term_id_map, $media_id_map );
		$this->restore_imported_directory_builder_data( $session, $manifest, $term_id_map );
		$component_import = ! empty( $args['include_content'] )
			? $this->import_directorist_components( $session, $manifest, $package_file, $term_id_map, $conflict_behavior )
			: $this->get_empty_component_import_result();
		$failed           = array_merge( $failed, $component_import['errors'] );
		$warnings         = array_merge( $warnings, $component_import['warnings'] );
		$this->active_pricing_plan_id_map = $component_import['pricing_plan_id_map'];

		foreach ( $imported_posts as $imported_post ) {
			$post_id   = absint( $imported_post['post_id'] ?? 0 );
			$post_type = sanitize_key( (string) ( $imported_post['post_type'] ?? get_post_type( $post_id ) ) );
			$source_id = sanitize_text_field( (string) ( $imported_post['source_id'] ?? '' ) );

			if ( $post_id <= 0 || '' === $post_type || ! get_post( $post_id ) ) {
				continue;
			}

			$meta           = $this->resolve_directorist_document_meta( $document_meta, $template_meta, $post_type, $source_id );
			$source_uid     = sanitize_text_field( (string) ( $meta['source_uid'] ?? $session->get_package_id() . ':' . $post_type . ':' . $source_id ) );
			$native_post_id = $post_id;
			$this->restore_imported_post_date( $post_id, $post_type, $source_id, $post_date_map );
			$this->remap_imported_post_media_meta( $post_id, $media_id_map );
			$conflict       = $this->resolve_imported_post_conflict( $post_id, $source_uid, $post_type, $source_id, $conflict_behavior );
			$post_id        = absint( $conflict['post_id'] ?? $post_id );
			$action         = sanitize_key( (string) ( $conflict['action'] ?? 'created' ) );

			if ( $post_id <= 0 ) {
				continue;
			}

			if ( 'skipped' === $action ) {
				$skipped++;
			} elseif ( 'updated' === $action ) {
				$session->record_updated( $post_type, $post_id );
			} else {
				$session->record_created( $post_type, $post_id );

				if ( 'replaced' === $action ) {
					$replaced++;
				}
			}

			if ( '' !== $source_id ) {
				$this->map_imported_post_id( $session, $post_type, $source_id, $post_id );
			}

			$this->map_native_imported_post_id( $session, $post_type, $native_post_id, $post_id );
			$session->map_id( 'post_uid', $source_uid, $post_id );

			update_post_meta( $post_id, '_directorist_import_source_uid', $source_uid );
			update_post_meta( $post_id, '_directorist_import_package_id', $session->get_package_id() );
			update_post_meta( $post_id, '_directorist_import_package_version', $session->get_package_version() );
			update_post_meta( $post_id, '_directorist_import_last_imported_at', current_time( 'mysql' ) );

			if ( 'at_biz_dir' === $post_type ) {
				$this->remap_directorist_listing_directory_type( $post_id, $term_id_map );
			}

			if ( 'elementor_library' === $post_type ) {
				if ( $activate_templates && ! empty( $meta['conditions'] ) && is_array( $meta['conditions'] ) ) {
					update_post_meta( $post_id, '_elementor_conditions', $this->remap_elementor_template_conditions( $meta['conditions'], $session, $term_id_map ) );
				} elseif ( ! $activate_templates ) {
					delete_post_meta( $post_id, '_elementor_conditions' );
				}

				$this->ensure_imported_template_data( $post_id, $source_id, $manifest, $package_file, $term_id_map, $session );
			} else {
				$this->ensure_imported_content_data( $post_id, $post_type, $source_id, $manifest, $package_file, $term_id_map, $session );
			}

			$this->clear_elementor_cache_for_post( $post_id );
			$session->log( 'info', __( 'Imported Elementor kit item.', 'directorist-elementor' ), [ 'post_id' => $post_id, 'post_type' => $post_type, 'source_id' => $source_id, 'action' => $action ] );
			$processed++;
		}

		if ( ! empty( $args['include_templates'] ) ) {
			$fallback_templates = $this->import_missing_elementor_kit_templates( $session, $manifest, $package_file, $term_id_map, $activate_templates, $conflict_behavior );
			$processed         += absint( $fallback_templates['imported'] ?? 0 );
			$skipped           += absint( $fallback_templates['skipped'] ?? 0 );
			$replaced          += absint( $fallback_templates['replaced'] ?? 0 );
			$failed             = array_merge( $failed, (array) ( $fallback_templates['errors'] ?? [] ) );
		}

		$kit_shell = $this->finalize_elementor_kit_shell( $session, $manifest, $conflict_behavior );

		if ( ! empty( $kit_shell['post_id'] ) ) {
			if ( 'skipped' === $kit_shell['action'] ) {
				$skipped++;
			} elseif ( 'updated' === $kit_shell['action'] ) {
				$session->record_updated( 'elementor_library', absint( $kit_shell['post_id'] ) );
			} else {
				$session->record_created( 'elementor_library', absint( $kit_shell['post_id'] ) );

				if ( 'replaced' === $kit_shell['action'] ) {
					$replaced++;
				}
			}

			$processed++;
		}

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && is_object( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}

		$this->remap_directorist_term_directory_type_meta( $term_id_map );
		$processed += $this->repair_imported_nav_menus( $session, $manifest, $package_file, $term_id_map, $elementor_session_id );
		\DirectoristElementor\ElementorV4\ThemeBuilder\ThemeBuilderSupport::get_instance()->refresh_directory_single_documents();
		$failed = array_merge(
			$failed,
			$this->finalize_imported_elementor_documents( $session, $manifest, $term_id_map, $activate_templates )
		);

		if ( $activate_templates && ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			$warnings[] = __( 'Template conditions were imported but remain inactive because Elementor Pro Theme Builder is unavailable.', 'directorist-elementor' );
		}

		$this->refresh_elementor_theme_builder_conditions_cache();
		update_option( self::DEFERRED_THEME_BUILDER_REFRESH_OPTION, time(), false );
		$this->remap_imported_listing_permalink_strings( $session );
		$this->remap_imported_source_site_urls( $session, $manifest );
		$this->remap_imported_menu_item_css_selectors( $session );
		$this->delete_reconciled_media_duplicates( $duplicate_media_ids );

		if ( ! empty( $args['set_homepage'] ) ) {
			$this->apply_imported_homepage( $session, $manifest );
		}

		$session_media_ids = array_values(
			array_unique(
				array_merge(
					(array) ( $session->get_created()['attachment'] ?? [] ),
					(array) ( $session->get_updated()['attachment'] ?? [] )
				)
			)
		);

		$result = [
			'imported'       => $processed + count( $session_media_ids ),
			'media_imported' => count( $session_media_ids ),
			'skipped'        => $skipped,
			'replaced'       => $replaced,
			'errors'         => array_values( array_filter( array_map( 'sanitize_text_field', $failed ) ) ),
			'warnings'       => $warnings,
			'components'     => $component_import['results'],
			'raw'            => $raw_result,
		];

		$this->active_pricing_plan_id_map = [];

		return $result;
	}

	/**
	 * Get a stable empty result for packages without portable components.
	 *
	 * @return array<string,mixed>
	 */
	protected function get_empty_component_import_result(): array {
		return [
			'results'             => [],
			'pricing_plan_id_map' => [],
			'errors'              => [],
			'warnings'            => [],
		];
	}

	/**
	 * Import builder-neutral Directorist components from an Elementor package.
	 *
	 * @param ImportSession                    $session Import session.
	 * @param array<string,mixed>              $manifest Package manifest.
	 * @param string                           $package_file Package archive.
	 * @param array<string,array<int,int>>     $term_id_map Imported term ID map.
	 * @param string                           $conflict_behavior Conflict behavior.
	 * @return array<string,mixed>
	 */
	protected function import_directorist_components( ImportSession $session, array $manifest, string $package_file, array $term_id_map, string $conflict_behavior ): array {
		$result   = $this->get_empty_component_import_result();
		$metadata = isset( $manifest['directorist']['components'] ) && is_array( $manifest['directorist']['components'] )
			? $manifest['directorist']['components']
			: [];

		if ( empty( $metadata['items'] ) ) {
			return $result;
		}

		$path = sanitize_text_field( (string) ( $metadata['path'] ?? 'directorist/components.json' ) );

		if ( 'directorist/components.json' !== $path ) {
			$result['errors'][] = __( 'The Directorist component package path is invalid.', 'directorist-elementor' );
			return $result;
		}

		$payload = $this->read_zip_json_file( $package_file, $path );

		if ( is_wp_error( $payload ) ) {
			$result['errors'][] = $payload->get_error_message();
			return $result;
		}

		if ( 'directorist-components-v1' !== (string) ( $payload['schema_version'] ?? '' ) ) {
			$result['errors'][] = __( 'The Directorist component package uses an unsupported schema.', 'directorist-elementor' );
			return $result;
		}

		$pricing = isset( $payload['components']['pricing_plans'] ) && is_array( $payload['components']['pricing_plans'] )
			? $payload['components']['pricing_plans']
			: [];

		if ( empty( $pricing ) ) {
			return $result;
		}

		$pricing_class = '\DirectoristPricingPlan\App\TemplateData\PortablePlanData';

		if ( ! class_exists( $pricing_class ) || ! is_callable( [ $pricing_class, 'import' ] ) ) {
			$result['warnings'][] = __( 'Pricing plans were not imported because Directorist Pricing Plans is unavailable.', 'directorist-elementor' );
			return $result;
		}

		$pricing_result = $pricing_class::import(
			$pricing,
			[
				'package_id'       => $session->get_package_id(),
				'conflict_behavior' => $conflict_behavior,
				'term_id_map'      => $term_id_map,
			]
		);

		if ( is_wp_error( $pricing_result ) ) {
			$result['errors'][] = $pricing_result->get_error_message();
			return $result;
		}

		$result['results']['pricing_plans'] = $pricing_result;
		$result['warnings'] = array_merge( $result['warnings'], (array) ( $pricing_result['warnings'] ?? [] ) );

		foreach ( (array) ( $pricing_result['plan_id_map'] ?? [] ) as $source_id => $target_id ) {
			$source_id = absint( $source_id );
			$target_id = absint( $target_id );

			if ( $source_id > 0 && $target_id > 0 ) {
				$result['pricing_plan_id_map'][ $source_id ] = $target_id;
			}
		}

		return $result;
	}

	/**
	 * Report package content that could not be registered by an inactive plugin.
	 *
	 * Elementor silently skips WXR files for unavailable custom post types. Keep
	 * the import usable, but make that omission explicit in the completion report.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param array<string,mixed> $args Normalized import arguments.
	 * @return array<int,string>
	 */
	protected function collect_unavailable_content_type_warnings( array $manifest, array $args ): array {
		if ( empty( $args['include_content'] ) || empty( $manifest['custom-post-type-title'] ) || ! is_array( $manifest['custom-post-type-title'] ) ) {
			return [];
		}

		$warnings = [];

		foreach ( $manifest['custom-post-type-title'] as $post_type => $details ) {
			$post_type = sanitize_key( (string) $post_type );

			if ( '' === $post_type || post_type_exists( $post_type ) ) {
				continue;
			}

			$label = is_array( $details )
				? sanitize_text_field( (string) ( $details['label'] ?? $details['name'] ?? $post_type ) )
				: sanitize_text_field( (string) $details );

			$warnings[] = sprintf(
				/* translators: %s: unavailable content type label. */
				__( '%s content was not imported because the plugin that registers it is unavailable. Install or activate the required plugin, then run the import again.', 'directorist-elementor' ),
				'' !== $label ? $label : $post_type
			);
		}

		return array_values( array_unique( $warnings ) );
	}

	/**
	 * Report custom CSS selectors that target element IDs absent from the export.
	 *
	 * Elementor regenerates element IDs while exporting templates. Explicit
	 * `.elementor-element-{id}` selectors are portable only when the referenced
	 * ID exists in the exported content.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param string              $package_file Zip package file.
	 * @return array<int,string>
	 */
	protected function collect_nonportable_elementor_css_warnings( array $manifest, string $package_file ): array {
		if ( ! class_exists( 'ZipArchive' ) || empty( $manifest['templates'] ) || ! is_array( $manifest['templates'] ) ) {
			return [];
		}

		$zip = new \ZipArchive();

		if ( true !== $zip->open( $package_file ) ) {
			return [];
		}

		$warnings = [];

		foreach ( $manifest['templates'] as $source_id => $template ) {
			$source_id = sanitize_file_name( (string) $source_id );
			$raw       = $zip->getFromName( 'templates/' . $source_id . '.json' );

			if ( false === $raw ) {
				continue;
			}

			$data = json_decode( $raw, true );

			if ( ! is_array( $data ) || empty( $data['content'] ) || ! is_array( $data['content'] ) ) {
				continue;
			}

			$element_ids = [];
			$custom_css  = [];
			$this->collect_elementor_css_references( $data['content'], $element_ids, $custom_css );
			$missing_ids = [];

			foreach ( $custom_css as $css ) {
				if ( ! preg_match_all( '/\.elementor-element-([A-Za-z0-9_-]+)/', $css, $matches ) ) {
					continue;
				}

				foreach ( $matches[1] as $referenced_id ) {
					if ( ! isset( $element_ids[ $referenced_id ] ) ) {
						$missing_ids[ $referenced_id ] = true;
					}
				}
			}

			if ( empty( $missing_ids ) ) {
				continue;
			}

			$title = is_array( $template )
				? sanitize_text_field( (string) ( $template['title'] ?? $source_id ) )
				: $source_id;

			$warnings[] = sprintf(
				/* translators: %s: Elementor template title. */
				__( '%s contains custom CSS that targets Elementor element IDs missing from the exported template. Replace those selectors with stable CSS classes in the source template, then export it again.', 'directorist-elementor' ),
				'' !== $title ? $title : $source_id
			);
		}

		$zip->close();

		return array_values( array_unique( $warnings ) );
	}

	/**
	 * Collect exported element IDs and custom CSS declarations recursively.
	 *
	 * @param array<int,array<string,mixed>> $elements Elementor elements.
	 * @param array<string,bool>             $element_ids Exported element IDs.
	 * @param array<int,string>              $custom_css Custom CSS declarations.
	 * @return void
	 */
	protected function collect_elementor_css_references( array $elements, array &$element_ids, array &$custom_css ): void {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}

			$element_id = sanitize_key( (string) ( $element['id'] ?? '' ) );

			if ( '' !== $element_id ) {
				$element_ids[ $element_id ] = true;
			}

			$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : [];

			if ( isset( $settings['custom_css'] ) && is_string( $settings['custom_css'] ) && '' !== trim( $settings['custom_css'] ) ) {
				$custom_css[] = $settings['custom_css'];
			}

			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$this->collect_elementor_css_references( $element['elements'], $element_ids, $custom_css );
			}
		}
	}

	/**
	 * Import template JSON files when Elementor skips its Pro-only template runner.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param string              $package_file Zip package file.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @param bool                $activate_templates Whether to restore template conditions.
	 * @param string              $conflict_behavior Conflict behavior.
	 * @return array{imported:int,skipped:int,replaced:int,errors:array<int,string>}
	 */
	protected function import_missing_elementor_kit_templates( ImportSession $session, array $manifest, string $package_file, array $term_id_map, bool $activate_templates, string $conflict_behavior ): array {
		$templates = isset( $manifest['templates'] ) && is_array( $manifest['templates'] ) ? $manifest['templates'] : [];
		$documents = isset( $manifest['directorist']['documents'] ) && is_array( $manifest['directorist']['documents'] ) ? $manifest['directorist']['documents'] : [];

		$processed = 0;
		$skipped   = 0;
		$replaced  = 0;
		$errors    = [];

		foreach ( $templates as $source_id => $template ) {
			if ( ! is_array( $template ) ) {
				continue;
			}

			$source_id = sanitize_text_field( (string) $source_id );

			if ( '' === $source_id || $this->get_mapped_post_id( $session, 'elementor_library', $source_id ) ) {
				continue;
			}

			$meta       = isset( $documents[ 'elementor_library:' . $source_id ] ) && is_array( $documents[ 'elementor_library:' . $source_id ] ) ? $documents[ 'elementor_library:' . $source_id ] : [];
			$source_uid = sanitize_text_field( (string) ( $meta['source_uid'] ?? $session->get_package_id() . ':elementor_library:' . $source_id ) );
			$title      = sanitize_text_field( (string) ( $template['title'] ?? $meta['title'] ?? $source_id ) );

			$post_id = wp_insert_post(
				[
					'post_title'  => '' !== $title ? $title : __( 'Imported Elementor Template', 'directorist-elementor' ),
					'post_type'   => 'elementor_library',
					'post_status' => 'publish',
					'post_name'   => sanitize_title( '' !== $title ? $title : $source_id ),
				],
				true
			);

			if ( is_wp_error( $post_id ) ) {
				$errors[] = $post_id->get_error_message();
				continue;
			}

			$post_id        = absint( $post_id );
			$native_post_id = $post_id;
			$this->ensure_imported_template_data( $post_id, $source_id, $manifest, $package_file, $term_id_map, $session );

			if ( $activate_templates && ! empty( $meta['conditions'] ) && is_array( $meta['conditions'] ) ) {
				update_post_meta( $post_id, '_elementor_conditions', $this->remap_elementor_template_conditions( $meta['conditions'], $session, $term_id_map ) );
			} elseif ( ! $activate_templates ) {
				delete_post_meta( $post_id, '_elementor_conditions' );
			}

			$conflict = $this->resolve_imported_post_conflict( $post_id, $source_uid, 'elementor_library', $source_id, $conflict_behavior );
			$post_id  = absint( $conflict['post_id'] ?? $post_id );
			$action   = sanitize_key( (string) ( $conflict['action'] ?? 'created' ) );

			if ( $post_id <= 0 ) {
				continue;
			}

			if ( 'skipped' === $action ) {
				$skipped++;
			} elseif ( 'updated' === $action ) {
				$session->record_updated( 'elementor_library', $post_id );
			} else {
				$session->record_created( 'elementor_library', $post_id );

				if ( 'replaced' === $action ) {
					$replaced++;
				}
			}

			if ( '' !== $source_id ) {
				$this->map_imported_post_id( $session, 'elementor_library', $source_id, $post_id );
				$session->map_id( 'fallback_template_source_id', $source_id, $post_id );
			}

			$this->map_native_imported_post_id( $session, 'elementor_library', $native_post_id, $post_id );
			$session->map_id( 'post_uid', $source_uid, $post_id );
			update_post_meta( $post_id, '_directorist_import_source_uid', $source_uid );
			update_post_meta( $post_id, '_directorist_import_package_id', $session->get_package_id() );
			update_post_meta( $post_id, '_directorist_import_package_version', $session->get_package_version() );
			update_post_meta( $post_id, '_directorist_import_last_imported_at', current_time( 'mysql' ) );
			$this->clear_elementor_cache_for_post( $post_id );

			$session->log( 'info', __( 'Imported Elementor template fallback item.', 'directorist-elementor' ), [ 'post_id' => $post_id, 'source_id' => $source_id, 'action' => $action ] );
			$processed++;
		}

		return [
			'imported' => $processed,
			'skipped'  => $skipped,
			'replaced' => $replaced,
			'errors'   => $errors,
		];
	}

	/**
	 * Track and reconcile the native Elementor kit shell post.
	 *
	 * Elementor creates a site-kit library record outside of the normal template
	 * runner result. Tag it so repeat imports can honor update/skip/replace.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param string              $conflict_behavior Conflict behavior.
	 * @return array{post_id:int,action:string}|array{}
	 */
	protected function finalize_elementor_kit_shell( ImportSession $session, array $manifest, string $conflict_behavior ): array {
		$title      = sanitize_text_field( (string) ( $manifest['title'] ?? $manifest['name'] ?? $session->get_package_id() ) );
		$source_uid = $session->get_package_id() . ':elementor_library:site-kit';
		$fresh_id   = $this->find_untracked_elementor_kit_shell_id( $title );

		if ( $fresh_id <= 0 ) {
			return [];
		}

		$existing_id = $this->find_existing_imported_post_id( $source_uid, $fresh_id );

		if ( $existing_id <= 0 && 'duplicate' !== $conflict_behavior ) {
			$existing_id = $this->find_untracked_elementor_kit_shell_id( $title, $fresh_id, 'ASC' );
		}

		if ( $existing_id > 0 && 'skip' === $conflict_behavior ) {
			$this->delete_elementor_kit_shell( $fresh_id, $existing_id );
			$this->mark_elementor_kit_shell_imported( $existing_id, $source_uid, $session );
			$this->cleanup_untracked_elementor_kit_shells( $title, $existing_id );

			return [
				'post_id' => $existing_id,
				'action'  => 'skipped',
			];
		}

		if ( $existing_id > 0 && 'replace' === $conflict_behavior ) {
			$this->delete_elementor_kit_shell( $existing_id, $fresh_id );
			$this->mark_elementor_kit_shell_imported( $fresh_id, $source_uid, $session );
			$this->cleanup_untracked_elementor_kit_shells( $title, $fresh_id );

			return [
				'post_id' => $fresh_id,
				'action'  => 'replaced',
			];
		}

		if ( $existing_id > 0 && 'update' === $conflict_behavior && $this->copy_imported_post_to_existing( $fresh_id, $existing_id ) ) {
			$this->delete_elementor_kit_shell( $fresh_id, $existing_id );
			$this->mark_elementor_kit_shell_imported( $existing_id, $source_uid, $session );
			$this->cleanup_untracked_elementor_kit_shells( $title, $existing_id );

			return [
				'post_id' => $existing_id,
				'action'  => 'updated',
			];
		}

		$this->mark_elementor_kit_shell_imported( $fresh_id, $source_uid, $session );
		$this->cleanup_untracked_elementor_kit_shells( $title, $fresh_id );

		return [
			'post_id' => $fresh_id,
			'action'  => 'created',
		];
	}

	/**
	 * Find an Elementor site-kit shell post created by the native importer.
	 *
	 * @param string $title Exact kit title.
	 * @param int    $exclude_id Post ID to ignore.
	 * @param string $order Sort order.
	 * @return int
	 */
	protected function find_untracked_elementor_kit_shell_id( string $title, int $exclude_id = 0, string $order = 'DESC' ): int {
		$posts = get_posts(
			[
				'post_type'      => 'elementor_library',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC',
				'post__not_in'   => $exclude_id > 0 ? [ $exclude_id ] : [],
				'meta_query'     => [
					'relation' => 'AND',
					[
						'key'   => '_elementor_template_type',
						'value' => 'kit',
					],
					[
						'key'     => '_directorist_import_source_uid',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		foreach ( $posts as $post_id ) {
			$post = get_post( absint( $post_id ) );

			if ( $post && $title === $post->post_title ) {
				return absint( $post_id );
			}
		}

		return 0;
	}

	/**
	 * Store Directorist import metadata on the native Elementor kit shell.
	 *
	 * @param int           $post_id Post ID.
	 * @param string        $source_uid Stable source UID.
	 * @param ImportSession $session Import session.
	 * @return void
	 */
	protected function mark_elementor_kit_shell_imported( int $post_id, string $source_uid, ImportSession $session ): void {
		update_post_meta( $post_id, '_directorist_import_source_uid', $source_uid );
		update_post_meta( $post_id, '_directorist_import_package_id', $session->get_package_id() );
		update_post_meta( $post_id, '_directorist_import_package_version', $session->get_package_version() );
		update_post_meta( $post_id, '_directorist_import_last_imported_at', current_time( 'mysql' ) );
		$this->clear_elementor_cache_for_post( $post_id );
	}

	/**
	 * Remove untracked native Elementor kit shells left from older imports.
	 *
	 * @param string $title Exact kit title.
	 * @param int    $keep_id Post ID to keep.
	 * @return void
	 */
	protected function cleanup_untracked_elementor_kit_shells( string $title, int $keep_id ): void {
		$posts = get_posts(
			[
				'post_type'      => 'elementor_library',
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'post__not_in'   => $keep_id > 0 ? [ $keep_id ] : [],
				'meta_query'     => [
					'relation' => 'AND',
					[
						'key'   => '_elementor_template_type',
						'value' => 'kit',
					],
					[
						'key'     => '_directorist_import_source_uid',
						'compare' => 'NOT EXISTS',
					],
				],
			]
		);

		foreach ( $posts as $post_id ) {
			$post = get_post( absint( $post_id ) );

			if ( $post && $title === $post->post_title ) {
				$this->delete_elementor_kit_shell( absint( $post_id ), $keep_id );
			}
		}
	}

	/**
	 * Delete an imported Elementor kit shell without triggering the UI confirmation.
	 *
	 * @param int $post_id Kit shell post ID.
	 * @param int $fallback_kit_id Kit ID to keep active when needed.
	 * @return void
	 */
	protected function delete_elementor_kit_shell( int $post_id, int $fallback_kit_id = 0 ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		foreach ( [ 'elementor_active_kit', 'elementor_previous_kit' ] as $option_name ) {
			if ( absint( get_option( $option_name ) ) === $post_id && $fallback_kit_id > 0 ) {
				update_option( $option_name, $fallback_kit_id );
			}
		}

		$had_force_delete = array_key_exists( 'force_delete_kit', $_GET );
		$force_delete    = $had_force_delete ? $_GET['force_delete_kit'] : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$_GET['force_delete_kit'] = '1';
		wp_delete_post( $post_id, true );

		if ( $had_force_delete ) {
			$_GET['force_delete_kit'] = $force_delete;
		} else {
			unset( $_GET['force_delete_kit'] );
		}
	}

	/**
	 * Resolve Directorist source metadata for an imported document.
	 *
	 * @param array<string,mixed> $document_meta Site-kit document metadata.
	 * @param array<string,mixed> $template_meta Legacy template metadata.
	 * @param string              $post_type Imported post type.
	 * @param string              $source_id Source object id.
	 * @return array<string,mixed>
	 */
	protected function resolve_directorist_document_meta( array $document_meta, array $template_meta, string $post_type, string $source_id ): array {
		$key = sanitize_key( $post_type ) . ':' . sanitize_text_field( $source_id );

		if ( isset( $document_meta[ $key ] ) && is_array( $document_meta[ $key ] ) ) {
			return $document_meta[ $key ];
		}

		if ( 'elementor_library' === $post_type && isset( $template_meta[ $source_id ] ) && is_array( $template_meta[ $source_id ] ) ) {
			return $template_meta[ $source_id ];
		}

		return [];
	}

	/**
	 * Normalize import behavior for Elementor-native site kit packages.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param array<string,mixed> $args Import args.
	 * @return array<string,mixed>
	 */
	protected function normalize_elementor_kit_import_args( array $manifest, array $args ): array {
		$defaults = isset( $manifest['directorist']['import_defaults'] ) && is_array( $manifest['directorist']['import_defaults'] )
			? $manifest['directorist']['import_defaults']
			: [];

		$normalized = $args;
		$normalized['include_templates'] = array_key_exists( 'include_templates', $args ) ? (bool) $args['include_templates'] : (bool) ( $defaults['include_templates'] ?? true );
		$normalized['include_content'] = array_key_exists( 'include_content', $args ) ? (bool) $args['include_content'] : (bool) ( $defaults['include_content'] ?? true );
		$normalized['apply_site_settings'] = array_key_exists( 'apply_site_settings', $args ) ? (bool) $args['apply_site_settings'] : (bool) ( $defaults['apply_site_settings'] ?? false );
		$normalized['apply_template_conditions'] = array_key_exists( 'apply_template_conditions', $args ) ? (bool) $args['apply_template_conditions'] : (bool) ( $defaults['apply_template_conditions'] ?? false );
		$normalized['set_homepage'] = array_key_exists( 'set_homepage', $args ) ? (bool) $args['set_homepage'] : (bool) ( $defaults['set_homepage'] ?? false );

		if ( ! empty( $args['activate_templates'] ) ) {
			$normalized['apply_template_conditions'] = true;
		}

		$normalized['activate_templates'] = ! empty( $normalized['apply_template_conditions'] );

		return $normalized;
	}

	/**
	 * Capture homepage-related options before Elementor's native importer runs.
	 *
	 * @return array<string,mixed>
	 */
	protected function capture_homepage_settings(): array {
		return [
			'show_on_front'  => get_option( 'show_on_front' ),
			'page_on_front'  => get_option( 'page_on_front' ),
			'page_for_posts' => get_option( 'page_for_posts' ),
		];
	}

	/**
	 * Restore homepage-related options after a safe import.
	 *
	 * @param array<string,mixed> $snapshot Captured options.
	 * @return void
	 */
	protected function restore_homepage_settings( array $snapshot ): void {
		foreach ( [ 'show_on_front', 'page_on_front', 'page_for_posts' ] as $option_name ) {
			if ( array_key_exists( $option_name, $snapshot ) ) {
				update_option( $option_name, $snapshot[ $option_name ] );
			}
		}
	}

	/**
	 * Set the imported homepage declared by the Elementor site-kit manifest.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @return void
	 */
	protected function apply_imported_homepage( ImportSession $session, array $manifest ): void {
		$pages = isset( $manifest['content']['page'] ) && is_array( $manifest['content']['page'] ) ? $manifest['content']['page'] : [];

		foreach ( $pages as $source_id => $page ) {
			if ( ! is_array( $page ) || empty( $page['show_on_front'] ) ) {
				continue;
			}

			$page_id = $this->get_mapped_post_id( $session, 'page', (string) $source_id );

			if ( ! $page_id || 'page' !== get_post_type( $page_id ) ) {
				continue;
			}

			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', absint( $page_id ) );
			return;
		}
	}

	/**
	 * Strip Elementor template conditions before safe imports.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @return array<string,mixed>
	 */
	protected function strip_elementor_kit_template_conditions( array $manifest ): array {
		if ( ! empty( $manifest['templates'] ) && is_array( $manifest['templates'] ) ) {
			foreach ( $manifest['templates'] as $id => $template ) {
				if ( is_array( $template ) ) {
					unset( $template['conditions'] );
					$manifest['templates'][ $id ] = $template;
				}
			}
		}

		foreach ( [ 'templates', 'documents' ] as $directorist_key ) {
			if ( empty( $manifest['directorist'][ $directorist_key ] ) || ! is_array( $manifest['directorist'][ $directorist_key ] ) ) {
				continue;
			}

			foreach ( $manifest['directorist'][ $directorist_key ] as $id => $item ) {
				if ( is_array( $item ) ) {
					unset( $item['conditions'] );
					$manifest['directorist'][ $directorist_key ][ $id ] = $item;
				}
			}
		}

		return $manifest;
	}

	/**
	 * Prepare a native manifest that Elementor can import before term IDs exist.
	 *
	 * Directorist directory-scoped document types contain a directory term ID.
	 * Elementor cannot register the source-site type on the target site, so defer
	 * those templates to Directorist's fallback importer after taxonomy mappings
	 * have been collected.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @return array<string,mixed>
	 */
	protected function prepare_elementor_native_import_manifest( array $manifest ): array {
		$manifest  = $this->strip_elementor_kit_template_conditions( $manifest );
		$templates = isset( $manifest['templates'] ) && is_array( $manifest['templates'] ) ? $manifest['templates'] : [];

		foreach ( $templates as $source_id => $template ) {
			if ( ! is_array( $template ) ) {
				continue;
			}

			$document_type = sanitize_key( (string) ( $template['doc_type'] ?? '' ) );

			if ( 0 === strpos( $document_type, 'directorist-single-listing-directory-' ) ) {
				unset( $manifest['templates'][ $source_id ] );
			}
		}

		return $manifest;
	}

	/**
	 * Normalize conflict behavior values.
	 *
	 * @param string $behavior Requested behavior.
	 * @return string
	 */
	protected function normalize_conflict_behavior( string $behavior ): string {
		$behavior = sanitize_key( $behavior );

		return in_array( $behavior, [ 'skip', 'duplicate', 'update', 'replace' ], true ) ? $behavior : 'update';
	}

	/**
	 * Apply repeat-import behavior after Elementor creates a fresh item.
	 *
	 * Elementor's native kit importer always creates new posts. Directorist
	 * tracks source UIDs so repeated imports can behave predictably.
	 *
	 * @param int    $post_id Imported post id.
	 * @param string $source_uid Stable source UID.
	 * @param string $post_type Post type.
	 * @param string $source_id Source object id.
	 * @param string $behavior Conflict behavior.
	 * @return array{post_id:int,action:string}
	 */
	protected function resolve_imported_post_conflict( int $post_id, string $source_uid, string $post_type, string $source_id, string $behavior ): array {
		if ( 'duplicate' === $behavior || '' === $source_uid ) {
			return [
				'post_id' => $post_id,
				'action'  => 'created',
			];
		}

		$existing_id = $this->find_existing_imported_post_id( $source_uid, $post_id );

		if ( $existing_id <= 0 ) {
			return [
				'post_id' => $post_id,
				'action'  => 'created',
			];
		}

		if ( 'skip' === $behavior ) {
			wp_delete_post( $post_id, true );

			return [
				'post_id' => $existing_id,
				'action'  => 'skipped',
			];
		}

		if ( 'replace' === $behavior ) {
			wp_delete_post( $existing_id, true );

			return [
				'post_id' => $post_id,
				'action'  => 'replaced',
			];
		}

		$updated = $this->copy_imported_post_to_existing( $post_id, $existing_id );

		if ( $updated ) {
			$this->detach_imported_listing_media_before_delete( $post_id );
			wp_delete_post( $post_id, true );

			return [
				'post_id' => $existing_id,
				'action'  => 'updated',
			];
		}

		return [
			'post_id' => $post_id,
			'action'  => 'created',
		];
	}

	/**
	 * Transfer imported listing media ownership to the persistent listing.
	 *
	 * Directorist deletes a listing's preview and gallery attachments on
	 * before_delete_post. The update path has already copied these references to
	 * the persistent listing, so detach them from the temporary listing first.
	 *
	 * @param int $post_id Temporary imported listing ID.
	 * @return void
	 */
	protected function detach_imported_listing_media_before_delete( int $post_id ): void {
		if ( 'at_biz_dir' !== get_post_type( $post_id ) ) {
			return;
		}

		delete_post_meta( $post_id, '_listing_prv_img' );
		delete_post_meta( $post_id, '_listing_img' );
	}

	/**
	 * Find an existing imported object by source UID.
	 *
	 * @param string $source_uid Stable source UID.
	 * @param int    $exclude_id Newly imported post id to ignore.
	 * @return int
	 */
	protected function find_existing_imported_post_id( string $source_uid, int $exclude_id = 0 ): int {
		$posts = get_posts(
			[
				'post_type'      => $this->get_import_lookup_post_types(),
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'post__not_in'   => $exclude_id > 0 ? [ $exclude_id ] : [],
				'meta_key'       => '_directorist_import_source_uid',
				'meta_value'     => $source_uid,
			]
		);

		return ! empty( $posts[0] ) ? absint( $posts[0] ) : 0;
	}

	/**
	 * Copy imported post data and metadata onto an existing imported object.
	 *
	 * @param int $source_post_id Fresh imported post id.
	 * @param int $target_post_id Existing imported post id.
	 * @return bool
	 */
	protected function copy_imported_post_to_existing( int $source_post_id, int $target_post_id ): bool {
		$source = get_post( $source_post_id );
		$target = get_post( $target_post_id );

		if ( ! $source || ! $target || $source->post_type !== $target->post_type ) {
			return false;
		}

		$updated = wp_update_post(
			[
				'ID'            => $target_post_id,
				'post_title'    => $source->post_title,
				'post_content'  => $source->post_content,
				'post_excerpt'  => $source->post_excerpt,
				'post_status'   => $source->post_status,
				'post_date'     => $source->post_date,
				'post_date_gmt' => $source->post_date_gmt,
				'menu_order'    => $source->menu_order,
			],
			true
		);

		if ( is_wp_error( $updated ) ) {
			return false;
		}

		$this->copy_post_meta( $source_post_id, $target_post_id );
		$this->copy_post_terms( $source_post_id, $target_post_id, $source->post_type );

		return true;
	}

	/**
	 * Copy post metadata from one post to another.
	 *
	 * @param int $source_post_id Source post id.
	 * @param int $target_post_id Target post id.
	 * @return void
	 */
	protected function copy_post_meta( int $source_post_id, int $target_post_id ): void {
		$excluded_keys = [
			'_edit_lock',
			'_edit_last',
			'_elementor_import_session_id',
			'_directorist_import_last_imported_at',
		];
		$meta = get_post_meta( $source_post_id );

		foreach ( [ '_thumbnail_id', '_listing_prv_img', '_listing_img' ] as $media_key ) {
			if ( ! array_key_exists( $media_key, $meta ) ) {
				delete_post_meta( $target_post_id, $media_key );
			}
		}

		foreach ( $meta as $key => $values ) {
			if ( in_array( (string) $key, $excluded_keys, true ) ) {
				continue;
			}

			delete_post_meta( $target_post_id, (string) $key );

			foreach ( (array) $values as $value ) {
				add_post_meta( $target_post_id, (string) $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
	}

	/**
	 * Copy taxonomy terms from one post to another.
	 *
	 * @param int    $source_post_id Source post id.
	 * @param int    $target_post_id Target post id.
	 * @param string $post_type Post type.
	 * @return void
	 */
	protected function copy_post_terms( int $source_post_id, int $target_post_id, string $post_type ): void {
		$taxonomies = get_object_taxonomies( $post_type );

		foreach ( $taxonomies as $taxonomy ) {
			$term_ids = wp_get_object_terms( $source_post_id, $taxonomy, [ 'fields' => 'ids' ] );

			if ( is_wp_error( $term_ids ) ) {
				continue;
			}

			wp_set_object_terms( $target_post_id, array_map( 'absint', $term_ids ), $taxonomy, false );
		}
	}

	/**
	 * Determine which native Elementor kit runners should be used.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param array<string,mixed> $args Normalized import args.
	 * @return array<int,string>
	 */
	protected function get_elementor_kit_import_include( array $manifest, array $args = [] ): array {
		$include = [];

		if ( ! empty( $args['include_templates'] ) && ! empty( $manifest['templates'] ) && is_array( $manifest['templates'] ) ) {
			$include[] = 'templates';
		}

		if ( ! empty( $manifest['plugins'] ) && is_array( $manifest['plugins'] ) ) {
			$include[] = 'plugins';
		}

		if ( ! empty( $args['include_content'] ) && ( ! empty( $manifest['content'] ) || ! empty( $manifest['wp-content'] ) || ! empty( $manifest['taxonomies'] ) ) ) {
			$include[] = 'content';
		}

		if ( ! empty( $args['apply_site_settings'] ) && ( ! empty( $manifest['site-settings'] ) || ! empty( $manifest['settings'] ) ) ) {
			$include[] = 'settings';
		}

		if ( empty( $include ) && ! empty( $args['include_templates'] ) ) {
			$include[] = 'templates';
		}

		return array_values( array_unique( $include ) );
	}

	/**
	 * Get custom post types selected for native Elementor kit import.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @return array<int,string>
	 */
	protected function get_elementor_kit_custom_post_types( array $manifest ): array {
		if ( empty( $manifest['custom-post-type-title'] ) || ! is_array( $manifest['custom-post-type-title'] ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'sanitize_key', array_keys( $manifest['custom-post-type-title'] ) ) ) );
	}

	/**
	 * Collect old-to-new taxonomy term IDs from Elementor's import output.
	 *
	 * @param array<string,mixed> $raw_result Elementor import result.
	 * @return array<string,array<int,int>>
	 */
	protected function collect_elementor_kit_term_id_map( array $raw_result ): array {
		$map = [];

		if ( empty( $raw_result['taxonomies'] ) || ! is_array( $raw_result['taxonomies'] ) ) {
			return $map;
		}

		foreach ( $raw_result['taxonomies'] as $post_type_taxonomies ) {
			if ( ! is_array( $post_type_taxonomies ) ) {
				continue;
			}

			foreach ( $post_type_taxonomies as $taxonomy => $terms ) {
				if ( ! is_array( $terms ) ) {
					continue;
				}

				foreach ( $terms as $term ) {
					if ( ! is_array( $term ) || ! isset( $term['old_id'], $term['new_id'] ) ) {
						continue;
					}

					$map[ sanitize_key( (string) $taxonomy ) ][ absint( $term['old_id'] ) ] = absint( $term['new_id'] );
				}
			}
		}

		return $map;
	}

	/**
	 * Persist taxonomy mappings in the import session for validation and repair.
	 *
	 * @param ImportSession                    $session Import session.
	 * @param array<string,array<int,int>>     $term_id_map Term ID map by taxonomy.
	 * @return void
	 */
	protected function record_elementor_kit_term_id_map( ImportSession $session, array $term_id_map ): void {
		foreach ( $term_id_map as $taxonomy => $terms ) {
			if ( ! is_array( $terms ) ) {
				continue;
			}

			foreach ( $terms as $source_id => $target_id ) {
				$source_id = absint( $source_id );
				$target_id = absint( $target_id );

				if ( $source_id > 0 && $target_id > 0 ) {
					$session->map_id( 'term_source_id:' . sanitize_key( (string) $taxonomy ), (string) $source_id, $target_id );
				}
			}
		}
	}

	/**
	 * Store both legacy and post-type-specific source mappings.
	 *
	 * @param ImportSession $session Import session.
	 * @param string        $post_type Imported post type.
	 * @param string        $source_id Source post ID.
	 * @param int           $post_id Imported post ID.
	 * @return void
	 */
	protected function map_imported_post_id( ImportSession $session, string $post_type, string $source_id, int $post_id ): void {
		$post_type = sanitize_key( $post_type );
		$source_id = sanitize_text_field( $source_id );
		$post_id   = absint( $post_id );

		if ( '' === $source_id || $post_id <= 0 ) {
			return;
		}

		$session->map_id( 'post_source_id', $source_id, $post_id );

		if ( '' !== $post_type ) {
			$session->map_id( 'post_source_id:' . $post_type, $source_id, $post_id );
		}
	}

	/**
	 * Map Elementor's temporary imported post to its conflict-resolved target.
	 *
	 * @param ImportSession $session Import session.
	 * @param string        $post_type Imported post type.
	 * @param int           $native_post_id Elementor's imported post ID.
	 * @param int           $post_id Conflict-resolved post ID.
	 * @return void
	 */
	protected function map_native_imported_post_id( ImportSession $session, string $post_type, int $native_post_id, int $post_id ): void {
		$post_type      = sanitize_key( $post_type );
		$native_post_id = absint( $native_post_id );
		$post_id        = absint( $post_id );

		if ( '' === $post_type || $native_post_id <= 0 || $post_id <= 0 || $native_post_id === $post_id ) {
			return;
		}

		$session->map_id( 'post_import_id:' . $post_type, (string) $native_post_id, $post_id );
	}

	/**
	 * Resolve a source post ID without allowing cross-post-type collisions.
	 *
	 * @param ImportSession $session Import session.
	 * @param string        $post_type Source post type.
	 * @param string        $source_id Source post ID.
	 * @return int|null
	 */
	protected function get_mapped_post_id( ImportSession $session, string $post_type, string $source_id ): ?int {
		$post_type = sanitize_key( $post_type );

		if ( '' !== $post_type ) {
			$mapped_id = $session->get_mapped_id( 'post_source_id:' . $post_type, $source_id );

			if ( null !== $mapped_id ) {
				return $mapped_id;
			}
		}

		return $session->get_mapped_id( 'post_source_id', $source_id );
	}

	/**
	 * Remap Directorist listing directory type meta after taxonomy import.
	 *
	 * @param int                         $post_id Listing id.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @return void
	 */
	protected function remap_directorist_listing_directory_type( int $post_id, array $term_id_map ): void {
		$source_term_id = absint( get_post_meta( $post_id, '_directory_type', true ) );

		if ( $source_term_id <= 0 || empty( $term_id_map['atbdp_listing_types'][ $source_term_id ] ) ) {
			return;
		}

		update_post_meta( $post_id, '_directory_type', absint( $term_id_map['atbdp_listing_types'][ $source_term_id ] ) );
	}

	/**
	 * Restore Directorist directory builder data omitted by native Elementor kits.
	 *
	 * The native taxonomy runner imports directory terms but not their form-builder
	 * term metadata. Prefer the source site's public Directorist payload for legacy
	 * packages, and never overwrite an unrelated configured target directory.
	 *
	 * @param ImportSession                    $session Import session.
	 * @param array<string,mixed>              $manifest Elementor kit manifest.
	 * @param array<string,array<int,int>>     $term_id_map Imported taxonomy IDs.
	 * @return void
	 */
	protected function restore_imported_directory_builder_data( ImportSession $session, array $manifest, array $term_id_map ): void {
		$directory_map = isset( $term_id_map['atbdp_listing_types'] ) && is_array( $term_id_map['atbdp_listing_types'] )
			? $term_id_map['atbdp_listing_types']
			: [];
		$source_url    = esc_url_raw( (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );

		if ( empty( $directory_map ) || '' === $source_url ) {
			return;
		}

		$frontend_config    = $this->fetch_directorist_frontend_directory_config( $source_url );
		$frontend_source_id = absint( $frontend_config['directory_type'] ?? 0 );
		$frontend_term_data = isset( $frontend_config['directory_type_term_data'] ) && is_array( $frontend_config['directory_type_term_data'] )
			? $frontend_config['directory_type_term_data']
			: [];

		foreach ( $directory_map as $source_id => $target_id ) {
			$source_id = absint( $source_id );
			$target_id = absint( $target_id );

			if ( $source_id <= 0 || $target_id <= 0 ) {
				continue;
			}

			$current_submission = get_term_meta( $target_id, 'submission_form_fields', true );
			$current_search     = get_term_meta( $target_id, 'search_form_fields', true );
			$package_owner      = (string) get_term_meta( $target_id, '_directorist_import_package_id', true );
			$can_update         = $session->get_package_id() === $package_owner
				|| ( empty( $current_submission ) && empty( $current_search ) );

			if ( ! $can_update ) {
				continue;
			}

			$source_submission = [];
			$source_search     = [];

			if ( $frontend_source_id === $source_id ) {
				$source_submission = isset( $frontend_term_data['submission_form_fields'] ) && is_array( $frontend_term_data['submission_form_fields'] )
					? $frontend_term_data['submission_form_fields']
					: [];
				$source_search = isset( $frontend_term_data['search_form_fields'] ) && is_array( $frontend_term_data['search_form_fields'] )
					? $frontend_term_data['search_form_fields']
					: [];
			}

			if ( empty( $source_submission ) ) {
				$source_submission = $this->fetch_directorist_listing_form_config( $source_url, $source_id );
			}

			if ( ! empty( $source_submission ) ) {
				update_term_meta( $target_id, 'submission_form_fields', $source_submission );
			}

			if ( ! empty( $source_search ) ) {
				update_term_meta( $target_id, 'search_form_fields', $source_search );
			}

			if ( empty( $source_submission ) && empty( $source_search ) ) {
				continue;
			}

			update_term_meta( $target_id, '_directorist_import_package_id', $session->get_package_id() );
			update_term_meta( $target_id, '_directorist_import_source_id', (string) $source_id );
			$session->log(
				'info',
				__( 'Restored Directorist directory builder data.', 'directorist-elementor' ),
				[
					'source_id' => $source_id,
					'term_id'   => $target_id,
				]
			);
		}
	}

	/**
	 * Read the source directory data localized by Directorist on the frontend.
	 *
	 * @param string $source_url Source website URL.
	 * @return array<string,mixed>
	 */
	protected function fetch_directorist_frontend_directory_config( string $source_url ): array {
		$response = wp_safe_remote_get(
			$source_url,
			[
				'timeout'     => 20,
				'redirection' => 3,
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return [];
		}

		return $this->extract_localized_json_object(
			wp_remote_retrieve_body( $response ),
			'var directorist = '
		);
	}

	/**
	 * Extract a JSON object assigned in an inline script.
	 *
	 * WordPress appends source-map comments inside localized script tags, so the
	 * closing script tag cannot be used as the JSON boundary.
	 *
	 * @param string $body Page markup.
	 * @param string $marker JavaScript assignment prefix.
	 * @return array<string,mixed>
	 */
	protected function extract_localized_json_object( string $body, string $marker ): array {
		$start = strpos( $body, $marker );

		if ( false === $start ) {
			return [];
		}

		$start += strlen( $marker );
		$length = strlen( $body );

		while ( $start < $length && ctype_space( $body[ $start ] ) ) {
			++$start;
		}

		if ( $start >= $length || '{' !== $body[ $start ] ) {
			return [];
		}

		$depth     = 0;
		$in_string = false;
		$escaped   = false;

		for ( $index = $start; $index < $length; ++$index ) {
			$character = $body[ $index ];

			if ( $in_string ) {
				if ( $escaped ) {
					$escaped = false;
				} elseif ( '\\' === $character ) {
					$escaped = true;
				} elseif ( '"' === $character ) {
					$in_string = false;
				}

				continue;
			}

			if ( '"' === $character ) {
				$in_string = true;
			} elseif ( '{' === $character ) {
				++$depth;
			} elseif ( '}' === $character ) {
				--$depth;

				if ( 0 === $depth ) {
					$data = json_decode( substr( $body, $start, $index - $start + 1 ), true );

					return is_array( $data ) ? $data : [];
				}
			}
		}

		return [];
	}

	/**
	 * Fetch one source directory's submission form configuration.
	 *
	 * @param string $source_url Source website URL.
	 * @param int    $source_id Source directory term ID.
	 * @return array<string,mixed>
	 */
	protected function fetch_directorist_listing_form_config( string $source_url, int $source_id ): array {
		$endpoint = trailingslashit( $source_url ) . 'wp-json/directorist/v1/builder/listing-form/' . absint( $source_id );
		$response = wp_safe_remote_get(
			$endpoint,
			[
				'timeout'     => 20,
				'redirection' => 3,
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return [];
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $data ) && ! empty( $data['fields'] ) ? $data : [];
	}

	/**
	 * Remap directory-type term metadata on imported category/location terms.
	 *
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @return void
	 */
	protected function remap_directorist_term_directory_type_meta( array $term_id_map ): void {
		$directory_type_map = isset( $term_id_map['atbdp_listing_types'] ) && is_array( $term_id_map['atbdp_listing_types'] ) ? $term_id_map['atbdp_listing_types'] : [];

		if ( empty( $directory_type_map ) ) {
			return;
		}

		foreach ( [ 'at_biz_dir-category', 'at_biz_dir-location' ] as $taxonomy ) {
			if ( empty( $term_id_map[ $taxonomy ] ) || ! is_array( $term_id_map[ $taxonomy ] ) ) {
				continue;
			}

			foreach ( $term_id_map[ $taxonomy ] as $target_term_id ) {
				$target_term_id = absint( $target_term_id );

				if ( $target_term_id <= 0 ) {
					continue;
				}

				$directory_types = get_term_meta( $target_term_id, '_directory_type', true );
				$was_array       = is_array( $directory_types );
				$directory_types = $was_array ? $directory_types : [ $directory_types ];

				if ( empty( array_filter( $directory_types ) ) ) {
					update_term_meta( $target_term_id, '_directory_type', array_values( array_map( 'absint', $directory_type_map ) ) );
					continue;
				}

				$remapped        = [];

				foreach ( $directory_types as $directory_type ) {
					$directory_type_id = absint( $directory_type );

					if ( $directory_type_id > 0 && isset( $directory_type_map[ $directory_type_id ] ) ) {
						$remapped[] = absint( $directory_type_map[ $directory_type_id ] );
					} elseif ( $directory_type_id > 0 ) {
						$remapped[] = $directory_type_id;
					}
				}

				$remapped = array_merge( $remapped, array_values( array_map( 'absint', $directory_type_map ) ) );
				$remapped = array_values( array_unique( array_filter( $remapped ) ) );

				if ( empty( $remapped ) ) {
					continue;
				}

				update_term_meta( $target_term_id, '_directory_type', $was_array ? $remapped : (string) $remapped[0] );
			}
		}
	}

	/**
	 * Rebuild imported nav menu relationships from the Elementor kit WXR files.
	 *
	 * Elementor's native content runner can import custom menu parents and page
	 * menu children through different internal paths. The final menu must follow
	 * the source WXR exactly so Elementor nav-menu widgets can use one menu.
	 *
	 * @param ImportSession                    $session Import session.
	 * @param array<string,mixed>              $manifest Elementor kit manifest.
	 * @param string                           $package_file Zip package file.
	 * @param array<string,array<int,int>>     $term_id_map Term ID map by taxonomy.
	 * @param string                           $elementor_session_id Elementor native import session id.
	 * @return int Number of repaired menu items not already counted.
	 */
	protected function repair_imported_nav_menus( ImportSession $session, array $manifest, string $package_file, array &$term_id_map, string $elementor_session_id = '' ): int {
		$wxr = $this->read_elementor_kit_nav_menu_wxr( $package_file );

		if ( empty( $wxr['items'] ) || ! is_array( $wxr['items'] ) ) {
			return 0;
		}

		$items            = $wxr['items'];
		$terms_by_slug    = isset( $wxr['terms_by_slug'] ) && is_array( $wxr['terms_by_slug'] ) ? $wxr['terms_by_slug'] : [];
		$source_site_url  = (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' );
		$source_to_target = [];
		$target_menu_ids  = [];
		$recorded_items   = 0;
		$created_menu_ids = array_map( 'absint', (array) ( $session->get_created()['nav_menu_item'] ?? [] ) );
		$updated_menu_ids = array_map( 'absint', (array) ( $session->get_updated()['nav_menu_item'] ?? [] ) );

		foreach ( $items as $source_id => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$target_menu_id = $this->resolve_imported_nav_menu_term_id( $item, $terms_by_slug, $term_id_map );
			$post_id        = $this->resolve_imported_nav_menu_item_post_id( $session, $manifest, $item, $elementor_session_id );

			if ( $target_menu_id <= 0 || $post_id <= 0 ) {
				continue;
			}

			$this->record_repaired_nav_menu_mapping( $session, $item, $terms_by_slug, $term_id_map, $target_menu_id );
			$source_to_target[ absint( $source_id ) ] = $post_id;
			$target_menu_ids[ $target_menu_id ]       = $target_menu_id;
		}

		if ( empty( $source_to_target ) ) {
			return 0;
		}

		foreach ( $items as $source_id => $item ) {
			$source_id = absint( $source_id );
			$post_id   = absint( $source_to_target[ $source_id ] ?? 0 );

			if ( $post_id <= 0 || ! is_array( $item ) ) {
				continue;
			}

			$target_menu_id = $this->resolve_imported_nav_menu_term_id( $item, $terms_by_slug, $term_id_map );
			$meta           = isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : [];
			$parent_source  = absint( $meta['_menu_item_menu_item_parent'] ?? 0 );
			$parent_target  = $parent_source > 0 ? absint( $source_to_target[ $parent_source ] ?? 0 ) : 0;
			$object_id      = $this->resolve_imported_nav_menu_item_object_id( $session, $post_id, $meta );
			$source_uid     = $this->get_directorist_manifest_source_uid( $manifest, 'nav_menu_item', (string) $source_id );

			if ( '' === $source_uid ) {
				$source_uid = $session->get_package_id() . ':nav_menu_item:' . $source_id;
			}

			if ( ! in_array( $post_id, $created_menu_ids, true ) && ! in_array( $post_id, $updated_menu_ids, true ) ) {
				$was_imported = $session->get_package_id() === (string) get_post_meta( $post_id, '_directorist_import_package_id', true );

				if ( $was_imported ) {
					$session->record_updated( 'nav_menu_item', $post_id );
					$updated_menu_ids[] = $post_id;
				} else {
					$session->record_created( 'nav_menu_item', $post_id );
					$created_menu_ids[] = $post_id;
				}

				$recorded_items++;
			}

			wp_update_post(
				[
					'ID'         => $post_id,
					'menu_order' => absint( $item['menu_order'] ?? 0 ),
				]
			);

			update_post_meta( $post_id, '_menu_item_menu_item_parent', (string) $parent_target );
			update_post_meta( $post_id, '_menu_item_object_id', (string) $object_id );
			update_post_meta( $post_id, '_directorist_import_source_uid', $source_uid );
			update_post_meta( $post_id, '_directorist_import_package_id', $session->get_package_id() );
			update_post_meta( $post_id, '_directorist_import_package_version', $session->get_package_version() );
			update_post_meta( $post_id, '_directorist_import_last_imported_at', current_time( 'mysql' ) );
			$this->map_imported_post_id( $session, 'nav_menu_item', (string) $source_id, $post_id );
			$session->map_id( 'post_uid', $source_uid, $post_id );

			if ( isset( $meta['_menu_item_url'] ) ) {
				update_post_meta( $post_id, '_menu_item_url', esc_url_raw( $this->replace_source_site_url( (string) $meta['_menu_item_url'], $source_site_url ) ) );
			}

			if ( $target_menu_id > 0 ) {
				wp_set_object_terms( $post_id, [ $target_menu_id ], 'nav_menu', false );
			}
		}

		$this->delete_unselected_imported_nav_menu_items( array_values( $source_to_target ), $elementor_session_id );
		$this->delete_empty_duplicate_nav_menus( array_values( $target_menu_ids ) );

		return $recorded_items;
	}

	/**
	 * Preserve source and temporary menu aliases before duplicate cleanup.
	 *
	 * @param ImportSession                         $session Import session.
	 * @param array<string,mixed>                   $item Source menu item.
	 * @param array<string,array<string,mixed>>     $terms_by_slug Source terms by slug.
	 * @param array<string,array<int,int>>          $term_id_map Term ID map by taxonomy.
	 * @param int                                   $target_menu_id Final menu term ID.
	 * @return void
	 */
	protected function record_repaired_nav_menu_mapping( ImportSession $session, array $item, array $terms_by_slug, array &$term_id_map, int $target_menu_id ): void {
		$target_menu_id = absint( $target_menu_id );

		if ( $target_menu_id <= 0 ) {
			return;
		}

		$aliases     = [];
		$target_term = get_term( $target_menu_id, 'nav_menu' );

		if ( $target_term instanceof \WP_Term ) {
			$aliases[] = $target_term->slug;
		}

		foreach ( (array) ( $item['menu_slugs'] ?? [] ) as $source_slug ) {
			$source_slug    = sanitize_title( (string) $source_slug );
			$source_term_id = absint( $terms_by_slug[ $source_slug ]['term_id'] ?? 0 );
			$native_term_id = absint( $term_id_map['nav_menu'][ $source_term_id ] ?? 0 );
			$native_term    = $native_term_id > 0 ? get_term( $native_term_id, 'nav_menu' ) : null;

			if ( '' !== $source_slug ) {
				$aliases[] = $source_slug;
			}

			if ( $native_term instanceof \WP_Term ) {
				$aliases[] = $native_term->slug;
			}

			if ( $source_term_id > 0 ) {
				$term_id_map['nav_menu'][ $source_term_id ] = $target_menu_id;
				$session->map_id( 'term_source_id:nav_menu', (string) $source_term_id, $target_menu_id );
			}
		}

		foreach ( array_unique( array_filter( array_map( 'sanitize_title', $aliases ) ) ) as $alias ) {
			$session->map_id( 'nav_menu_source_slug', $alias, $target_menu_id );
		}
	}

	/**
	 * Read nav menu item WXR files bundled in an Elementor kit package.
	 *
	 * @param string $package_file Zip package file.
	 * @return array{items:array<int,array<string,mixed>>,terms_by_slug:array<string,array<string,mixed>>}
	 */
	protected function read_elementor_kit_nav_menu_wxr( string $package_file ): array {
		$result = [
			'items'         => [],
			'terms_by_slug' => [],
		];

		if ( ! class_exists( ZipArchive::class ) || ! function_exists( 'simplexml_load_string' ) ) {
			return $result;
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $package_file ) ) {
			return $result;
		}

		for ( $index = 0; $index < $zip->numFiles; $index++ ) {
			$name = (string) $zip->getNameIndex( $index );

			if ( ! preg_match( '#^wp-content/nav_menu_item/.+\.xml$#', $name ) ) {
				continue;
			}

			$xml = $zip->getFromIndex( $index );

			if ( ! is_string( $xml ) || '' === $xml ) {
				continue;
			}

			$parsed = $this->parse_nav_menu_wxr_xml( $xml );
			$result['items'] = array_replace( $result['items'], $parsed['items'] );
			$result['terms_by_slug'] = array_replace( $result['terms_by_slug'], $parsed['terms_by_slug'] );
		}

		$zip->close();

		return $result;
	}

	/**
	 * Parse a WordPress WXR nav menu export.
	 *
	 * @param string $xml WXR XML.
	 * @return array{items:array<int,array<string,mixed>>,terms_by_slug:array<string,array<string,mixed>>}
	 */
	protected function parse_nav_menu_wxr_xml( string $xml ): array {
		$result = [
			'items'         => [],
			'terms_by_slug' => [],
		];

		$previous = libxml_use_internal_errors( true );
		$document = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $document instanceof \SimpleXMLElement || empty( $document->channel ) ) {
			return $result;
		}

		$wp_namespace = 'http://wordpress.org/export/1.2/';
		$channel      = $document->channel;

		foreach ( $channel->children( $wp_namespace )->term as $term ) {
			$term_data = $term->children( $wp_namespace );
			$taxonomy  = sanitize_key( (string) $term_data->term_taxonomy );
			$slug      = sanitize_title( (string) $term_data->term_slug );

			if ( 'nav_menu' !== $taxonomy || '' === $slug ) {
				continue;
			}

			$result['terms_by_slug'][ $slug ] = [
				'term_id' => absint( (string) $term_data->term_id ),
				'name'    => sanitize_text_field( (string) $term_data->term_name ),
				'slug'    => $slug,
			];
		}

		foreach ( $channel->item as $item ) {
			$wp_item = $item->children( $wp_namespace );

			if ( 'nav_menu_item' !== sanitize_key( (string) $wp_item->post_type ) ) {
				continue;
			}

			$source_id = absint( (string) $wp_item->post_id );

			if ( $source_id <= 0 ) {
				continue;
			}

			$meta = [];

			foreach ( $wp_item->postmeta as $postmeta ) {
				$key = sanitize_key( (string) $postmeta->meta_key );

				if ( '' === $key ) {
					continue;
				}

				$meta[ $key ] = (string) $postmeta->meta_value;
			}

			$menu_slugs = [];

			foreach ( $item->category as $category ) {
				$attributes = $category->attributes();
				$domain     = sanitize_key( (string) ( $attributes['domain'] ?? '' ) );
				$slug       = sanitize_title( (string) ( $attributes['nicename'] ?? '' ) );

				if ( 'nav_menu' === $domain && '' !== $slug ) {
					$menu_slugs[] = $slug;
				}
			}

			$result['items'][ $source_id ] = [
				'source_id'  => $source_id,
				'title'      => sanitize_text_field( (string) $item->title ),
				'menu_order' => absint( (string) $wp_item->menu_order ),
				'menu_slugs' => array_values( array_unique( $menu_slugs ) ),
				'meta'       => $meta,
			];
		}

		return $result;
	}

	/**
	 * Resolve the imported nav menu term for a source WXR menu item.
	 *
	 * @param array<string,mixed>          $item Source menu item.
	 * @param array<string,array<string,mixed>> $terms_by_slug Source terms by slug.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @return int
	 */
	protected function resolve_imported_nav_menu_term_id( array $item, array $terms_by_slug, array $term_id_map ): int {
		$menu_slugs = isset( $item['menu_slugs'] ) && is_array( $item['menu_slugs'] ) ? $item['menu_slugs'] : [];
		$nav_map    = isset( $term_id_map['nav_menu'] ) && is_array( $term_id_map['nav_menu'] ) ? $term_id_map['nav_menu'] : [];

		foreach ( $menu_slugs as $menu_slug ) {
			$menu_slug      = sanitize_title( (string) $menu_slug );
			$source_term_id = absint( $terms_by_slug[ $menu_slug ]['term_id'] ?? 0 );
			$term           = get_term_by( 'slug', $menu_slug, 'nav_menu' );

			if ( $term instanceof \WP_Term ) {
				return absint( $term->term_id );
			}

			if ( $source_term_id > 0 && ! empty( $nav_map[ $source_term_id ] ) ) {
				return absint( $nav_map[ $source_term_id ] );
			}
		}

		return 0;
	}

	/**
	 * Resolve an imported nav menu item post ID for a source WXR item.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param array<string,mixed> $item Source menu item.
	 * @param string              $elementor_session_id Elementor native import session id.
	 * @return int
	 */
	protected function resolve_imported_nav_menu_item_post_id( ImportSession $session, array $manifest, array $item, string $elementor_session_id = '' ): int {
		$source_id  = absint( $item['source_id'] ?? 0 );
		$source_uid = $this->get_directorist_manifest_source_uid( $manifest, 'nav_menu_item', (string) $source_id );

		if ( '' !== $source_uid ) {
			$post_id = $this->find_existing_imported_post_id( $source_uid );

			if ( $post_id > 0 && 'nav_menu_item' === get_post_type( $post_id ) ) {
				return $post_id;
			}
		}

		$mapped_id = $session->get_mapped_id( 'post_source_id', (string) $source_id );

		if ( $mapped_id && 'nav_menu_item' === get_post_type( $mapped_id ) ) {
			return absint( $mapped_id );
		}

		$meta      = isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : [];
		$type      = sanitize_key( (string) ( $meta['_menu_item_type'] ?? '' ) );
		$object    = sanitize_key( (string) ( $meta['_menu_item_object'] ?? '' ) );
		$object_id = $this->resolve_imported_nav_menu_source_object_id( $session, $meta );

		$meta_query = [
			'relation' => 'AND',
			[
				'key'   => '_menu_item_type',
				'value' => $type,
			],
			[
				'key'   => '_menu_item_object',
				'value' => $object,
			],
			[
				'key'   => '_menu_item_object_id',
				'value' => (string) $object_id,
			],
		];

		if ( '' !== $elementor_session_id ) {
			$meta_query[] = [
				'key'   => '_elementor_import_session_id',
				'value' => $elementor_session_id,
			];
		}

		$candidates = get_posts(
			[
				'post_type'      => 'nav_menu_item',
				'post_status'    => 'any',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'meta_query'     => $meta_query,
			]
		);

		$source_order = absint( $item['menu_order'] ?? 0 );

		foreach ( $candidates as $candidate_id ) {
			$post = get_post( absint( $candidate_id ) );

			if ( $post instanceof \WP_Post && absint( $post->menu_order ) === $source_order ) {
				return absint( $candidate_id );
			}
		}

		return ! empty( $candidates[0] ) ? absint( $candidates[0] ) : 0;
	}

	/**
	 * Resolve the local object ID a menu item should point to.
	 *
	 * @param ImportSession       $session Import session.
	 * @param int                 $post_id Imported nav menu item ID.
	 * @param array<string,mixed> $meta Source item meta.
	 * @return int
	 */
	protected function resolve_imported_nav_menu_item_object_id( ImportSession $session, int $post_id, array $meta ): int {
		$type             = sanitize_key( (string) ( $meta['_menu_item_type'] ?? '' ) );
		$source_object_id = absint( $meta['_menu_item_object_id'] ?? 0 );

		if ( 'custom' === $type ) {
			return $post_id;
		}

		return $this->resolve_imported_nav_menu_source_object_id( $session, $meta );
	}

	/**
	 * Resolve the local target object for post-type menu items.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $meta Source item meta.
	 * @return int
	 */
	protected function resolve_imported_nav_menu_source_object_id( ImportSession $session, array $meta ): int {
		$source_object_id = absint( $meta['_menu_item_object_id'] ?? 0 );

		if ( $source_object_id <= 0 ) {
			return 0;
		}

		$mapped = $session->get_mapped_id( 'post_source_id', (string) $source_object_id );

		return $mapped ? absint( $mapped ) : $source_object_id;
	}

	/**
	 * Delete extra native-import nav menu item copies from the same Elementor run.
	 *
	 * @param array<int,int> $selected_ids Menu item IDs selected by the WXR repair.
	 * @param string         $elementor_session_id Elementor native import session id.
	 * @return void
	 */
	protected function delete_unselected_imported_nav_menu_items( array $selected_ids, string $elementor_session_id ): void {
		if ( '' === $elementor_session_id ) {
			return;
		}

		$selected_ids = array_values( array_unique( array_filter( array_map( 'absint', $selected_ids ) ) ) );
		$items        = get_posts(
			[
				'post_type'      => 'nav_menu_item',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_elementor_import_session_id',
				'meta_value'     => $elementor_session_id,
			]
		);

		foreach ( $items as $post_id ) {
			$post_id = absint( $post_id );

			if ( $post_id > 0 && ! in_array( $post_id, $selected_ids, true ) ) {
				wp_delete_post( $post_id, true );
			}
		}
	}

	/**
	 * Remove empty duplicate nav menu terms created during native kit import.
	 *
	 * @param array<int,int> $target_menu_ids Menu term IDs that should remain.
	 * @return void
	 */
	protected function delete_empty_duplicate_nav_menus( array $target_menu_ids ): void {
		$target_menu_ids = array_values( array_unique( array_filter( array_map( 'absint', $target_menu_ids ) ) ) );

		if ( empty( $target_menu_ids ) ) {
			return;
		}

		$all_menus = wp_get_nav_menus( [ 'hide_empty' => false ] );

		foreach ( $target_menu_ids as $target_menu_id ) {
			$target = wp_get_nav_menu_object( $target_menu_id );

			if ( ! $target instanceof \WP_Term ) {
				continue;
			}

			foreach ( $all_menus as $menu ) {
				if ( ! $menu instanceof \WP_Term || absint( $menu->term_id ) === $target_menu_id ) {
					continue;
				}

				$items = wp_get_nav_menu_items( $menu->term_id );

				if ( ! empty( $items ) ) {
					continue;
				}

				if ( 0 === strpos( $menu->slug, $target->slug ) || 0 === strpos( $menu->name, $target->name ) ) {
					wp_delete_nav_menu( $menu->term_id );
				}
			}
		}
	}

	/**
	 * Get the source UID recorded in the Directorist manifest document map.
	 *
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param string              $post_type Source post type.
	 * @param string              $source_id Source post ID.
	 * @return string
	 */
	protected function get_directorist_manifest_source_uid( array $manifest, string $post_type, string $source_id ): string {
		$documents = isset( $manifest['directorist']['documents'] ) && is_array( $manifest['directorist']['documents'] ) ? $manifest['directorist']['documents'] : [];
		$key       = sanitize_key( $post_type ) . ':' . sanitize_text_field( $source_id );

		return isset( $documents[ $key ]['source_uid'] ) ? sanitize_text_field( (string) $documents[ $key ]['source_uid'] ) : '';
	}

	/**
	 * Replace the source site URL in one imported value.
	 *
	 * @param string $value Source value.
	 * @param string $source_site_url Source site URL.
	 * @return string
	 */
	protected function replace_source_site_url( string $value, string $source_site_url ): string {
		$source_site_url = untrailingslashit( $source_site_url );
		$target_site_url = untrailingslashit( home_url( '/' ) );

		if ( '' === $value || '' === $source_site_url || '' === $target_site_url || $source_site_url === $target_site_url ) {
			return $value;
		}

		return strtr(
			$value,
			[
				$source_site_url . '/' => $target_site_url . '/',
				$source_site_url       => $target_site_url,
			]
		);
	}

	/**
	 * Remap source object IDs inside Elementor theme-builder conditions.
	 *
	 * @param array<int,mixed> $conditions Elementor conditions.
	 * @param ImportSession    $session Import session.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @return array<int,string>
	 */
	protected function remap_elementor_template_conditions( array $conditions, ImportSession $session, array $term_id_map = [] ): array {
		$remapped = [];

		foreach ( $conditions as $condition ) {
			$condition = sanitize_text_field( (string) $condition );
			$parts     = explode( '/', $condition );

			if ( count( $parts ) >= 4 && is_numeric( end( $parts ) ) ) {
				$source_id = (string) absint( end( $parts ) );
				$target_id = null;

				if ( 'directorist_listing' === (string) ( $parts[1] ?? '' ) && 'directorist_listing_directory' === (string) ( $parts[2] ?? '' ) ) {
					$target_id = $term_id_map['atbdp_listing_types'][ absint( $source_id ) ] ?? null;
				} elseif ( 'singular' === (string) ( $parts[1] ?? '' ) ) {
					$target_id = $this->get_mapped_post_id( $session, (string) ( $parts[2] ?? '' ), $source_id );
				}

				if ( $target_id ) {
					$parts[ count( $parts ) - 1 ] = (string) absint( $target_id );
					$condition = implode( '/', $parts );
				}
			}

			$remapped[] = $condition;
		}

		return array_values( array_unique( $remapped ) );
	}

	/**
	 * Remap imported Elementor documents after every source mapping is available.
	 *
	 * @param ImportSession                    $session Import session.
	 * @param array<string,mixed>              $manifest Elementor kit manifest.
	 * @param array<string,array<int,int>>     $term_id_map Term ID map by taxonomy.
	 * @param bool                             $activate_templates Whether to restore template conditions.
	 * @return array<int,string>
	 */
	protected function finalize_imported_elementor_documents( ImportSession $session, array $manifest, array $term_id_map, bool $activate_templates ): array {
		$errors        = [];
		$template_meta = isset( $manifest['directorist']['templates'] ) && is_array( $manifest['directorist']['templates'] ) ? $manifest['directorist']['templates'] : [];
		$document_meta = isset( $manifest['directorist']['documents'] ) && is_array( $manifest['directorist']['documents'] ) ? $manifest['directorist']['documents'] : [];
		$templates     = isset( $manifest['templates'] ) && is_array( $manifest['templates'] ) ? $manifest['templates'] : [];
		$source_url    = (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' );
		$post_ids      = get_posts(
			[
				'post_type'      => [ 'page', 'post', 'elementor_library' ],
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_directorist_import_package_id',
				'meta_value'     => $session->get_package_id(),
			]
		);

		foreach ( $post_ids as $post_id ) {
			$post_id        = absint( $post_id );
			$post_type      = sanitize_key( (string) get_post_type( $post_id ) );
			$source_id      = $this->get_imported_source_post_id( $session, $post_type, $post_id );
			$source_payload = $this->is_source_elementor_payload( $session, $post_type, $post_id );

			if ( $post_id <= 0 || '' === $post_type ) {
				continue;
			}

			if ( 'elementor_library' === $post_type && '' !== $source_id ) {
				$meta = $this->resolve_directorist_document_meta( $document_meta, $template_meta, $post_type, $source_id );

				if ( $activate_templates && ! empty( $meta['conditions'] ) && is_array( $meta['conditions'] ) ) {
					update_post_meta( $post_id, '_elementor_conditions', $this->remap_elementor_template_conditions( $meta['conditions'], $session, $term_id_map ) );
				} else {
					delete_post_meta( $post_id, '_elementor_conditions' );
				}

				$template      = isset( $templates[ $source_id ] ) && is_array( $templates[ $source_id ] ) ? $templates[ $source_id ] : [];
				$template_type = sanitize_key( (string) ( $template['doc_type'] ?? get_post_meta( $post_id, '_elementor_template_type', true ) ) );
				$template_type = $this->remap_elementor_document_type( $template_type, $term_id_map );

				if ( '' !== $template_type ) {
					update_post_meta( $post_id, '_elementor_template_type', $template_type );
				}
			}

			$raw_data = (string) get_post_meta( $post_id, '_elementor_data', true );
			$data     = json_decode( $raw_data, true );

			if ( '' !== trim( $raw_data ) && ! is_array( $data ) ) {
				$errors[] = sprintf(
					/* translators: 1: imported post ID, 2: JSON error message. */
					__( 'Imported Elementor post %1$d contains invalid element data: %2$s.', 'directorist-elementor' ),
					$post_id,
					json_last_error_msg()
				);
			}

			if ( is_array( $data ) ) {
				$remapped_data = $this->remap_imported_elementor_value( $data, $term_id_map, $source_url, '', $session, $source_payload );

				if ( $remapped_data !== $data ) {
					update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $remapped_data ) ) );
				}

				$errors = array_merge( $errors, $this->validate_elementor_template_references( $post_id, $remapped_data ) );
			}

			$page_settings = get_post_meta( $post_id, '_elementor_page_settings', true );

			if ( is_array( $page_settings ) ) {
				$remapped_settings = $this->remap_imported_elementor_value( $page_settings, $term_id_map, $source_url, '', $session, $source_payload );

				if ( $remapped_settings !== $page_settings ) {
					update_post_meta( $post_id, '_elementor_page_settings', $remapped_settings );
				}
			}

			if ( 'elementor_library' === $post_type ) {
				$error = $this->validate_elementor_document_type( $post_id );

				if ( '' !== $error ) {
					$errors[] = $error;
				}
			}

			$this->clear_elementor_cache_for_post( $post_id );
		}

		return array_values( array_unique( $errors ) );
	}

	/**
	 * Rebuild Elementor Pro's condition index after imported conditions change.
	 *
	 * @return void
	 */
	protected function refresh_elementor_theme_builder_conditions_cache(): void {
		$module_class = '\ElementorPro\Modules\ThemeBuilder\Module';

		if ( ! class_exists( $module_class ) || ! method_exists( $module_class, 'instance' ) ) {
			return;
		}

		$module = $module_class::instance();

		if ( ! is_object( $module ) || ! method_exists( $module, 'get_conditions_manager' ) ) {
			return;
		}

		$conditions_manager = $module->get_conditions_manager();

		if ( ! is_object( $conditions_manager ) ) {
			return;
		}

		if ( method_exists( $conditions_manager, 'get_cache' ) ) {
			$cache = $conditions_manager->get_cache();

			if ( is_object( $cache ) && method_exists( $cache, 'regenerate' ) ) {
				$cache->regenerate();
			}
		}

		if ( method_exists( $conditions_manager, 'clear_location_cache' ) ) {
			$conditions_manager->clear_location_cache();
		}
	}

	/**
	 * Refresh imported directory documents once Elementor has booted again.
	 *
	 * @return void
	 */
	public function maybe_refresh_deferred_theme_builder_state(): void {
		if ( ! get_option( self::DEFERRED_THEME_BUILDER_REFRESH_OPTION ) ) {
			return;
		}

		if ( ! class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			return;
		}

		\DirectoristElementor\ElementorV4\ThemeBuilder\ThemeBuilderSupport::get_instance()->refresh_directory_single_documents();
		$this->refresh_elementor_theme_builder_conditions_cache();
		delete_option( self::DEFERRED_THEME_BUILDER_REFRESH_OPTION );
	}

	/**
	 * Determine whether an imported document contains IDs copied directly from
	 * the source package instead of IDs already rewritten by Elementor.
	 *
	 * @param ImportSession $session Import session.
	 * @param string        $post_type Imported post type.
	 * @param int           $post_id Imported post ID.
	 * @return bool
	 */
	protected function is_source_elementor_payload( ImportSession $session, string $post_type, int $post_id ): bool {
		if ( 'elementor_library' !== $post_type ) {
			return true;
		}

		$id_map       = $session->get_id_map();
		$fallback_map = $id_map['fallback_template_source_id'] ?? [];
		$fallback_ids = array_map( 'absint', $fallback_map );

		return in_array( $post_id, $fallback_ids, true );
	}

	/**
	 * Find the source ID that maps to one imported post.
	 *
	 * @param ImportSession $session Import session.
	 * @param string        $post_type Imported post type.
	 * @param int           $post_id Imported post ID.
	 * @return string
	 */
	protected function get_imported_source_post_id( ImportSession $session, string $post_type, int $post_id ): string {
		$map = $session->get_id_map();
		$map = $map[ 'post_source_id:' . sanitize_key( $post_type ) ] ?? [];

		foreach ( $map as $source_id => $target_id ) {
			if ( absint( $target_id ) === $post_id ) {
				return sanitize_text_field( (string) $source_id );
			}
		}

		return '';
	}

	/**
	 * Remap a directory-scoped Elementor document type.
	 *
	 * @param string                          $document_type Elementor document type.
	 * @param array<string,array<int,int>>    $term_id_map Term ID map by taxonomy.
	 * @return string
	 */
	protected function remap_elementor_document_type( string $document_type, array $term_id_map ): string {
		$prefix = 'directorist-single-listing-directory-';

		if ( 0 !== strpos( $document_type, $prefix ) ) {
			return $document_type;
		}

		$source_id = absint( substr( $document_type, strlen( $prefix ) ) );
		$target_id = absint( $term_id_map['atbdp_listing_types'][ $source_id ] ?? 0 );

		return $target_id > 0 ? $prefix . $target_id : $document_type;
	}

	/**
	 * Validate a custom Elementor document type after remapping.
	 *
	 * @param int $post_id Elementor template post ID.
	 * @return string
	 */
	protected function validate_elementor_document_type( int $post_id ): string {
		$document_type = sanitize_key( (string) get_post_meta( $post_id, '_elementor_template_type', true ) );

		if ( 0 !== strpos( $document_type, 'directorist-single-listing-directory-' ) ) {
			return '';
		}

		$directory_type_id = absint( substr( $document_type, strlen( 'directorist-single-listing-directory-' ) ) );

		if ( $directory_type_id > 0 && term_exists( $directory_type_id, 'atbdp_listing_types' ) ) {
			return '';
		}

		return sprintf(
			/* translators: 1: Elementor template ID, 2: document type. */
			__( 'Imported Elementor template %1$d has an unavailable document type: %2$s.', 'directorist-elementor' ),
			$post_id,
			$document_type
		);
	}

	/**
	 * Validate cross-template IDs after the second-pass remap.
	 *
	 * @param int   $post_id Imported post ID.
	 * @param mixed $value Elementor data.
	 * @param string $path Current data path.
	 * @return array<int,string>
	 */
	protected function validate_elementor_template_references( int $post_id, $value, string $path = '' ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$errors = [];

		foreach ( $value as $key => $child ) {
			$child_path = $path . '/' . (string) $key;

			if ( $this->is_elementor_template_reference_key( (string) $key ) && is_numeric( $child ) && absint( $child ) > 0 ) {
				$target_id = absint( $child );

				if ( 'elementor_library' !== get_post_type( $target_id ) ) {
					$errors[] = sprintf(
						/* translators: 1: imported post ID, 2: data path, 3: referenced post ID. */
						__( 'Imported Elementor post %1$d has an invalid template reference at %2$s: %3$d.', 'directorist-elementor' ),
						$post_id,
						$child_path,
						$target_id
					);
				}
			}

			if ( is_array( $child ) ) {
				$errors = array_merge( $errors, $this->validate_elementor_template_references( $post_id, $child, $child_path ) );
			} elseif ( $this->is_elementor_scoped_storage_key( (string) $key ) && is_string( $child ) ) {
				$decoded = json_decode( $child, true );

				if ( is_array( $decoded ) ) {
					$errors = array_merge( $errors, $this->validate_elementor_template_references( $post_id, $decoded, $child_path ) );
				}
			}
		}

		return $errors;
	}

	/**
	 * Rewrite static Elementor URLs for imported listing permalink structures.
	 *
	 * @param ImportSession $session Import session.
	 * @return void
	 */
	protected function remap_imported_listing_permalink_strings( ImportSession $session ): void {
		$url_map = [];
		$listings = get_posts(
			[
				'post_type'      => 'at_biz_dir',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'meta_key'       => '_directorist_import_package_id',
				'meta_value'     => $session->get_package_id(),
			]
		);

		foreach ( $listings as $listing ) {
			if ( ! $listing instanceof \WP_Post || '' === $listing->post_name ) {
				continue;
			}

			$actual_permalink = get_permalink( $listing );

			if ( ! is_string( $actual_permalink ) || '' === $actual_permalink ) {
				continue;
			}

			$flat_permalink = home_url( '/directory/' . $listing->post_name . '/' );

			if ( $flat_permalink !== $actual_permalink ) {
				$url_map[ $flat_permalink ] = $actual_permalink;
				$url_map[ untrailingslashit( $flat_permalink ) ] = untrailingslashit( $actual_permalink );
			}
		}

		if ( empty( $url_map ) ) {
			return;
		}

		$elementor_posts = get_posts(
			[
				'post_type'      => [ 'page', 'post', 'elementor_library' ],
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_directorist_import_package_id',
				'meta_value'     => $session->get_package_id(),
			]
		);

		foreach ( $elementor_posts as $post_id ) {
			$post_id = absint( $post_id );
			$data    = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );

			if ( ! is_array( $data ) ) {
				continue;
			}

			$rewritten = $this->replace_imported_elementor_urls( $data, $url_map );

			if ( $rewritten === $data ) {
				continue;
			}

			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $rewritten ) ) );
			$this->clear_elementor_cache_for_post( $post_id );
		}
	}

	/**
	 * Rewrite source-site URLs in imported WordPress menu items and post content.
	 *
	 * @param ImportSession       $session Import session.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @return void
	 */
	protected function remap_imported_source_site_urls( ImportSession $session, array $manifest ): void {
		$source_site_url = untrailingslashit( (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );
		$target_site_url = untrailingslashit( home_url( '/' ) );
		$url_map         = [];

		if ( '' !== $source_site_url && '' !== $target_site_url && $source_site_url !== $target_site_url ) {
			$url_map = [
				$source_site_url . '/' => $target_site_url . '/',
				$source_site_url       => $target_site_url,
			];
		}

		$posts = get_posts(
			[
				'post_type'      => [ 'page', 'post', 'nav_menu_item', 'elementor_library' ],
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_directorist_import_package_id',
				'meta_value'     => $session->get_package_id(),
			]
		);

		foreach ( $posts as $post_id ) {
			$post_id = absint( $post_id );

			if ( $post_id <= 0 ) {
				continue;
			}

			if ( ! empty( $url_map ) && 'nav_menu_item' === get_post_type( $post_id ) ) {
				$menu_url = (string) get_post_meta( $post_id, '_menu_item_url', true );
				$new_url  = strtr( $menu_url, $url_map );

				if ( $new_url !== $menu_url ) {
					update_post_meta( $post_id, '_menu_item_url', esc_url_raw( $new_url ) );
				}
			}

			$post = get_post( $post_id );

			if ( $post instanceof \WP_Post && '' !== $post->post_content ) {
				$new_content = ! empty( $url_map ) ? strtr( $post->post_content, $url_map ) : $post->post_content;
				$new_content = $this->remap_formgent_shortcode_ids( $new_content, $session );

				if ( $new_content !== $post->post_content ) {
					wp_update_post(
						[
							'ID'           => $post_id,
							'post_content' => $new_content,
						]
					);
				}
			}
		}
	}

	/**
	 * Rewrite Elementor CSS selectors that reference source menu item post IDs.
	 *
	 * @param ImportSession $session Import session.
	 * @return void
	 */
	protected function remap_imported_menu_item_css_selectors( ImportSession $session ): void {
		$url_map = [];
		$items   = get_posts(
			[
				'post_type'      => 'nav_menu_item',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_directorist_import_package_id',
				'meta_value'     => $session->get_package_id(),
			]
		);

		foreach ( $items as $post_id ) {
			$post_id    = absint( $post_id );
			$source_uid = (string) get_post_meta( $post_id, '_directorist_import_source_uid', true );

			if ( $post_id <= 0 || ! preg_match( '/:nav_menu_item:(\d+)$/', $source_uid, $matches ) ) {
				continue;
			}

			$url_map[ 'menu-item-' . absint( $matches[1] ) ] = 'menu-item-' . $post_id;
		}

		if ( empty( $url_map ) ) {
			return;
		}

		$elementor_posts = get_posts(
			[
				'post_type'      => [ 'page', 'post', 'elementor_library' ],
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_directorist_import_package_id',
				'meta_value'     => $session->get_package_id(),
			]
		);

		foreach ( $elementor_posts as $post_id ) {
			$post_id = absint( $post_id );
			$data    = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );

			if ( ! is_array( $data ) ) {
				continue;
			}

			$rewritten = $this->replace_imported_elementor_urls( $data, $url_map );

			if ( $rewritten === $data ) {
				continue;
			}

			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $rewritten ) ) );
			$this->clear_elementor_cache_for_post( $post_id );
		}
	}

	/**
	 * Replace URL strings inside Elementor data.
	 *
	 * @param mixed                $value Elementor value.
	 * @param array<string,string> $url_map URL map.
	 * @return mixed
	 */
	protected function replace_imported_elementor_urls( $value, array $url_map ) {
		if ( is_string( $value ) ) {
			return strtr( $value, $url_map );
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $child ) {
			$value[ $key ] = $this->replace_imported_elementor_urls( $child, $url_map );
		}

		return $value;
	}

	/**
	 * Collect imported posts from Elementor's runner output and session metadata.
	 *
	 * @param array<string,mixed> $raw_result Elementor import result.
	 * @param string              $elementor_session_id Elementor native import session id.
	 * @return array<int,array{post_type:string,source_id:string,post_id:int}>
	 */
	protected function collect_elementor_kit_imported_posts( array $raw_result, string $elementor_session_id = '' ): array {
		$items = [];

		if ( ! empty( $raw_result['templates']['succeed'] ) && is_array( $raw_result['templates']['succeed'] ) ) {
			foreach ( $raw_result['templates']['succeed'] as $source_id => $post_id ) {
				$items[] = [
					'post_type' => 'elementor_library',
					'source_id' => (string) $source_id,
					'post_id'   => absint( $post_id ),
				];
			}
		}

		if ( ! empty( $raw_result['content'] ) && is_array( $raw_result['content'] ) ) {
			foreach ( $raw_result['content'] as $post_type => $post_type_result ) {
				if ( empty( $post_type_result['succeed'] ) || ! is_array( $post_type_result['succeed'] ) ) {
					continue;
				}

				foreach ( $post_type_result['succeed'] as $source_id => $post_id ) {
					$items[] = [
						'post_type' => sanitize_key( (string) $post_type ),
						'source_id' => (string) $source_id,
						'post_id'   => absint( $post_id ),
					];
				}
			}
		}

		if ( ! empty( $raw_result['wp-content'] ) && is_array( $raw_result['wp-content'] ) ) {
			foreach ( $raw_result['wp-content'] as $post_type => $post_type_result ) {
				if ( empty( $post_type_result['succeed'] ) || ! is_array( $post_type_result['succeed'] ) ) {
					continue;
				}

				foreach ( $post_type_result['succeed'] as $source_id => $post_id ) {
					$actual_post_type = sanitize_key( (string) get_post_type( absint( $post_id ) ) );
					$items[] = [
						'post_type' => '' !== $actual_post_type ? $actual_post_type : sanitize_key( (string) $post_type ),
						'source_id' => (string) $source_id,
						'post_id'   => absint( $post_id ),
					];
				}
			}
		}

		if ( '' !== $elementor_session_id ) {
			foreach ( $this->get_posts_by_elementor_import_session( $elementor_session_id ) as $post_id ) {
				$items[] = [
					'post_type' => sanitize_key( (string) get_post_type( $post_id ) ),
					'source_id' => '',
					'post_id'   => absint( $post_id ),
				];
			}
		}

		$unique = [];

		foreach ( $items as $item ) {
			$post_id = absint( $item['post_id'] );

			if ( $post_id <= 0 || 'attachment' === (string) $item['post_type'] ) {
				continue;
			}

			if ( isset( $unique[ $post_id ] ) ) {
				if ( '' === $unique[ $post_id ]['source_id'] && '' !== $item['source_id'] ) {
					$unique[ $post_id ]['source_id'] = $item['source_id'];
				}

				continue;
			}

			$unique[ $post_id ] = $item;
		}

		return array_values( $unique );
	}

	/**
	 * Collect source-to-local attachment IDs from Elementor's WXR runners.
	 *
	 * Elementor groups attachment results under the WXR's parent post type, so
	 * inspect the imported object instead of trusting the result group name.
	 *
	 * @param array<string,mixed> $raw_result Elementor import result.
	 * @return array<int,int>
	 */
	protected function collect_elementor_kit_media_id_map( array $raw_result ): array {
		$map = [];

		if ( empty( $raw_result['wp-content'] ) || ! is_array( $raw_result['wp-content'] ) ) {
			return $map;
		}

		foreach ( $raw_result['wp-content'] as $post_type_result ) {
			if ( empty( $post_type_result['succeed'] ) || ! is_array( $post_type_result['succeed'] ) ) {
				continue;
			}

			foreach ( $post_type_result['succeed'] as $source_id => $post_id ) {
				$post_id = absint( $post_id );

				if ( $post_id > 0 && 'attachment' === get_post_type( $post_id ) ) {
					$map[ absint( $source_id ) ] = $post_id;
				}
			}
		}

		return $map;
	}

	/**
	 * Track media returned by Elementor's native content runner.
	 *
	 * @param ImportSession $session Import session.
	 * @param array<int,int> $media_id_map Source attachment ID to local ID map.
	 * @return array{media_id_map:array<int,int>,duplicate_ids:array<int,int>}
	 */
	protected function record_elementor_kit_media( ImportSession $session, array $media_id_map ): array {
		$duplicate_ids = [];

		foreach ( $media_id_map as $source_id => $local_id ) {
			$source_id = absint( $source_id );
			$local_id  = absint( $local_id );

			if ( $source_id <= 0 || $local_id <= 0 || 'attachment' !== get_post_type( $local_id ) ) {
				continue;
			}

			$current_uid = (string) get_post_meta( $local_id, '_directorist_import_source_uid', true );

			if ( preg_match( '/^' . preg_quote( $session->get_package_id(), '/' ) . ':attachment:(\d+)$/', $current_uid, $matches ) ) {
				$tracked_source_id = absint( $matches[1] );

				if ( $tracked_source_id > 0 && $tracked_source_id !== $source_id ) {
					unset( $media_id_map[ $source_id ] );
					$media_id_map[ $tracked_source_id ] = $local_id;
					$this->track_imported_media( $session, $tracked_source_id, $local_id, 'updated' );
					$session->map_id( 'attachment_imported_id', (string) $source_id, $local_id );
					continue;
				}
			}

			$source_uid = $session->get_package_id() . ':attachment:' . $source_id;

			if ( $current_uid === $source_uid ) {
				$this->track_imported_media( $session, $source_id, $local_id, 'updated' );
				continue;
			}

			$existing_id = $this->find_existing_imported_post_id( $source_uid, $local_id );

			if ( $existing_id > 0 && 'attachment' === get_post_type( $existing_id ) ) {
				$media_id_map[ $source_id ] = $existing_id;
				$media_id_map[ $local_id ]  = $existing_id;
				$duplicate_ids[ $local_id ] = $existing_id;
				$this->track_imported_media( $session, $source_id, $existing_id, 'updated' );
				$session->map_id( 'attachment_imported_id', (string) $local_id, $existing_id );
				continue;
			}

			$this->track_imported_media( $session, $source_id, $local_id, 'created' );
		}

		return [
			'media_id_map'  => $media_id_map,
			'duplicate_ids' => $duplicate_ids,
		];
	}

	/**
	 * Delete fresh native-import attachments replaced by tracked media.
	 *
	 * @param array<int,int> $duplicate_ids Fresh attachment ID to retained ID.
	 * @return void
	 */
	protected function delete_reconciled_media_duplicates( array $duplicate_ids ): void {
		foreach ( $duplicate_ids as $duplicate_id => $retained_id ) {
			$duplicate_id = absint( $duplicate_id );
			$retained_id  = absint( $retained_id );

			if ( $duplicate_id <= 0 || $retained_id <= 0 || $duplicate_id === $retained_id || 'attachment' !== get_post_type( $duplicate_id ) ) {
				continue;
			}

			wp_delete_attachment( $duplicate_id, true );
		}
	}

	/**
	 * Add an imported attachment to the session and persist its source identity.
	 *
	 * @param ImportSession $session Import session.
	 * @param int           $source_id Source attachment ID.
	 * @param int           $local_id Local attachment ID.
	 * @param string        $action Created or updated.
	 * @return void
	 */
	protected function track_imported_media( ImportSession $session, int $source_id, int $local_id, string $action ): void {
		$source_uid = $session->get_package_id() . ':attachment:' . $source_id;
		$mapped_id  = $session->get_mapped_id( 'attachment', (string) $source_id );

		$session->map_id( 'attachment', (string) $source_id, $local_id );

		if ( $mapped_id !== $local_id ) {
			if ( 'updated' === $action ) {
				$session->record_updated( 'attachment', $local_id );
			} else {
				$session->record_created( 'attachment', $local_id );
			}
		}

		update_post_meta( $local_id, '_directorist_import_source_uid', $source_uid );
		update_post_meta( $local_id, '_directorist_import_package_id', $session->get_package_id() );
		update_post_meta( $local_id, '_directorist_import_package_version', $session->get_package_version() );
		update_post_meta( $local_id, '_directorist_import_last_imported_at', current_time( 'mysql' ) );
	}

	/**
	 * Import listing media referenced by metadata but omitted from a legacy kit.
	 *
	 * @param ImportSession                  $session Import session.
	 * @param array<string,mixed>            $manifest Elementor kit manifest.
	 * @param array<int,array<string,mixed>> $imported_posts Imported posts.
	 * @param array<int,int>                 $media_id_map Existing source-to-local media map.
	 * @return array<int,int>
	 */
	protected function import_missing_directorist_listing_media( ImportSession $session, array $manifest, array $imported_posts, array $media_id_map ): array {
		$source_url = esc_url_raw( (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );

		if ( '' === $source_url || ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->templates_manager ) ) {
			return $media_id_map;
		}

		$missing_ids = [];

		foreach ( $imported_posts as $imported_post ) {
			$post_id   = absint( $imported_post['post_id'] ?? 0 );
			$post_type = sanitize_key( (string) ( $imported_post['post_type'] ?? '' ) );

			if ( $post_id <= 0 || 'at_biz_dir' !== $post_type ) {
				continue;
			}

			foreach ( [ '_listing_prv_img', '_listing_img' ] as $meta_key ) {
				$media_ids = wp_parse_id_list( (array) get_post_meta( $post_id, $meta_key, true ) );

				foreach ( $media_ids as $media_id ) {
					if ( $media_id > 0 && empty( $media_id_map[ $media_id ] ) ) {
						$missing_ids[ $media_id ] = $media_id;
					}
				}
			}
		}

		if ( empty( $missing_ids ) ) {
			return $media_id_map;
		}

		foreach ( $missing_ids as $source_id ) {
			$source_uid = $session->get_package_id() . ':attachment:' . $source_id;
			$local_id   = $this->find_existing_imported_post_id( $source_uid );

			if ( $local_id <= 0 || 'attachment' !== get_post_type( $local_id ) ) {
				continue;
			}

			$media_id_map[ $source_id ] = $local_id;
			$this->track_imported_media( $session, $source_id, $local_id, 'updated' );
			unset( $missing_ids[ $source_id ] );
		}

		if ( empty( $missing_ids ) ) {
			return $media_id_map;
		}

		$importer = \Elementor\Plugin::$instance->templates_manager->get_import_images_instance();

		foreach ( array_chunk( array_values( $missing_ids ), 50 ) as $source_ids ) {
			$endpoint = add_query_arg(
				[
					'include'  => implode( ',', $source_ids ),
					'per_page' => count( $source_ids ),
				],
				trailingslashit( $source_url ) . 'wp-json/wp/v2/media'
			);
			$response = wp_safe_remote_get(
				$endpoint,
				[
					'timeout'     => 30,
					'redirection' => 3,
				]
			);

			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$media_items = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( ! is_array( $media_items ) ) {
				continue;
			}

			foreach ( $media_items as $media_item ) {
				$source_id = absint( $media_item['id'] ?? 0 );
				$media_url = esc_url_raw( (string) ( $media_item['source_url'] ?? '' ) );

				if ( $source_id <= 0 || '' === $media_url ) {
					continue;
				}

				$imported = $importer->import(
					[
						'id'  => $source_id,
						'url' => $media_url,
					]
				);
				$local_id = is_array( $imported ) ? absint( $imported['id'] ?? 0 ) : 0;

				if ( $local_id <= 0 ) {
					continue;
				}

				$media_id_map[ $source_id ] = $local_id;
				$this->track_imported_media( $session, $source_id, $local_id, 'created' );
			}
		}

		return $media_id_map;
	}

	/**
	 * Restore Directorist taxonomy images omitted by Elementor's term importer.
	 *
	 * @param ImportSession                    $session Import session.
	 * @param array<string,mixed>              $manifest Elementor kit manifest.
	 * @param array<string,array<int,int>>     $term_id_map Source-to-local term IDs.
	 * @param array<int,int>                   $media_id_map Source-to-local attachment IDs.
	 * @return array<int,int>
	 */
	protected function restore_imported_taxonomy_media( ImportSession $session, array $manifest, array $term_id_map, array $media_id_map ): array {
		$source_url = esc_url_raw( (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );

		if ( '' === $source_url ) {
			return $media_id_map;
		}

		$taxonomies = [
			'at_biz_dir-category' => 'categories',
			'at_biz_dir-location' => 'locations',
		];

		foreach ( $taxonomies as $taxonomy => $resource ) {
			$term_map = isset( $term_id_map[ $taxonomy ] ) && is_array( $term_id_map[ $taxonomy ] )
				? $term_id_map[ $taxonomy ]
				: [];

			if ( empty( $term_map ) ) {
				continue;
			}

			$source_terms = $this->fetch_directorist_taxonomy_items( $source_url, $resource );

			foreach ( $term_map as $source_term_id => $target_term_id ) {
				$source_term_id = absint( $source_term_id );
				$target_term_id = absint( $target_term_id );
				$source_term    = $source_terms[ $source_term_id ] ?? null;

				if ( $source_term_id <= 0 || $target_term_id <= 0 || ! is_array( $source_term ) ) {
					continue;
				}

				$term_owner    = (string) get_term_meta( $target_term_id, '_directorist_import_package_id', true );
				$current_image = absint( get_term_meta( $target_term_id, 'image', true ) );
				$can_set_image = $current_image <= 0
					|| $session->get_package_id() === (string) get_post_meta( $current_image, '_directorist_import_package_id', true );
				$image         = isset( $source_term['image'] ) && is_array( $source_term['image'] ) ? $source_term['image'] : [];
				$source_id     = absint( $image['id'] ?? 0 );
				$source_image  = esc_url_raw( (string) ( $image['src'] ?? '' ) );
				$changed       = false;

				if ( $can_set_image && $source_id > 0 && '' !== $source_image ) {
					$local_id = absint( $media_id_map[ $source_id ] ?? 0 );

					if ( $local_id <= 0 || 'attachment' !== get_post_type( $local_id ) ) {
						$local_id = $this->import_remote_media_attachment( $session, $source_id, $source_image );
					}

					if ( $local_id > 0 ) {
						$media_id_map[ $source_id ] = $local_id;
						update_term_meta( $target_term_id, 'image', $local_id );
						$changed = true;
					}
				}

				if ( 'at_biz_dir-category' === $taxonomy && ! empty( $source_term['icon'] ) ) {
					$current_icon = (string) get_term_meta( $target_term_id, 'category_icon', true );

					if ( '' === $current_icon || $session->get_package_id() === $term_owner ) {
						update_term_meta( $target_term_id, 'category_icon', sanitize_text_field( (string) $source_term['icon'] ) );
						$changed = true;
					}
				}

				if ( $changed ) {
					update_term_meta( $target_term_id, '_directorist_import_package_id', $session->get_package_id() );
					update_term_meta( $target_term_id, '_directorist_import_source_id', (string) $source_term_id );
				}
			}
		}

		return $media_id_map;
	}

	/**
	 * Fetch Directorist taxonomy data that includes term media.
	 *
	 * @param string $source_url Source website URL.
	 * @param string $resource Directorist REST resource.
	 * @return array<int,array<string,mixed>>
	 */
	protected function fetch_directorist_taxonomy_items( string $source_url, string $resource ): array {
		$items = [];

		for ( $page = 1; $page <= 20; $page++ ) {
			$endpoint = add_query_arg(
				[
					'page'     => $page,
					'per_page' => 100,
				],
				trailingslashit( $source_url ) . 'wp-json/directorist/v1/listings/' . sanitize_key( $resource )
			);
			$response = wp_safe_remote_get(
				$endpoint,
				[
					'timeout'     => 20,
					'redirection' => 3,
				]
			);

			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				break;
			}

			$page_items = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( isset( $page_items['data'] ) && is_array( $page_items['data'] ) ) {
				$page_items = $page_items['data'];
			} elseif ( isset( $page_items['items'] ) && is_array( $page_items['items'] ) ) {
				$page_items = $page_items['items'];
			}

			if ( ! is_array( $page_items ) ) {
				break;
			}

			foreach ( $page_items as $item ) {
				$item_id = is_array( $item ) ? absint( $item['id'] ?? 0 ) : 0;

				if ( $item_id > 0 ) {
					$items[ $item_id ] = $item;
				}
			}

			if ( count( $page_items ) < 100 ) {
				break;
			}
		}

		return $items;
	}

	/**
	 * Import one package-owned remote media item with a stable source identity.
	 *
	 * @param ImportSession $session Import session.
	 * @param int           $source_id Source attachment ID.
	 * @param string        $source_url Source media URL.
	 * @return int
	 */
	protected function import_remote_media_attachment( ImportSession $session, int $source_id, string $source_url ): int {
		if ( $source_id <= 0 || '' === $source_url ) {
			return 0;
		}

		$mapped_id = absint( $session->get_mapped_id( 'attachment', (string) $source_id ) );

		if ( $mapped_id > 0 && 'attachment' === get_post_type( $mapped_id ) ) {
			return $mapped_id;
		}

		$source_uid  = $session->get_package_id() . ':attachment:' . $source_id;
		$existing_id = $this->find_existing_imported_post_id( $source_uid );

		if ( $existing_id > 0 && 'attachment' === get_post_type( $existing_id ) ) {
			$this->track_imported_media( $session, $source_id, $existing_id, 'updated' );

			return $existing_id;
		}

		$local_id = 0;
		$extension = strtolower( (string) pathinfo( (string) wp_parse_url( $source_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );

		if ( 'svg' === $extension ) {
			$local_id = $this->import_sanitized_svg_attachment( $source_url );
		} elseif ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->templates_manager ) ) {
			$importer = \Elementor\Plugin::$instance->templates_manager->get_import_images_instance();
			$imported = $importer->import(
				[
					'id'  => $source_id,
					'url' => $source_url,
				]
			);

			if ( is_array( $imported )
				&& ! empty( $imported['url'] )
				&& false === strpos( (string) $imported['url'], 'elementor/assets/images/placeholder.png' ) ) {
				$local_id = absint( $imported['id'] ?? 0 );
			}
		}

		if ( $local_id <= 0 ) {
			return 0;
		}

		update_post_meta( $local_id, '_directorist_import_original_url', esc_url_raw( $source_url ) );
		$this->track_imported_media( $session, $source_id, $local_id, 'created' );

		return $local_id;
	}

	/**
	 * Remap Directorist media fields that WordPress's WXR importer does not know.
	 *
	 * @param int            $post_id Imported post ID.
	 * @param array<int,int> $media_id_map Source attachment ID to local ID map.
	 * @return void
	 */
	protected function remap_imported_post_media_meta( int $post_id, array $media_id_map ): void {
		if ( $post_id <= 0 || empty( $media_id_map ) ) {
			return;
		}

		$local_media_ids = array_values( array_unique( array_map( 'absint', $media_id_map ) ) );

		foreach ( [ '_thumbnail_id', '_listing_prv_img', '_listing_img' ] as $meta_key ) {
			$value = get_post_meta( $post_id, $meta_key, true );

			if ( '' === $value || null === $value ) {
				continue;
			}

			$remapped = $this->remap_imported_media_id_value( $value, $media_id_map );

			if ( '_listing_img' === $meta_key ) {
				$remapped = array_values(
					array_filter(
						(array) $remapped,
						static function ( $attachment_id ) use ( $local_media_ids ): bool {
							return in_array( absint( $attachment_id ), $local_media_ids, true );
						}
					)
				);
			} elseif ( in_array( $meta_key, [ '_thumbnail_id', '_listing_prv_img' ], true )
				&& ! in_array( absint( $remapped ), $local_media_ids, true ) ) {
				$remapped = '';
			}

			if ( $remapped !== $value ) {
				if ( '' === $remapped || [] === $remapped ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, $remapped );
				}
			}
		}
	}

	/**
	 * Recursively remap attachment IDs while preserving the stored value shape.
	 *
	 * @param mixed          $value Media ID or collection of media IDs.
	 * @param array<int,int> $media_id_map Source attachment ID to local ID map.
	 * @return mixed
	 */
	protected function remap_imported_media_id_value( $value, array $media_id_map ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $child ) {
				$value[ $key ] = $this->remap_imported_media_id_value( $child, $media_id_map );
			}

			return $value;
		}

		if ( ! is_numeric( $value ) ) {
			return $value;
		}

		$source_id = absint( $value );

		if ( ! isset( $media_id_map[ $source_id ] ) ) {
			return $value;
		}

		return is_string( $value ) ? (string) $media_id_map[ $source_id ] : $media_id_map[ $source_id ];
	}

	/**
	 * Collect user-facing import errors from all Elementor kit runners.
	 *
	 * @param array<string,mixed> $raw_result Elementor import result.
	 * @return array<int,string>
	 */
	protected function collect_elementor_kit_import_errors( array $raw_result ): array {
		$errors = [];

		$collect = static function ( $value ) use ( &$collect, &$errors ): void {
			if ( is_string( $value ) && '' !== $value ) {
				$errors[] = $value;
				return;
			}

			if ( ! is_array( $value ) ) {
				return;
			}

			foreach ( $value as $child ) {
				$collect( $child );
			}
		};

		$scan = static function ( $value ) use ( &$scan, $collect ): void {
			if ( ! is_array( $value ) ) {
				return;
			}

			foreach ( $value as $key => $child ) {
				if ( 'failed' === $key || 'errors' === $key ) {
					$collect( $child );
					continue;
				}

				$scan( $child );
			}
		};

		$scan( $raw_result );

		return array_values( array_unique( $errors ) );
	}

	/**
	 * Query posts tagged by Elementor's native import session id.
	 *
	 * @param string $elementor_session_id Elementor native import session id.
	 * @return array<int,int>
	 */
	protected function get_posts_by_elementor_import_session( string $elementor_session_id ): array {
		$posts = get_posts(
			[
				'post_type'      => $this->get_import_lookup_post_types(),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_elementor_import_session_id',
				'meta_value'     => $elementor_session_id,
			]
		);

		return array_values( array_map( 'absint', $posts ) );
	}

	/**
	 * Get post types that can contain imported package content.
	 *
	 * WordPress `any` excludes some internal-but-editable post types such as
	 * Elementor library templates, so use the registered post type list.
	 *
	 * @return array<int,string>
	 */
	protected function get_import_lookup_post_types(): array {
		return array_values( array_diff( get_post_types( [], 'names' ), [ 'revision', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles', 'wp_navigation', 'wp_font_face', 'wp_font_family' ] ) );
	}

	/**
	 * Read source publication dates from the kit WXR files.
	 *
	 * Elementor's content runner can assign the import timestamp to custom post
	 * types even when their source dates are present in the package.
	 *
	 * @param string                                               $package_file Zip package file.
	 * @param array<int,array{post_type:string,source_id:string}>  $imported_posts Imported post descriptors.
	 * @return array<string,array<string,array{post_date:string,post_date_gmt:string}>>
	 */
	protected function read_elementor_kit_post_dates( string $package_file, array $imported_posts ): array {
		if ( ! class_exists( ZipArchive::class ) || ! function_exists( 'simplexml_load_string' ) ) {
			return [];
		}

		$post_types = [];

		foreach ( $imported_posts as $imported_post ) {
			$post_type = sanitize_key( (string) ( $imported_post['post_type'] ?? '' ) );

			if ( '' !== $post_type && 'attachment' !== $post_type ) {
				$post_types[ $post_type ] = $post_type;
			}
		}

		if ( empty( $post_types ) ) {
			return [];
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $package_file ) ) {
			return [];
		}

		$dates = [];

		foreach ( $post_types as $post_type ) {
			$xml_string = $zip->getFromName( 'wp-content/' . $post_type . '/' . $post_type . '.xml' );

			if ( ! is_string( $xml_string ) || '' === $xml_string ) {
				continue;
			}

			$previous_errors = libxml_use_internal_errors( true );
			$xml             = simplexml_load_string( $xml_string, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous_errors );

			if ( ! $xml instanceof \SimpleXMLElement || ! isset( $xml->channel->item ) ) {
				continue;
			}

			foreach ( $xml->channel->item as $item ) {
				$wp        = $item->children( 'wp', true );
				$source_id = sanitize_text_field( (string) ( $wp->post_id ?? '' ) );
				$item_type = sanitize_key( (string) ( $wp->post_type ?? '' ) );
				$post_date = sanitize_text_field( (string) ( $wp->post_date ?? '' ) );
				$date_gmt  = sanitize_text_field( (string) ( $wp->post_date_gmt ?? '' ) );

				if ( '' === $source_id || $post_type !== $item_type || ! $this->is_valid_import_post_date( $post_date ) ) {
					continue;
				}

				$dates[ $post_type ][ $source_id ] = [
					'post_date'     => $post_date,
					'post_date_gmt' => $this->is_valid_import_post_date( $date_gmt ) ? $date_gmt : get_gmt_from_date( $post_date ),
				];
			}
		}

		$zip->close();

		return $dates;
	}

	/**
	 * Restore one imported post's source publication date.
	 *
	 * @param int                                                                 $post_id Imported post ID.
	 * @param string                                                              $post_type Imported post type.
	 * @param string                                                              $source_id Source post ID.
	 * @param array<string,array<string,array{post_date:string,post_date_gmt:string}>> $post_date_map Package date map.
	 * @return void
	 */
	protected function restore_imported_post_date( int $post_id, string $post_type, string $source_id, array $post_date_map ): void {
		$dates = $post_date_map[ $post_type ][ $source_id ] ?? null;

		if ( $post_id <= 0 || ! is_array( $dates ) || empty( $dates['post_date'] ) ) {
			return;
		}

		wp_update_post(
			[
				'ID'            => $post_id,
				'post_date'     => (string) $dates['post_date'],
				'post_date_gmt' => (string) ( $dates['post_date_gmt'] ?? '' ),
			]
		);
	}

	/**
	 * Check a WXR post date before applying it.
	 *
	 * @param string $date Candidate date.
	 * @return bool
	 */
	protected function is_valid_import_post_date( string $date ): bool {
		return '' !== $date && '0000-00-00 00:00:00' !== $date && false !== strtotime( $date );
	}

	/**
	 * Restore template data when Elementor's importer creates the document but
	 * skips saving data for a custom Directorist document type.
	 *
	 * @param int                 $post_id Imported post id.
	 * @param string              $source_id Source template id.
	 * @param array<string,mixed> $manifest Elementor kit manifest.
	 * @param string              $package_file Zip package file.
	 * @return void
	 */
	protected function ensure_imported_template_data( int $post_id, string $source_id, array $manifest, string $package_file, array $term_id_map = [], ?ImportSession $session = null ): void {
		$existing_data = get_post_meta( $post_id, '_elementor_data', true );

		if ( ! empty( $existing_data ) && false === strpos( (string) $existing_data, 'placeholder.png' ) ) {
			return;
		}

		$template_data = $this->read_zip_json_file( $package_file, 'templates/' . $source_id . '.json' );

		if ( is_wp_error( $template_data ) ) {
			return;
		}

		$content  = isset( $template_data['content'] ) && is_array( $template_data['content'] ) ? $template_data['content'] : [];
		$settings = isset( $template_data['settings'] ) && is_array( $template_data['settings'] ) ? $template_data['settings'] : [];
		$template = isset( $manifest['templates'][ $source_id ] ) && is_array( $manifest['templates'][ $source_id ] ) ? $manifest['templates'][ $source_id ] : [];
		$content  = $this->import_media_controls( $content, $session );
		$settings = $this->import_media_controls( $settings, $session );
		$content  = $this->remap_imported_elementor_value( $content, $term_id_map, (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );
		$settings = $this->remap_imported_elementor_value( $settings, $term_id_map, (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );

		update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $content ) ) );
		update_post_meta( $post_id, '_elementor_page_settings', $settings );

		if ( ! empty( $template['doc_type'] ) ) {
			update_post_meta( $post_id, '_elementor_template_type', sanitize_key( (string) $template['doc_type'] ) );
		}
	}

	/**
	 * Restore Elementor-authored content data from native kit packages.
	 *
	 * Elementor's content runner can create lightweight page/post objects first,
	 * then Directorist merges them into existing tracked objects on repeat import.
	 * Reading the content JSON keeps page template and builder settings exact.
	 *
	 * @param int    $post_id Imported or updated post id.
	 * @param string $post_type Imported post type.
	 * @param string $source_id Source post id.
	 * @param string $package_file Zip package file.
	 * @return void
	 */
	protected function ensure_imported_content_data( int $post_id, string $post_type, string $source_id, array $manifest, string $package_file, array $term_id_map = [], ?ImportSession $session = null ): void {
		if ( '' === $source_id ) {
			return;
		}

		$content_data = $this->read_zip_json_file( $package_file, 'content/' . sanitize_key( $post_type ) . '/' . sanitize_file_name( $source_id ) . '.json' );

		if ( is_wp_error( $content_data ) ) {
			return;
		}

		$content  = isset( $content_data['content'] ) && is_array( $content_data['content'] ) ? $content_data['content'] : [];
		$settings = isset( $content_data['settings'] ) && is_array( $content_data['settings'] ) ? $content_data['settings'] : [];
		$document = isset( $manifest['content'][ $post_type ][ $source_id ] ) && is_array( $manifest['content'][ $post_type ][ $source_id ] )
			? $manifest['content'][ $post_type ][ $source_id ]
			: [];
		$document_type = sanitize_key( (string) ( $document['doc_type'] ?? '' ) );

		if ( empty( $content ) && empty( $settings ) ) {
			return;
		}

		$content  = $this->import_media_controls( $content, $session );
		$settings = $this->import_media_controls( $settings, $session );
		$content  = $this->remap_imported_elementor_value( $content, $term_id_map, (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );
		$settings = $this->remap_imported_elementor_value( $settings, $term_id_map, (string) ( $manifest['directorist']['source_site_url'] ?? $manifest['site'] ?? '' ) );

		if ( ! empty( $content ) ) {
			update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $content ) ) );
			update_post_meta( $post_id, '_elementor_template_type', '' !== $document_type ? $document_type : ( 'page' === $post_type ? 'wp-page' : 'wp-post' ) );
		}

		$page_template     = array_key_exists( 'template', $settings ) ? sanitize_text_field( (string) $settings['template'] ) : '';
		$has_page_template = array_key_exists( 'template', $settings );
		unset( $settings['template'] );

		if ( 'page' === $post_type ) {
			if ( $has_page_template ) {
				update_post_meta( $post_id, '_wp_page_template', '' !== $page_template ? $page_template : 'default' );
			} elseif ( 'page' === $document_type ) {
				// Elementor omits its header/footer page layout from exported page
				// settings when that layout is the document default.
				update_post_meta( $post_id, '_wp_page_template', 'elementor_header_footer' );
			}
		}

		update_post_meta( $post_id, '_elementor_page_settings', $settings );
	}

	/**
	 * Remap source-specific Elementor values after native kit import.
	 *
	 * @param mixed                       $value Elementor value.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @param string                      $source_site_url Source site URL.
	 * @param string                      $key Current array key.
	 * @param ImportSession|null          $session Completed import session.
	 * @param bool                        $source_payload Whether values came directly from the source package.
	 * @return mixed
	 */
	protected function remap_imported_elementor_value( $value, array $term_id_map = [], string $source_site_url = '', string $key = '', ?ImportSession $session = null, bool $source_payload = false ) {
		if ( $this->is_elementor_scoped_storage_key( $key ) && is_string( $value ) ) {
			$decoded = json_decode( $value, true );

			if ( is_array( $decoded ) ) {
				$decoded = $this->remap_imported_elementor_value( $decoded, $term_id_map, $source_site_url, '', $session, $source_payload );
				$decoded = $this->remap_elementor_directory_scope_keys( $decoded, $term_id_map );

				return wp_json_encode( $decoded );
			}
		}

		if ( $this->is_directory_type_setting_key( $key ) ) {
			$value = $this->remap_directory_type_setting_value( $value, $term_id_map );
		}

		if ( 'custom_field' === $key ) {
			$value = $this->remap_custom_field_selection_value( $value, $term_id_map );
		}

		if ( in_array( $key, [ 'active_template_key', 'active_search_template_key' ], true ) && is_string( $value ) ) {
			$value = $this->remap_elementor_directory_scope_key( $value, $term_id_map );
		}

		if ( $this->is_nav_menu_setting_key( $key ) ) {
			$value = $this->remap_nav_menu_setting_value( $value, $term_id_map, $session, $key );
		}

		if ( null !== $session && $this->is_elementor_template_reference_key( $key ) ) {
			$value = $this->remap_elementor_template_reference_value( $value, $session, $source_payload );
		}

		if ( in_array( $key, [ 'plan_id', 'pricing_plan_id', 'selected_plan_id', 'preview_plan_id' ], true ) && is_numeric( $value ) ) {
			$source_plan_id = absint( $value );
			$target_plan_id = absint( $this->active_pricing_plan_id_map[ $source_plan_id ] ?? 0 );

			if ( $target_plan_id > 0 ) {
				$value = is_string( $value ) ? (string) $target_plan_id : $target_plan_id;
			}
		}

		if ( null !== $session && in_array( $key, [ 'form_id', 'formgent_form_id' ], true ) && is_numeric( $value ) ) {
			$mapped_form_id = $this->get_mapped_post_id( $session, 'formgent_form', (string) absint( $value ) );

			if ( $mapped_form_id ) {
				$value = is_string( $value ) ? (string) $mapped_form_id : $mapped_form_id;
			}
		}

		if ( null !== $session && is_string( $value ) && false !== stripos( $value, '[formgent' ) ) {
			$value = $this->remap_formgent_shortcode_ids( $value, $session );
		}

		if ( null !== $session
			&& is_array( $value )
			&& array_key_exists( 'id', $value )
			&& array_key_exists( 'url', $value )
			&& is_numeric( $value['id'] ) ) {
			$attachment_map_type  = $source_payload ? 'attachment' : 'attachment_imported_id';
			$mapped_attachment_id = $session->get_mapped_id( $attachment_map_type, (string) absint( $value['id'] ) );

			if ( $mapped_attachment_id && 'attachment' === get_post_type( $mapped_attachment_id ) ) {
				$value['id'] = is_string( $value['id'] ) ? (string) $mapped_attachment_id : $mapped_attachment_id;

				$attachment_url = wp_get_attachment_url( $mapped_attachment_id );

				if ( $attachment_url ) {
					$value['url'] = $attachment_url;
				}
			}
		}

		if ( is_string( $value ) && '' !== $source_site_url ) {
			$source_site_url = untrailingslashit( $source_site_url );
			$target_site_url = untrailingslashit( home_url( '/' ) );

			if ( '' !== $source_site_url && '' !== $target_site_url ) {
				$value = str_replace( $source_site_url, $target_site_url, $value );
			}
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $child_key => $child_value ) {
			if ( 'url' === (string) $child_key
				&& array_key_exists( 'id', $value )
				&& '' === (string) $value['id']
				&& is_string( $child_value )
				&& preg_match( '#^https?://#', $child_value ) ) {
				continue;
			}

			$value[ $child_key ] = $this->remap_imported_elementor_value( $child_value, $term_id_map, $source_site_url, (string) $child_key, $session, $source_payload );
		}

		$value = $this->normalize_elementor_directory_scope_settings( $value );

		return $this->normalize_elementor_element_directory_context( $value );
	}

	/**
	 * Remap FormGent shortcode form IDs after imported forms have local IDs.
	 *
	 * @param string        $content Elementor string setting.
	 * @param ImportSession $session Completed import session.
	 * @return string
	 */
	protected function remap_formgent_shortcode_ids( string $content, ImportSession $session ): string {
		$remapped = preg_replace_callback(
			'/(\[formgent\b[^\]]*\bid\s*=\s*)(["\']?)(\d+)\2/i',
			function ( array $matches ) use ( $session ): string {
				$source_id = absint( $matches[3] ?? 0 );
				$target_id = $source_id > 0 ? $this->get_mapped_post_id( $session, 'formgent_form', (string) $source_id ) : null;

				if ( ! $target_id ) {
					return (string) $matches[0];
				}

				return (string) $matches[1] . (string) $matches[2] . $target_id . (string) $matches[2];
			},
			$content
		);

		return is_string( $remapped ) ? $remapped : $content;
	}

	/**
	 * Check whether a setting contains JSON-encoded per-directory composition.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected function is_elementor_scoped_storage_key( string $key ): bool {
		return in_array( $key, [ 'scoped_templates', 'scoped_search_templates' ], true );
	}

	/**
	 * Remap the directory prefix on stored composition keys.
	 *
	 * @param array<string,mixed>              $scopes Stored composition scopes.
	 * @param array<string,array<int,int>>     $term_id_map Term ID map by taxonomy.
	 * @return array<string,mixed>
	 */
	protected function remap_elementor_directory_scope_keys( array $scopes, array $term_id_map ): array {
		$remapped = [];

		foreach ( $scopes as $scope_key => $scope ) {
			$remapped[ $this->remap_elementor_directory_scope_key( (string) $scope_key, $term_id_map ) ] = $scope;
		}

		return $remapped;
	}

	/**
	 * Remap one `dir-{directory}` or `dir-{directory}-{view}` key.
	 *
	 * @param string                          $scope_key Composition scope key.
	 * @param array<string,array<int,int>>    $term_id_map Term ID map by taxonomy.
	 * @return string
	 */
	protected function remap_elementor_directory_scope_key( string $scope_key, array $term_id_map ): string {
		if ( ! preg_match( '/^dir-(\d+)(.*)$/', $scope_key, $matches ) ) {
			return $scope_key;
		}

		$source_id = absint( $matches[1] );
		$target_id = absint( $term_id_map['atbdp_listing_types'][ $source_id ] ?? 0 );

		if ( $target_id <= 0 ) {
			return $scope_key;
		}

		return 'dir-' . $target_id . (string) ( $matches[2] ?? '' );
	}

	/**
	 * Keep active composition keys aligned with the remapped stored scopes.
	 *
	 * @param array<mixed> $settings Elementor settings or nested data.
	 * @return array<mixed>
	 */
	protected function normalize_elementor_directory_scope_settings( array $settings ): array {
		$directory_ids = $this->normalize_elementor_directory_type_ids( $settings['directory_type_ids'] ?? [] );

		if ( ! empty( $directory_ids ) ) {
			foreach ( [ 'default_directory_type_id', 'active_directory_type_id' ] as $setting_key ) {
				if ( isset( $settings[ $setting_key ] ) && ! in_array( absint( $settings[ $setting_key ] ), $directory_ids, true ) ) {
					$settings[ $setting_key ] = (string) $directory_ids[0];
				}
			}
		}

		foreach (
			[
				'scoped_search_templates' => 'active_search_template_key',
				'scoped_templates'        => 'active_template_key',
			] as $storage_key => $active_key
		) {
			if ( empty( $settings[ $storage_key ] ) || ! is_string( $settings[ $storage_key ] ) ) {
				continue;
			}

			$scopes = json_decode( $settings[ $storage_key ], true );

			if ( ! is_array( $scopes ) || empty( $scopes ) ) {
				continue;
			}

			$current_scope = sanitize_key( (string) ( $settings[ $active_key ] ?? '' ) );

			if ( '' === $current_scope || ! array_key_exists( $current_scope, $scopes ) ) {
				$settings[ $active_key ] = (string) array_key_first( $scopes );
			}
		}

		return $settings;
	}

	/**
	 * Recover an element's active directory from its child composition when the
	 * exported element did not store its own directory selection.
	 *
	 * @param array<mixed> $element Elementor element data.
	 * @return array<mixed>
	 */
	protected function normalize_elementor_element_directory_context( array $element ): array {
		if (
			empty( $element['settings'] ) ||
			! is_array( $element['settings'] ) ||
			! isset( $element['settings']['active_directory_type_id'] )
		) {
			return $element;
		}

		$directory_ids = $this->collect_elementor_composition_directory_ids( $element['settings'] );

		if ( empty( $directory_ids ) && ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
			$directory_ids = $this->collect_elementor_composition_directory_ids( $element['elements'] );
		}

		if (
			! empty( $directory_ids ) &&
			! in_array( absint( $element['settings']['active_directory_type_id'] ), $directory_ids, true )
		) {
			$element['settings']['active_directory_type_id'] = (string) $directory_ids[0];
		}

		return $element;
	}

	/**
	 * Collect authoritative directory IDs from selection and composition data.
	 *
	 * Active editor-only IDs are intentionally ignored because they can outlive
	 * the directory term that originally produced them.
	 *
	 * @param mixed $value Elementor data.
	 * @return array<int,int>
	 */
	protected function collect_elementor_composition_directory_ids( $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$directory_ids = [];

		foreach ( $value as $key => $child ) {
			$key = (string) $key;

			if ( 'directory_type_ids' === $key ) {
				$directory_ids = array_merge( $directory_ids, $this->normalize_elementor_directory_type_ids( $child ) );
				continue;
			}

			if ( in_array( $key, [ 'default_directory_type_id', 'directory_type_id' ], true ) ) {
				$directory_id = absint( $child );

				if ( $directory_id > 0 ) {
					$directory_ids[] = $directory_id;
				}

				continue;
			}

			if ( $this->is_elementor_scoped_storage_key( $key ) && is_string( $child ) ) {
				$scopes = json_decode( $child, true );

				if ( is_array( $scopes ) ) {
					foreach ( array_keys( $scopes ) as $scope_key ) {
						if ( preg_match( '/^dir-(\d+)/', (string) $scope_key, $matches ) ) {
							$directory_ids[] = absint( $matches[1] );
						}
					}
				}

				continue;
			}

			if ( is_array( $child ) ) {
				$directory_ids = array_merge( $directory_ids, $this->collect_elementor_composition_directory_ids( $child ) );
			}
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $directory_ids ) ) ) );
	}

	/**
	 * Normalize directory selection values stored as arrays or JSON.
	 *
	 * @param mixed $value Directory selection value.
	 * @return array<int,int>
	 */
	protected function normalize_elementor_directory_type_ids( $value ): array {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );

			if ( is_array( $decoded ) ) {
				$value = $decoded;
			}
		}

		if ( ! is_array( $value ) ) {
			$value = [ $value ];
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}

	/**
	 * Check whether an Elementor setting references another template document.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected function is_elementor_template_reference_key( string $key ): bool {
		return in_array(
			$key,
			[
				'template_id',
				'saved_template_id',
				'loop_item_id',
				'loop_template_id',
				'empty_loop_template_id',
				'popup_id',
				'popup_action_popup_id',
				'theme_template_id',
				'maintenance_mode_template_id',
				'base_template_id',
				'from_template_id',
			],
			true
		);
	}

	/**
	 * Remap one Elementor template reference while preserving its scalar type.
	 *
	 * @param mixed         $value Source template reference.
	 * @param ImportSession $session Completed import session.
	 * @param bool          $source_payload Whether the reference came directly from the source package.
	 * @return mixed
	 */
	protected function remap_elementor_template_reference_value( $value, ImportSession $session, bool $source_payload = false ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = $this->remap_elementor_template_reference_value( $item, $session, $source_payload );
			}

			return $value;
		}

		if ( ! is_numeric( $value ) || absint( $value ) <= 0 ) {
			return $value;
		}

		$reference_id = absint( $value );
		$id_map       = $session->get_id_map();
		$native_map   = $id_map['post_import_id:elementor_library'] ?? [];
		$source_map   = $id_map['post_source_id:elementor_library'] ?? [];

		if ( $source_payload && isset( $source_map[ (string) $reference_id ] ) ) {
			$mapped_id = absint( $source_map[ (string) $reference_id ] );

			return is_string( $value ) ? (string) $mapped_id : $mapped_id;
		}

		if ( isset( $native_map[ (string) $reference_id ] ) ) {
			$mapped_id = absint( $native_map[ (string) $reference_id ] );

			return is_string( $value ) ? (string) $mapped_id : $mapped_id;
		}

		if ( in_array( $reference_id, array_map( 'absint', $source_map ), true ) ) {
			return $value;
		}

		$mapped_id = $this->get_mapped_post_id( $session, 'elementor_library', (string) $reference_id );

		if ( null === $mapped_id || $mapped_id <= 0 ) {
			return $value;
		}

		return is_string( $value ) ? (string) $mapped_id : $mapped_id;
	}

	/**
	 * Check whether an Elementor setting stores Directorist directory type IDs.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected function is_directory_type_setting_key( string $key ): bool {
		return in_array( $key, [ 'directory_type_ids', 'default_directory_type_id', 'active_directory_type_id', 'directory_type_id' ], true );
	}

	/**
	 * Check whether an Elementor setting stores a WordPress nav menu term id.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected function is_nav_menu_setting_key( string $key ): bool {
		return in_array( $key, [ 'menu', 'menu_id', 'nav_menu_id' ], true );
	}

	/**
	 * Remap source directory type IDs to imported target IDs.
	 *
	 * @param mixed                       $value Setting value.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @return mixed
	 */
	protected function remap_directory_type_setting_value( $value, array $term_id_map ) {
		$directory_type_map = isset( $term_id_map['atbdp_listing_types'] ) && is_array( $term_id_map['atbdp_listing_types'] ) ? $term_id_map['atbdp_listing_types'] : [];

		if ( empty( $directory_type_map ) ) {
			return $value;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $index => $item ) {
				$value[ $index ] = $this->remap_directory_type_setting_value( $item, $term_id_map );
			}

			return $value;
		}

		$directory_type_id = absint( $value );

		if ( $directory_type_id <= 0 || empty( $directory_type_map[ $directory_type_id ] ) ) {
			return $value;
		}

		return (string) absint( $directory_type_map[ $directory_type_id ] );
	}

	/**
	 * Remap the directory prefix in a `{directory}|{field}` selection.
	 *
	 * @param mixed                       $value Custom field selection.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @return mixed
	 */
	protected function remap_custom_field_selection_value( $value, array $term_id_map ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d+)\|(.+)$/', $value, $matches ) ) {
			return $value;
		}

		$source_id = absint( $matches[1] );
		$target_id = absint( $term_id_map['atbdp_listing_types'][ $source_id ] ?? 0 );

		if ( $target_id <= 0 ) {
			return $value;
		}

		return $target_id . '|' . $matches[2];
	}

	/**
	 * Remap source nav menu IDs to imported nav menu IDs.
	 *
	 * @param mixed                        $value Setting value.
	 * @param array<string,array<int,int>> $term_id_map Term ID map by taxonomy.
	 * @param ImportSession|null           $session Completed import session.
	 * @param string                       $key Setting key.
	 * @return mixed
	 */
	protected function remap_nav_menu_setting_value( $value, array $term_id_map, ?ImportSession $session = null, string $key = '' ) {
		if ( 'menu' === $key && is_string( $value ) && ! is_numeric( $value ) && null !== $session ) {
			$target_id = $session->get_mapped_id( 'nav_menu_source_slug', sanitize_title( $value ) );
			$term      = $target_id ? get_term( $target_id, 'nav_menu' ) : null;

			if ( $term instanceof \WP_Term ) {
				return $term->slug;
			}
		}

		$nav_menu_map = isset( $term_id_map['nav_menu'] ) && is_array( $term_id_map['nav_menu'] ) ? $term_id_map['nav_menu'] : [];

		if ( empty( $nav_menu_map ) ) {
			return $value;
		}

		$menu_id = absint( $value );

		if ( $menu_id <= 0 || empty( $nav_menu_map[ $menu_id ] ) ) {
			return $value;
		}

		return (string) absint( $nav_menu_map[ $menu_id ] );
	}

	/**
	 * Import media control arrays in fallback-restored Elementor data.
	 *
	 * @param mixed              $value Elementor value.
	 * @param ImportSession|null $session Import session.
	 * @return mixed
	 */
	protected function import_media_controls( $value, ?ImportSession $session = null ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		if ( ! empty( $value['url'] ) && is_string( $value['url'] ) && preg_match( '#^https?://#', $value['url'] ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->templates_manager ) ) {
			$source_id = absint( $value['id'] ?? 0 );
			$local_id  = $session instanceof ImportSession && $source_id > 0
				? absint( $session->get_mapped_id( 'attachment', (string) $source_id ) )
				: 0;

			if ( $local_id <= 0 && $session instanceof ImportSession && $source_id > 0 ) {
				$source_uid = $session->get_package_id() . ':attachment:' . $source_id;
				$local_id   = $this->find_existing_imported_post_id( $source_uid );
			}

			if ( $local_id > 0 && 'attachment' === get_post_type( $local_id ) ) {
				$this->track_imported_media( $session, $source_id, $local_id, 'updated' );
				$value['id']  = $local_id;
				$value['url'] = wp_get_attachment_url( $local_id ) ?: $value['url'];
			} else {
				$importer = \Elementor\Plugin::$instance->templates_manager->get_import_images_instance();
				$imported = $importer->import(
					[
						'id'  => $value['id'] ?? '',
						'url' => $value['url'],
					]
				);

				if ( is_array( $imported )
					&& ! empty( $imported['url'] )
					&& false === strpos( (string) $imported['url'], 'elementor/assets/images/placeholder.png' ) ) {
					$value['id']  = $imported['id'] ?? '';
					$value['url'] = $imported['url'];

					if ( $session instanceof ImportSession && $source_id > 0 && absint( $value['id'] ) > 0 ) {
						$this->track_imported_media( $session, $source_id, absint( $value['id'] ), 'created' );
					}
				} elseif ( array_key_exists( 'id', $value ) ) {
					$local_id = $session instanceof ImportSession
						? $this->import_remote_media_attachment( $session, $source_id, $value['url'] )
						: 0;

					if ( $local_id > 0 ) {
						$value['id']  = $local_id;
						$value['url'] = wp_get_attachment_url( $local_id ) ?: $value['url'];
					} else {
						// Avoid resolving a source attachment ID to unrelated local media.
						$value['id'] = '';
						$scheme      = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );

						if ( in_array( $scheme, [ 'http', 'https' ], true ) ) {
							$value['url'] = set_url_scheme( $value['url'], $scheme );
						}
					}
				}
			}
		}

		foreach ( $value as $key => $child ) {
			if ( is_array( $child ) ) {
				$value[ $key ] = $this->import_media_controls( $child, $session );
			}
		}

		return $value;
	}

	/**
	 * Download and sanitize an SVG before adding it to the media library.
	 *
	 * @param string $source_url Remote SVG URL.
	 * @return int
	 */
	protected function import_sanitized_svg_attachment( string $source_url ): int {
		if ( ! class_exists( '\Elementor\Core\Utils\Svg\Svg_Sanitizer' ) ) {
			return 0;
		}

		$response = wp_safe_remote_get(
			set_url_scheme( $source_url, 'https' ),
			[
				'timeout'     => 20,
				'redirection' => 3,
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}

		$body = wp_remote_retrieve_body( $response );

		if ( ! is_string( $body ) || '' === $body || strlen( $body ) > MB_IN_BYTES ) {
			return 0;
		}

		$sanitizer = new \Elementor\Core\Utils\Svg\Svg_Sanitizer();
		$sanitized = $sanitizer->sanitize( $body );

		if ( ! is_string( $sanitized ) || '' === $sanitized ) {
			return 0;
		}

		$filename = sanitize_file_name( wp_basename( (string) wp_parse_url( $source_url, PHP_URL_PATH ) ) );

		if ( '' === $filename || 'svg' !== strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
			$filename = 'directorist-imported-icon.svg';
		}

		$allow_svg = static function ( array $mimes ): array {
			$mimes['svg'] = 'image/svg+xml';

			return $mimes;
		};
		$upload = [];

		add_filter( 'upload_mimes', $allow_svg );

		try {
			$upload = wp_upload_bits( $filename, null, $sanitized );
		} finally {
			remove_filter( 'upload_mimes', $allow_svg );
		}

		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$attachment_id = wp_insert_attachment(
			[
				'post_mime_type' => 'image/svg+xml',
				'post_status'    => 'inherit',
				'post_title'     => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ),
			],
			$upload['file']
		);

		if ( is_wp_error( $attachment_id ) || $attachment_id <= 0 ) {
			wp_delete_file( $upload['file'] );

			return 0;
		}

		update_post_meta( $attachment_id, '_elementor_inline_svg', $sanitized );

		return absint( $attachment_id );
	}

	/**
	 * Read a JSON file from a zip package.
	 *
	 * @param string $package_file Zip package file.
	 * @param string $relative_path Relative file path.
	 * @return array<string,mixed>|WP_Error
	 */
	protected function read_zip_json_file( string $package_file, string $relative_path ) {
		if ( ! class_exists( ZipArchive::class ) ) {
			return new WP_Error( 'directorist_elementor_zip_missing', __( 'The PHP ZipArchive extension is required to import Directorist Elementor website packages.', 'directorist-elementor' ) );
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $package_file ) ) {
			return new WP_Error( 'directorist_elementor_zip_open_failed', __( 'Could not open the Directorist Elementor website package.', 'directorist-elementor' ) );
		}

		$json = $zip->getFromName( $relative_path );
		$zip->close();

		if ( ! is_string( $json ) ) {
			return new WP_Error( 'directorist_elementor_zip_json_missing', __( 'The requested package file is missing.', 'directorist-elementor' ) );
		}

		$data = json_decode( $json, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'directorist_elementor_zip_json_invalid', __( 'The requested package file is not valid JSON.', 'directorist-elementor' ) );
		}

		return $data;
	}

	/**
	 * Read manifest.json directly from a zip package.
	 *
	 * @param string $package_file Zip package file.
	 * @return array<string,mixed>|WP_Error
	 */
	protected function read_zip_manifest( string $package_file ) {
		if ( ! class_exists( ZipArchive::class ) ) {
			return new WP_Error( 'directorist_elementor_zip_missing', __( 'The PHP ZipArchive extension is required to import Directorist Elementor website packages.', 'directorist-elementor' ) );
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $package_file ) ) {
			return new WP_Error( 'directorist_elementor_zip_open_failed', __( 'Could not open the Directorist Elementor website package.', 'directorist-elementor' ) );
		}

		$manifest_json = $zip->getFromName( 'manifest.json' );
		$zip->close();

		if ( ! is_string( $manifest_json ) ) {
			return new WP_Error( 'directorist_elementor_manifest_missing', __( 'The package manifest is missing.', 'directorist-elementor' ) );
		}

		$manifest = json_decode( $manifest_json, true );

		if ( ! is_array( $manifest ) ) {
			return new WP_Error( 'directorist_elementor_manifest_invalid', __( 'The package manifest is not valid JSON.', 'directorist-elementor' ) );
		}

		return $manifest;
	}

	/**
	 * Replace manifest.json inside a temporary downloaded zip package.
	 *
	 * @param string              $package_file Zip package file.
	 * @param array<string,mixed> $manifest Manifest data.
	 * @return true|WP_Error
	 */
	protected function replace_zip_manifest( string $package_file, array $manifest ) {
		if ( ! class_exists( ZipArchive::class ) ) {
			return new WP_Error( 'directorist_elementor_zip_missing', __( 'The PHP ZipArchive extension is required to import Directorist Elementor website packages.', 'directorist-elementor' ) );
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $package_file ) ) {
			return new WP_Error( 'directorist_elementor_zip_open_failed', __( 'Could not open the Directorist Elementor website package.', 'directorist-elementor' ) );
		}

		$zip->deleteName( 'manifest.json' );
		$zip->addFromString( 'manifest.json', wp_json_encode( $manifest ) );
		$zip->close();

		return true;
	}

	/**
	 * Determine whether a manifest should be delegated to Elementor's kit importer.
	 *
	 * @param array<string,mixed> $manifest Manifest.
	 * @param array<string,mixed> $args Import args.
	 * @return bool
	 */
	protected function is_elementor_kit_manifest( array $manifest, array $args = [] ): bool {
		$catalog_item = isset( $args['catalog_item'] ) && is_array( $args['catalog_item'] ) ? $args['catalog_item'] : [];

		return (
			! empty( $manifest['templates'] ) &&
			is_array( $manifest['templates'] ) &&
			(
				! empty( $manifest['elementor_version'] ) ||
				! empty( $manifest['directorist'] ) ||
				'elementor_kit' === sanitize_key( (string) ( $catalog_item['import_format'] ?? '' ) )
			)
		);
	}

	/**
	 * Clear Elementor cache metadata and generated CSS for one post.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	protected function clear_elementor_cache_for_post( int $post_id ): void {
		delete_post_meta( $post_id, '_elementor_element_cache' );

		if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
			$css_file = new \Elementor\Core\Files\CSS\Post( $post_id );

			if ( method_exists( $css_file, 'delete' ) ) {
				$css_file->delete();
			}
		}
	}

	/**
	 * Allow Elementor media imports from the plugin-controlled catalog host.
	 *
	 * Elementor's media importer intentionally uses wp_safe_remote_get(). That
	 * blocks local development hosts such as templates.test unless the host is
	 * explicitly trusted for the current import.
	 *
	 * @return callable
	 */
	protected function get_safe_remote_host_filter(): callable {
		$trusted_hosts = CatalogClient::get_instance()->get_trusted_hosts();

		return static function ( bool $external, string $host ) use ( $trusted_hosts ): bool {
			$host = strtolower( trim( $host ) );

			foreach ( $trusted_hosts as $trusted_host ) {
				$trusted_host = strtolower( trim( (string) $trusted_host ) );

				if ( '' === $trusted_host ) {
					continue;
				}

				if ( $host === $trusted_host || ( str_starts_with( $trusted_host, '*.' ) && str_ends_with( $host, substr( $trusted_host, 1 ) ) ) ) {
					return true;
				}
			}

			return $external;
		};
	}

	/**
	 * Create a temporary package extraction directory under uploads.
	 *
	 * @return string|WP_Error
	 */
	protected function create_temp_directory() {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return new WP_Error( 'directorist_elementor_uploads_unavailable', __( 'The WordPress uploads directory is not writable.', 'directorist-elementor' ) );
		}

		$base = trailingslashit( $uploads['basedir'] ) . 'directorist-elementor-template-imports';

		if ( ! wp_mkdir_p( $base ) ) {
			return new WP_Error( 'directorist_elementor_import_temp_failed', __( 'Could not create the Directorist template import directory.', 'directorist-elementor' ) );
		}

		$dir = trailingslashit( $base ) . wp_generate_uuid4();

		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'directorist_elementor_import_session_temp_failed', __( 'Could not create the Directorist template import session directory.', 'directorist-elementor' ) );
		}

		return $dir;
	}

	/**
	 * Unzip package.
	 *
	 * @param string $package_file Package file.
	 * @param string $package_dir Destination directory.
	 * @return true|WP_Error
	 */
	protected function unzip_package( string $package_file, string $package_dir ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		global $wp_filesystem;

		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}

		$result = unzip_file( $package_file, $package_dir );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Delete temporary file.
	 *
	 * @param string $file File path.
	 * @return void
	 */
	protected function cleanup_file( string $file ): void {
		if ( '' !== $file && file_exists( $file ) ) {
			@unlink( $file );
		}
	}

	/**
	 * Delete temporary directory recursively.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	protected function cleanup_directory( string $dir ): void {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $file_info ) {
			if ( $file_info->isDir() ) {
				@rmdir( $file_info->getPathname() );
			} else {
				@unlink( $file_info->getPathname() );
			}
		}

		@rmdir( $dir );
	}
}
