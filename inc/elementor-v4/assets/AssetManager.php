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
				'.directorist-elementor-loop{display:grid;gap:12px}',
				'.directorist-elementor-loop__inner{display:grid;gap:18px;padding:4px;min-height:72px}',
				'.directorist-elementor-loop__state,.directorist-elementor-card-template__state{padding:0;border:0;background:none}',
				'.directorist-elementor-loop__notice,.directorist-elementor-card-template__notice{margin:0 0 8px;font-size:12px;color:#50575e}',
				'.directorist-elementor-loop__results-meta{margin:0 0 10px;font-size:11px;text-transform:uppercase;letter-spacing:.03em;color:#3858e9}',
				'.directorist-elementor-loop--loading{opacity:.65;pointer-events:none;transition:opacity .15s ease}',
				'.directorist-elementor-card-template__active-view{margin:0 0 10px;font-size:11px;font-weight:600;text-transform:uppercase;color:#1e1e1e}',
				'.directorist-elementor-loop__scope{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:12px}',
				'.directorist-elementor-loop__directory-tabs,.directorist-elementor-loop__view-tabs{display:inline-flex;flex-wrap:wrap;align-items:center;gap:8px}',
				'.directorist-elementor-loop__view-tabs{padding-left:10px;border-left:1px solid #dbe3eb}',
				'.directorist-elementor-loop__scope-button{appearance:none;display:inline-flex;align-items:center;justify-content:center;border:1px solid #cbd5e1;border-radius:999px;background:#fff;color:#0f172a;font-size:12px;line-height:1;padding:9px 12px;cursor:pointer;transition:all .15s ease}',
				'.directorist-elementor-loop__scope-button:hover{border-color:#94a3b8;background:#f8fafc}',
				'.directorist-elementor-loop__scope-button.is-active{border-color:#0f172a;background:#0f172a;color:#fff}',
				'.directorist-elementor-loop__scope-button--view{width:36px;height:36px;padding:0;font-size:15px}',
				'.directorist-elementor-loop__scope-button--view i{display:block;line-height:1}',
				'.directorist-elementor-loop .directorist-elementor-loop__cards.directorist-archive-items{display:grid;grid-template-columns:repeat(var(--dgbi-loop-columns,3),minmax(0,1fr));gap:var(--dgbi-loop-gap,20px)}',
				'.directorist-elementor-loop--list .directorist-elementor-loop__cards.directorist-archive-items,.directorist-elementor-loop--map .directorist-elementor-loop__cards.directorist-archive-items{grid-template-columns:minmax(0,1fr)}',
				'.directorist-elementor-loop__map{display:grid;gap:18px}',
				'.directorist-elementor-loop__item{min-width:0}',
				'.directorist-elementor-loop-utility{min-width:0}',
				'.directorist-elementor-listings-search,.directorist-elementor-listings-header,.directorist-elementor-listings-filters,.directorist-elementor-listings-pagination{min-width:0}',
				'.directorist-elementor-listings-pagination__inner--infinite{display:flex;align-items:center;gap:12px}',
				'.directorist-elementor-listings-pagination__loading-template[hidden]{display:none!important}',
				'.directorist-elementor-listings-pagination__loading-template{font-size:13px;color:#50575e}',
				'.directorist-elementor-listings-pagination__loading-preview{font-size:13px;color:#50575e}',
				'.directorist-elementor-listings-pagination--infinite_scroll.is-loading .directorist-elementor-listings-pagination__loading-template{display:inline-flex;align-items:center;gap:10px}',
				'.directorist-elementor-listings-pagination--infinite_scroll.is-loading .directorist-elementor-pagination__infinite-button{opacity:.6;pointer-events:none}',
				'.directorist-elementor-listings-pagination__preview-prev,.directorist-elementor-listings-pagination__preview-next{display:inline-flex;align-items:center;justify-content:center}',
				'.directorist-elementor-listings-filters .directorist-gbi-filters-mobile-overlay{display:none}',
				'@media only screen and (max-width:767px){.directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating .directorist-gbi-filters-mobile-overlay{display:block;position:fixed;inset:0;border:0;padding:0;margin:0;background:rgba(0,0,0,.35);opacity:0;visibility:hidden;pointer-events:none;transition:opacity .25s ease,visibility .25s ease;z-index:9998}.directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating .directorist-search-form__box{position:fixed;left:0;top:0;width:min(360px,92vw);height:100svh;max-height:100svh;overflow-y:auto;opacity:0;visibility:hidden;pointer-events:none;transform:translateX(-100%);transition:transform .3s ease,opacity .25s ease,visibility .25s ease;z-index:9999;background-color:var(--directorist-color-white,#fff)}.directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating.is-mobile-floating-open .directorist-gbi-filters-mobile-overlay{opacity:1;visibility:visible;pointer-events:auto}.directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating.is-mobile-floating-open .directorist-search-form__box{opacity:1;visibility:visible;pointer-events:auto;transform:translateX(0)}}',
				'.directorist-elementor-loop__item>.elementor-element,.directorist-elementor-card-template__content>.elementor-element{min-width:0}',
				'.directorist-elementor-card-template{display:block;min-width:0}',
				'.directorist-elementor-card-template--editor{display:flex;flex-direction:column;gap:12px;padding:8px;border:1px dashed #dcdcde;background:none;box-shadow:none}',
				'.directorist-elementor-card-template--preview{padding:10px}',
				'.directorist-elementor-card-template__preview-surface{min-width:0}',
				'.directorist-elementor-card-template__preview-loading{min-height:120px;display:grid;align-content:center}',
				'.directorist-elementor-card-template__branches{display:grid;gap:12px}',
				'.directorist-elementor-card-template__branches--storage{display:none!important}',
				'.directorist-elementor-card-template__branch{position:relative;display:grid;gap:10px;padding:10px;border:1px solid #dcdcde;border-radius:4px;background:#fff;min-width:0;overflow:hidden}',
				'.directorist-elementor-card-template--editor .directorist-elementor-card-template__branch.is-inactive{display:none}',
				'.directorist-elementor-card-template--editor .directorist-elementor-card-template__branch.is-active{border-color:#3858e9;box-shadow:0 0 0 1px #3858e9}',
				'.directorist-elementor-card-template__branch-header{display:flex;justify-content:space-between;gap:12px;align-items:center;padding-bottom:8px;border-bottom:1px solid #dcdcde}',
				'.directorist-elementor-card-template__branch-label{font-weight:600;color:#0f172a}',
				'.directorist-elementor-card-template__branch-meta{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#50575e}',
				'.directorist-elementor-card-template__branch-canvas{display:flex;flex-direction:column;gap:12px;min-height:72px}',
				'.directorist-elementor-card-template__content{min-width:0}',
				'.directorist-elementor-card-template__preview-cards{display:grid;grid-template-columns:repeat(var(--dgbi-loop-columns,3),minmax(0,1fr));gap:var(--dgbi-loop-gap,20px)}',
				'.directorist-elementor-card-template__preview-cards--list,.directorist-elementor-card-template__preview-cards--map{grid-template-columns:minmax(0,1fr)}',
				'.directorist-elementor-card-template__preview-card{position:relative;display:flex;flex-direction:column;gap:12px;padding:14px;border:1px solid #dcdcde;border-radius:12px;background:#fff;min-width:0;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04)}',
				'.directorist-elementor-card-template__preview-cards--map .directorist-elementor-card-template__preview-card{max-width:420px}',
				'.directorist-elementor-related-listings{display:grid;gap:12px;min-width:0}',
				'.directorist-elementor-related-listings__state{padding:0;border:0;background:none}',
				'.directorist-elementor-related-listings__preview-surface{min-width:0}',
				'.directorist-elementor-related-listings__preview-loading{min-height:120px;display:grid;align-content:center}',
				'.directorist-elementor-related-listings__template-storage{display:none!important}',
				'.directorist-elementor-related-listings__template-canvas{display:flex;flex-direction:column;gap:12px;min-height:72px}',
				'.directorist-elementor-related-listings__preview-items{display:grid;grid-template-columns:repeat(var(--dgbi-related-columns,3),minmax(0,1fr));gap:var(--dgbi-loop-gap,20px)}',
				'.directorist-elementor-related-listings__preview-item{position:relative;display:flex;flex-direction:column;gap:12px;padding:14px;border:1px solid #dcdcde;border-radius:12px;background:#fff;min-width:0;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04)}',
				'.directorist-elementor-related-listings__content{min-width:0}',
				'.directorist-elementor-related-listings__fallback-card{display:grid;gap:12px;min-width:0}',
				'.directorist-elementor-listing-card-thumbnail__link{display:block}',
				'.directorist-elementor-listing-card-thumbnail__image{display:block;width:100%;height:220px;object-fit:cover;border-radius:10px;background:#eef2f7}',
				'.directorist-elementor-listing-card-images-slider{min-width:0}',
				'.directorist-elementor-listing-card-images-slider__image{display:block;width:100%;height:240px;object-fit:cover;border-radius:10px;background:#eef2f7}',
				'.directorist-elementor-listing-card-images-slider__single-link,.directorist-elementor-listing-card-images-slider__slide-link{display:block}',
				'.directorist-elementor-listing-card-title{margin:0}',
				'.directorist-elementor-listing-card-title__text{margin:0;font-size:20px;line-height:1.25}',
				'.directorist-elementor-listing-card-title__link{text-decoration:none;color:inherit}',
				'.directorist-elementor-listing-card-location{color:#4b5563;font-size:14px}',
				'.directorist-elementor-listing-card-location__label{font-weight:600}',
				'.directorist-elementor-listing-card-field{display:flex;align-items:center;gap:8px;min-width:0;color:#4b5563;font-size:14px}',
				'.directorist-elementor-listing-card-field__icon{display:inline-flex;align-items:center;justify-content:center;line-height:1;flex:0 0 auto}',
				'.directorist-elementor-listing-card-field__icon i,.directorist-elementor-listing-card-field__icon svg{display:block}',
				'.directorist-elementor-listing-card-field__label{font-weight:600;flex:0 0 auto}',
				'.directorist-elementor-listing-card-field__value{min-width:0}',
				'.directorist-elementor-listing-card-field__link{text-decoration:none;color:inherit}',
				'.directorist-elementor-custom-color-swatch{display:inline-block;width:14px;height:14px;border-radius:999px;vertical-align:middle;margin-right:8px;border:1px solid rgba(15,23,42,.12)}',
				'.directorist-elementor-custom-color-value{vertical-align:middle}',
				'.directorist-elementor-custom-file-link{text-decoration:none;color:inherit}',
				'.directorist-elementor-listing-card-badge{display:flex;align-items:center}',
				'.directorist-elementor-listing-card-badge span{display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:600;line-height:1;padding:6px 10px;border-radius:999px;background:#0f172a;color:#fff}',
				'.directorist-elementor-listing-card-user-avatar__image{display:block;width:72px;height:72px;border-radius:999px;object-fit:cover;background:#eef2f7}',
				'.directorist-elementor-listing-card-rating{display:flex;align-items:center;gap:8px;color:#4b5563;font-size:14px}',
				'.directorist-elementor-listing-card-rating__stars{color:#f59e0b;letter-spacing:.12em}',
				'.directorist-elementor-single-action{display:flex;align-items:flex-start}',
				'.directorist-elementor-single-action .directorist-single-listing-action{display:inline-flex;align-items:center;gap:8px}',
				'.directorist-elementor-single-action__icon{display:inline-flex;align-items:center;justify-content:center;line-height:1}',
				'.directorist-elementor-single-action__icon i,.directorist-elementor-single-action__icon svg{display:block}',
				'svg.directorist-elementor-single-action__icon{width:1em;height:1em;fill:currentColor}',
				'.directorist-elementor-single-action--share .directorist-social-links__item a{display:inline-flex;align-items:center;gap:8px}',
				'.directorist-elementor-single-action--share .directorist-social-links__item a i{font-size:16px;line-height:1;flex:0 0 auto}',
				'.directorist-elementor-single-action--share .directorist-social-links__item a svg{width:16px;height:16px;fill:currentColor;flex:0 0 auto}',
				'.directorist-gbi-share-view-inline{display:flex;align-items:flex-start;gap:12px;flex-wrap:wrap}',
				'.directorist-gbi-share-view-inline .directorist-social-share-links{position:static;display:flex;gap:10px;opacity:1;visibility:visible;transform:none}',
				'.directorist-gbi-share-view-block{display:grid;gap:12px}',
				'.directorist-gbi-share-view-block .directorist-social-share-links{position:static;display:grid;gap:8px;opacity:1;visibility:visible;transform:none}',
				'.directorist-elementor-extension{padding:14px;border:1px solid #e5e7eb;border-radius:8px;background:#fff}',
				'.directorist-elementor-extension__header{margin:0 0 10px}',
				'.directorist-elementor-extension__title{margin:0;font-size:18px;display:flex;align-items:center;gap:8px}',
				'.directorist-elementor-extension__icon{display:inline-flex;align-items:center;justify-content:center;line-height:1}',
				'.directorist-elementor-extension__icon i,.directorist-elementor-extension__icon svg{display:block}',
				'.directorist-elementor-taxonomy-widget{position:relative}',
				'.directorist-elementor-taxonomy-widget .directorist-type-nav__link svg.e-font-icon-svg{width:1em;height:1em;vertical-align:middle;fill:currentColor;margin-right:.3em}',
				'.directorist-elementor-taxonomy-widget .directorist-type-nav__link .directorist-icon-mask{margin-right:.3em}',
				'.directorist-gbi-taxonomy-hide-image .directorist-categories__single{background-image:none!important}',
				'.directorist-gbi-taxonomy-hide-image .directorist-categories__single__img,.directorist-gbi-taxonomy-hide-image .directorist-categories__single--image,.directorist-gbi-taxonomy-hide-image .directorist-location__single__img{display:none!important}',
				'.directorist-gbi-taxonomy-hide-icon .directorist-categories__single__icon,.directorist-gbi-taxonomy-hide-icon .directorist-taxonomy-list__icon{display:none!important}',
				'.directorist-gbi-taxonomy-show-description .directorist-categories__single__desc,.directorist-gbi-taxonomy-show-description .directorist-location__single__desc{display:block}',
				'.directorist-gbi-taxonomy-slider{position:relative;overflow:hidden}',
				'.directorist-gbi-taxonomy-slider__navigation{position:absolute;top:50%;left:0;right:0;z-index:10;pointer-events:none;display:flex;justify-content:space-between;transform:translateY(-50%);padding:0 8px}',
				'.directorist-gbi-taxonomy-slider__arrow{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.9);color:#1e1e1e;font-size:20px;cursor:pointer;pointer-events:auto;box-shadow:0 1px 3px rgba(0,0,0,.12);transition:background .15s,color .15s}',
				'.directorist-gbi-taxonomy-slider__arrow:hover{background:#fff;color:#3858e9}',
				'.directorist-gbi-taxonomy-slider__pagination{display:flex;justify-content:center;gap:6px;padding:12px 0 0}',
				'.directorist-gbi-taxonomy-slider__pagination .swiper-pagination-bullet{width:8px;height:8px;border-radius:50%;background:#cbd5e1;cursor:pointer;transition:background .15s}',
				'.directorist-gbi-taxonomy-slider__pagination .swiper-pagination-bullet-active{background:#3858e9}',
				'.directorist-gbi-related-slider{position:relative;overflow:hidden}',
				'.directorist-gbi-related-slider .directorist-swiper__navigation{position:absolute;top:50%;left:0;right:0;z-index:10;pointer-events:none;display:flex;justify-content:space-between;transform:translateY(-50%);padding:0 8px}',
				'.directorist-swiper__nav--prev-related,.directorist-swiper__nav--next-related{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.9);color:#1e1e1e;font-size:20px;cursor:pointer;pointer-events:auto;box-shadow:0 1px 3px rgba(0,0,0,.12);transition:background .15s,color .15s}',
				'.directorist-swiper__nav--prev-related:hover,.directorist-swiper__nav--next-related:hover{background:#fff;color:#3858e9}',
				'.directorist-swiper__pagination--related{display:flex;justify-content:center;gap:6px;padding:12px 0 0}',
				'.directorist-swiper__pagination--related .swiper-pagination-bullet{width:8px;height:8px;border-radius:50%;background:#cbd5e1;opacity:.35;cursor:pointer;transition:background .15s,opacity .15s}',
				'.directorist-swiper__pagination--related .swiper-pagination-bullet-active{background:#3858e9;opacity:1}',
				'.directorist-gbi-related-navigation--hidden,.directorist-gbi-related-pagination--hidden{display:none!important}',
				'.directorist-gbi-related-card{height:100%}',
				'.directorist-gbi-related-grid{display:flex;flex-wrap:wrap;margin:-12px}',
				'.directorist-gbi-related-grid>[class*="directorist-col-"]{padding:12px;box-sizing:border-box}',
				'.directorist-gbi-related-pagination{display:flex;justify-content:center;margin-top:16px}',
				'.directorist-gbi-related-pagination__list{display:flex;gap:8px;list-style:none;margin:0;padding:0}',
				'.directorist-gbi-related-pagination__button{appearance:none;display:inline-flex;align-items:center;justify-content:center;min-width:36px;height:36px;padding:6px 12px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#0f172a;font-size:14px;cursor:pointer;transition:all .15s}',
				'.directorist-gbi-related-pagination__button:hover{border-color:#94a3b8;background:#f8fafc}',
				'.directorist-gbi-related-pagination__button.is-active{border-color:#3858e9;background:#3858e9;color:#fff}',
				'.directorist-gbi-related-display-slider .directorist-elementor-related-listings__preview-items{display:none}',
				'.directorist-gbi-related-display-pagination .directorist-elementor-related-listings__preview-items{display:none}',
				'.directorist-elementor-panel-hidden{display:none!important}',
				'#elementor-panel .elementor-control-share_vendors .select2-selection--multiple{min-height:35px}',
				'#elementor-panel .elementor-control-share_vendors .select2-selection--multiple .select2-selection__choice{display:inline-flex;align-items:center;padding:2px 6px}',
				'#elementor-panel .elementor-control-share_vendors .select2-selection--multiple .select2-selection__choice__remove{display:inline-flex;align-items:center;justify-content:center;margin:0 3px 0 0;padding:0;background:transparent;border:0;box-shadow:none;color:inherit;line-height:1;font-size:inherit;cursor:pointer;appearance:none;-webkit-appearance:none}',
				'#elementor-panel .elementor-control-share_vendors .select2-selection--multiple .select2-selection__choice__remove:hover,#elementor-panel .elementor-control-share_vendors .select2-selection--multiple .select2-selection__choice__remove:focus{background:transparent;border:0;box-shadow:none;color:inherit;outline:none}',
				'#elementor-navigator .directorist-elementor-navigator-card-template>.elementor-navigator__elements>.directorist-elementor-navigator-bridge>.elementor-navigator__item{display:none!important}',
				'#elementor-navigator .directorist-elementor-navigator-card-template>.elementor-navigator__elements>.directorist-elementor-navigator-bridge>.elementor-navigator__elements{display:block!important;border:0!important}',
				'#elementor-navigator .directorist-elementor-navigator-card-template>.elementor-navigator__elements>.directorist-elementor-navigator-bridge>.elementor-navigator__elements>.elementor-empty-view{padding:0 0 10px}',
				'#elementor-navigator .directorist-elementor-navigator-related-listings>.elementor-navigator__elements>.directorist-elementor-navigator-bridge>.elementor-navigator__item{display:none!important}',
				'#elementor-navigator .directorist-elementor-navigator-related-listings>.elementor-navigator__elements>.directorist-elementor-navigator-bridge>.elementor-navigator__elements{display:block!important;border:0!important}',
				'#elementor-navigator .directorist-elementor-navigator-related-listings>.elementor-navigator__elements>.directorist-elementor-navigator-bridge>.elementor-navigator__elements>.elementor-empty-view{padding:0 0 10px}',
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
