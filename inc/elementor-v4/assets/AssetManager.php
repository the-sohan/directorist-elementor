<?php
/**
 * Shared Elementor asset manager.
 *
 * @package DirectoristElementor
 */

namespace DirectoristElementor\ElementorV4\Assets;

use DirectoristElementor\Traits\Singleton;

class AssetManager {
	use Singleton;

	/**
	 * Shared CSS used by the scaffold widgets in editor and frontend.
	 *
	 * @return string
	 */
	public static function get_inline_styles(): string {
		return implode(
			'',
			[
				'.directorist-elementor-placeholder{padding:16px;border:1px dashed #9aa3af;border-radius:10px;background:#fff}',
				'.directorist-elementor-placeholder__title{margin:0 0 8px;font-weight:600}',
				'.directorist-elementor-placeholder__meta{margin:8px 0 0;color:#6b7280;font-size:12px}',
				'.directorist-elementor-loop{display:grid;gap:14px}',
				'.directorist-elementor-loop__inner{display:grid;gap:18px;padding:4px;min-height:72px}',
				'.directorist-elementor-loop__state,.directorist-elementor-card-template__state{padding:12px 14px;border:1px solid #dbe3eb;border-radius:10px;background:#f8fafc}',
				'.directorist-elementor-loop__state-title,.directorist-elementor-card-template__state-title{margin:0 0 6px;font-weight:600}',
				'.directorist-elementor-loop__state-meta,.directorist-elementor-card-template__state-meta{margin:0;color:#64748b;font-size:12px}',
				'.directorist-elementor-loop__cards{display:grid;grid-template-columns:repeat(var(--dgbi-loop-columns,3),minmax(0,1fr));gap:var(--dgbi-loop-gap,20px)}',
				'.directorist-elementor-loop--list .directorist-elementor-loop__cards,.directorist-elementor-loop--map .directorist-elementor-loop__cards{grid-template-columns:minmax(0,1fr)}',
				'.directorist-elementor-loop__item{min-width:0}',
				'.directorist-elementor-loop__item>.elementor-element,.directorist-elementor-card-template__content>.elementor-element{min-width:0}',
				'.directorist-elementor-card-template{display:block;min-width:0}',
				'.directorist-elementor-card-template--editor{display:flex;flex-direction:column;gap:14px;padding:16px;border:1px solid #e5e7eb;border-radius:14px;background:#fff;box-shadow:0 8px 24px rgba(15,23,42,.05)}',
				'.directorist-elementor-card-template__branches{display:grid;gap:14px}',
				'.directorist-elementor-card-template__branch{display:grid;gap:12px;padding:14px;border:1px dashed #cbd5e1;border-radius:12px;background:#fcfdff}',
				'.directorist-elementor-card-template__branch-header{display:flex;justify-content:space-between;gap:12px;align-items:center;padding-bottom:8px;border-bottom:1px solid #e2e8f0}',
				'.directorist-elementor-card-template__branch-label{font-weight:600;color:#0f172a}',
				'.directorist-elementor-card-template__branch-meta{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#64748b}',
				'.directorist-elementor-card-template__branch-canvas{display:flex;flex-direction:column;gap:12px;min-height:72px}',
				'.directorist-elementor-card-template__content{min-width:0}',
				'.directorist-elementor-listing-card-thumbnail__link{display:block}',
				'.directorist-elementor-listing-card-thumbnail__image{display:block;width:100%;height:220px;object-fit:cover;border-radius:10px;background:#eef2f7}',
				'.directorist-elementor-listing-card-title{margin:0}',
				'.directorist-elementor-listing-card-title__text{margin:0;font-size:20px;line-height:1.25}',
				'.directorist-elementor-listing-card-title__link{text-decoration:none;color:inherit}',
				'.directorist-elementor-listing-card-location{color:#4b5563;font-size:14px}',
				'.directorist-elementor-listing-card-location__label{font-weight:600}',
				'.directorist-elementor-extension{padding:14px;border:1px solid #e5e7eb;border-radius:8px;background:#fff}',
				'.directorist-elementor-extension__header{margin:0 0 10px}',
				'.directorist-elementor-extension__title{margin:0;font-size:18px}',
				'.directorist-elementor-panel-hidden{display:none!important}',
			]
		);
	}

	/**
	 * Constructor.
	 *
	 * @return void
	 */
	protected function __construct() {
		EditorAssetManager::get_instance();
		FrontendAssetManager::get_instance();
	}
}
