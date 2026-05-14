/**
 * Directorist Elementor — Taxonomy Slider (Swiper)
 *
 * Initializes Swiper sliders for All Categories / All Locations widgets
 * when display_mode is set to "slider". Mirrors the Gutenberg integration's
 * taxonomy-slider behavior for feature parity.
 *
 * @package DirectoristElementor
 */
(function () {
  "use strict";

  var SLIDER_SELECTOR = ".directorist-gbi-taxonomy-slider";
  var RETRY_DELAY = 160;
  var MAX_RETRIES = 40;

  var SUPPORTED_EFFECTS = [
    "slide", "fade", "grid", "thumb", "creative",
    "cards", "cube", "flip", "coverflow",
  ];

  var SINGLE_SLIDE_EFFECTS = {
    fade: true,
    cube: true,
    flip: true,
    cards: true,
    creative: true,
  };

  var pendingScriptLoads = {};
  var pendingStyleLoads = {};
  var bootstrapStates = [];
  var bootstrapStateElements = [];

  function getBootstrapState(element) {
    var idx = bootstrapStateElements.indexOf(element);
    if (idx !== -1) {
      return bootstrapStates[idx];
    }
    var state = { timer: 0, retries: 0 };
    bootstrapStateElements.push(element);
    bootstrapStates.push(state);
    return state;
  }

  function parseIntAttr(value, fallback) {
    var parsed = parseInt(value, 10);
    return isFinite(parsed) ? parsed : fallback;
  }

  function parseBoolAttr(value, fallback) {
    if (typeof value !== "string") return !!fallback;
    if (value === "true" || value === "1") return true;
    if (value === "false" || value === "0") return false;
    return !!fallback;
  }

  function parseBreakpoints(value) {
    if (typeof value !== "string" || value === "") return null;
    try {
      var parsed = JSON.parse(value);
      return parsed && typeof parsed === "object" ? parsed : null;
    } catch (e) {
      return null;
    }
  }

  function normalizeEffect(value) {
    var name = String(value || "slide").trim().toLowerCase();
    return SUPPORTED_EFFECTS.indexOf(name) !== -1 ? name : "slide";
  }

  function resolveDirectoristAssetsBase() {
    var candidates = [window, window.parent, window.top];
    for (var i = 0; i < candidates.length; i++) {
      try {
        var url = String((candidates[i] && candidates[i].directorist && candidates[i].directorist.assets_url) || "").trim();
        if (url) return url.replace(/\/+$/, "");
      } catch (e) {
        // cross-origin
      }
    }
    return "";
  }

  function resolveSwiperConstructor() {
    var candidates = [window, window.parent, window.top];
    for (var i = 0; i < candidates.length; i++) {
      try {
        if (candidates[i] && typeof candidates[i].Swiper === "function") {
          if (!window.Swiper) window.Swiper = candidates[i].Swiper;
          return candidates[i].Swiper;
        }
      } catch (e) {
        // cross-origin
      }
    }
    return null;
  }

  function ensureSwiperStyle() {
    var assetsBase = resolveDirectoristAssetsBase();
    if (!assetsBase) return;
    var src = assetsBase + "/vendor-css/swiper.min.css";
    if (pendingStyleLoads[src]) return;

    var existing = document.querySelectorAll('link[rel="stylesheet"]');
    for (var i = 0; i < existing.length; i++) {
      if (existing[i].href === src) return;
    }

    pendingStyleLoads[src] = true;
    var link = document.createElement("link");
    link.rel = "stylesheet";
    link.href = src;
    (document.head || document.body).appendChild(link);
  }

  function ensureSwiperScript() {
    if (resolveSwiperConstructor()) return;
    var assetsBase = resolveDirectoristAssetsBase();
    if (!assetsBase) return;
    var src = assetsBase + "/vendor-js/swiper.min.js";
    if (pendingScriptLoads[src]) return;

    var scripts = document.getElementsByTagName("script");
    for (var i = 0; i < scripts.length; i++) {
      if (scripts[i].src === src) {
        pendingScriptLoads[src] = true;
        return;
      }
    }

    pendingScriptLoads[src] = true;
    var script = document.createElement("script");
    script.src = src;
    script.async = true;
    script.defer = true;
    (document.head || document.body).appendChild(script);
  }

  function resolveCurrentSlidesPerView(base, breakpoints) {
    if (!breakpoints || typeof breakpoints !== "object") return base;
    var vw = window.innerWidth || 0;
    var keys = Object.keys(breakpoints)
      .map(function (k) { return parseInt(k, 10); })
      .filter(function (v) { return isFinite(v); })
      .sort(function (a, b) { return a - b; });

    var result = base;
    for (var i = 0; i < keys.length; i++) {
      if (vw >= keys[i]) {
        var bp = breakpoints[String(keys[i])] || breakpoints[keys[i]];
        var spv = parseInt(bp && bp.slidesPerView, 10);
        if (isFinite(spv) && spv > 0) result = spv;
      }
    }
    return result;
  }

  function destroyInstance(el) {
    var instance = el.__directoristTaxonomySwiper || el.swiper;
    if (instance && typeof instance.destroy === "function") {
      instance.destroy(true, true);
    }
    delete el.__directoristTaxonomySwiper;
    delete el.__directoristTaxonomySwiperConfig;
  }

  function createFallbackConfig(config) {
    var next = {};
    for (var key in config) {
      if (config.hasOwnProperty(key)) next[key] = config[key];
    }
    next.effect = "slide";
    var remove = ["fadeEffect", "cubeEffect", "flipEffect", "coverflowEffect", "creativeEffect", "cardsEffect", "grid"];
    for (var i = 0; i < remove.length; i++) {
      delete next[remove[i]];
    }
    return next;
  }

  function initInstance(el) {
    var SwiperCtor = resolveSwiperConstructor();
    if (typeof SwiperCtor !== "function") return;

    // Destroy non-managed existing instance.
    var existing = el.swiper;
    if (existing && !existing.destroyed) {
      if (el.__directoristTaxonomySwiper !== existing && typeof existing.destroy === "function") {
        existing.destroy(true, true);
      }
    }

    var slides = el.querySelectorAll(".swiper-slide");
    if (slides.length === 0) {
      destroyInstance(el);
      return;
    }

    var ds = el.dataset || {};
    var baseSPV = parseIntAttr(ds.swItems || ds.gbiSlidesPerView, 3);
    var breakpoints = parseBreakpoints(ds.swResponsive || ds.gbiBreakpoints) || {};

    var effect = normalizeEffect(ds.swEffect || ds.gbiEffect);
    var isGrid = effect === "grid";
    var isThumb = effect === "thumb";
    var swiperEffect = (isGrid || isThumb) ? "slide" : effect;
    var forceSingle = !!SINGLE_SLIDE_EFFECTS[swiperEffect];
    var gridRows = isGrid ? Math.max(1, parseIntAttr(ds.swGridRows || ds.gbiGridRows, 2)) : 1;

    var effectiveBP = forceSingle ? {} : breakpoints;
    var effectiveSPV = forceSingle ? 1 : baseSPV;
    var effectiveSPG = forceSingle ? 1 : Math.max(1, parseIntAttr(ds.swPerslide, 1));

    var pauseOnHover = parseBoolAttr(ds.swPauseOnHover || ds.gbiPauseOnHover, true);
    var currentSPV = resolveCurrentSlidesPerView(effectiveSPV, effectiveBP);
    var visibleCount = currentSPV * Math.max(1, gridRows);

    var showArrows = parseBoolAttr(ds.gbiShowArrows, true);
    var showDots = parseBoolAttr(ds.gbiShowDots, true);

    var loopByAttr = parseBoolAttr(ds.swLoop, true);
    var loopEnabled = loopByAttr && slides.length > visibleCount && !isGrid;

    var speed = Math.max(100, parseIntAttr(ds.swSpeed || ds.gbiTransitionSpeed, 500));
    var delay = Math.max(100, parseIntAttr(ds.swDelay || ds.gbiDelay, speed));
    var autoplay = parseBoolAttr(ds.swAutoplay || ds.gbiAutoplay, false);

    var nextEl = el.querySelector(".directorist-swiper__nav--next-listing");
    var prevEl = el.querySelector(".directorist-swiper__nav--prev-listing");
    var paginationEl = el.querySelector(".directorist-gbi-taxonomy-slider__pagination");

    var spaceBetween = parseIntAttr(ds.swMargin || ds.gbiSpaceBetween, 16);

    var configSig = JSON.stringify({
      slideCount: slides.length,
      slidesPerView: effectiveSPV,
      spaceBetween: spaceBetween,
      slidesPerGroup: effectiveSPG,
      gridRows: gridRows,
      requestedEffect: effect,
      resolvedEffect: swiperEffect,
      loop: loopEnabled,
      transitionSpeed: speed,
      autoplayDelay: delay,
      breakpoints: effectiveBP,
      nextEl: !!nextEl,
      prevEl: !!prevEl,
      paginationEl: !!paginationEl && showDots,
      shouldAutoplay: autoplay,
      pauseOnHover: pauseOnHover,
    });

    var prev = el.__directoristTaxonomySwiper;
    if (prev && !prev.destroyed) {
      if (el.__directoristTaxonomySwiperConfig === configSig) {
        if (typeof prev.update === "function") prev.update();
        return;
      }
      prev.destroy(true, true);
    }

    var config = {
      slidesPerView: effectiveSPV,
      spaceBetween: spaceBetween,
      loop: loopEnabled,
      slidesPerGroup: effectiveSPG,
      speed: speed,
      breakpoints: effectiveBP,
      effect: swiperEffect,
      watchOverflow: true,
      observer: true,
      observeParents: true,
      allowTouchMove: true,
      simulateTouch: true,
      preventClicks: false,
      preventClicksPropagation: false,
    };

    if (isGrid) {
      config.grid = { rows: gridRows, fill: "row" };
    }

    if (isThumb) {
      config.watchSlidesProgress = true;
      config.slideToClickedSlide = true;
      config.freeMode = true;
      config.spaceBetween = Math.min(12, config.spaceBetween);
    }

    if (showArrows && (nextEl || prevEl)) {
      config.navigation = { nextEl: nextEl, prevEl: prevEl };
    }

    if (showDots && paginationEl) {
      config.pagination = { el: paginationEl, type: "bullets", clickable: true };
    }

    if (autoplay) {
      config.autoplay = {
        delay: delay,
        disableOnInteraction: false,
        pauseOnMouseEnter: pauseOnHover,
      };
    }

    if (swiperEffect === "fade") {
      config.fadeEffect = { crossFade: true };
    }
    if (swiperEffect === "cube") {
      config.cubeEffect = { shadow: true, slideShadows: true, shadowOffset: 20, shadowScale: 0.94 };
    }
    if (swiperEffect === "flip") {
      config.flipEffect = { slideShadows: true, limitRotation: true };
    }
    if (swiperEffect === "coverflow") {
      config.coverflowEffect = { rotate: 35, stretch: 0, depth: 120, modifier: 1, slideShadows: true };
      config.centeredSlides = true;
    }
    if (swiperEffect === "creative") {
      config.creativeEffect = {
        prev: { shadow: true, translate: [0, 0, -400] },
        next: { translate: ["100%", 0, 0] },
      };
    }
    if (swiperEffect === "cards") {
      config.cardsEffect = { slideShadows: true, rotate: true, perSlideOffset: 8, perSlideRotate: 2 };
    }

    var instance = null;
    try {
      instance = new SwiperCtor(el, config);
    } catch (e) {
      try {
        instance = new SwiperCtor(el, createFallbackConfig(config));
      } catch (e2) {
        return;
      }
    }

    el.__directoristTaxonomySwiper = instance;
    el.__directoristTaxonomySwiperConfig = configSig;

    if (showDots && paginationEl && instance && instance.pagination) {
      if (typeof instance.pagination.render === "function") instance.pagination.render();
      if (typeof instance.pagination.update === "function") instance.pagination.update();
    }
  }

  function collectSliders(root) {
    var ctx = root || document;
    if (typeof ctx.querySelectorAll !== "function") return [];
    var nodes = ctx.querySelectorAll(SLIDER_SELECTOR);
    var result = [];
    for (var i = 0; i < nodes.length; i++) {
      if (nodes[i].nodeType === 1) result.push(nodes[i]);
    }
    return result;
  }

  function tryInit(root, elements) {
    var sliders = elements || collectSliders(root);
    if (sliders.length === 0) return false;
    var Ctor = resolveSwiperConstructor();
    if (typeof Ctor !== "function") return false;
    for (var i = 0; i < sliders.length; i++) {
      initInstance(sliders[i]);
    }
    return true;
  }

  function scheduleBootstrap(root) {
    var stateEl = root || document;
    var state = getBootstrapState(stateEl);
    if (state.timer) {
      clearTimeout(state.timer);
      state.timer = 0;
    }
    if (state.retries >= MAX_RETRIES) {
      state.retries = 0;
      return;
    }
    state.timer = setTimeout(function () {
      state.timer = 0;
      state.retries++;
      var sliders = collectSliders(root);
      if (sliders.length === 0) {
        state.retries = 0;
        return;
      }
      ensureSwiperStyle();
      ensureSwiperScript();
      if (tryInit(root, sliders)) {
        state.retries = 0;
        return;
      }
      scheduleBootstrap(root);
    }, RETRY_DELAY);
  }

  function initAll(root) {
    var sliders = collectSliders(root);
    if (sliders.length === 0) return;
    ensureSwiperStyle();
    ensureSwiperScript();
    if (tryInit(root, sliders)) return;
    scheduleBootstrap(root);
  }

  function destroyAll(root) {
    var stateEl = root || document;
    var state = getBootstrapState(stateEl);
    if (state.timer) {
      clearTimeout(state.timer);
      state.timer = 0;
    }
    state.retries = 0;
    var sliders = collectSliders(root);
    for (var i = 0; i < sliders.length; i++) {
      destroyInstance(sliders[i]);
    }
  }

  // ---------------------------------------------------------------------------
  // AJAX directory-type tab switching
  // ---------------------------------------------------------------------------

  var WIDGET_SELECTOR = ".directorist-elementor-taxonomy-widget";
  var TAB_LINK_SELECTOR = ".directorist-type-nav__link";
  var ACTIVE_TAB_CLASS = "directorist-type-nav__list__current";

  function getWidgetContainer(el) {
    while (el) {
      if (el.matches && el.matches(WIDGET_SELECTOR)) return el;
      el = el.parentElement;
    }
    return null;
  }

  function getFrontendConfig() {
    return window.directoristElementorV4Frontend || {};
  }

  var PAGINATION_LINK_SELECTOR = "a.page-numbers[data-page]";

  function getWidgetPayload(widget) {
    var shortcode = widget.getAttribute("data-shortcode") || "";
    if (!shortcode) return null;

    var atts = {};
    try { atts = JSON.parse(widget.getAttribute("data-atts") || "{}"); } catch (err) { atts = {}; }

    var slider = null;
    try { slider = JSON.parse(widget.getAttribute("data-slider") || "null"); } catch (err) { slider = null; }

    var allTabIcon = null;
    try { allTabIcon = JSON.parse(widget.getAttribute("data-all-tab-icon") || "null"); } catch (err) { allTabIcon = null; }

    var template = null;
    try { template = JSON.parse(widget.getAttribute("data-template") || "null"); } catch (err) { template = null; }

    return {
      shortcode: shortcode,
      atts: atts,
      showAllTab: widget.getAttribute("data-show-all-tab") === "true",
      allTabIcon: allTabIcon,
      slider: slider,
      compositionScope: widget.getAttribute("data-composition-scope") || "",
      template: template,
    };
  }

  function fetchTaxonomyContent(widget, payloadOverrides) {
    var config = getFrontendConfig();
    var ajaxUrl = config.ajaxUrl;
    var nonce = config.nonce;
    if (!ajaxUrl || !nonce) return;

    var base = getWidgetPayload(widget);
    if (!base) return;

    var payload = {};
    for (var k in base) { if (base.hasOwnProperty(k)) payload[k] = base[k]; }
    for (var k2 in payloadOverrides) { if (payloadOverrides.hasOwnProperty(k2)) payload[k2] = payloadOverrides[k2]; }

    widget.style.opacity = "0.6";
    widget.style.pointerEvents = "none";

    var formData = new FormData();
    formData.append("action", "directorist_elementor_v4_taxonomy_switch");
    formData.append("nonce", nonce);
    formData.append("payload", JSON.stringify(payload));

    fetch(ajaxUrl, { method: "POST", body: formData, credentials: "same-origin" })
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data && data.success && data.data && data.data.html) {
          widget.innerHTML = data.data.html;
          initAll(widget);
        }
      })
      .catch(function () {})
      .finally(function () {
        widget.style.opacity = "";
        widget.style.pointerEvents = "";
      });
  }

  function handleWidgetClick(e) {
    // Handle tab clicks.
    var tabLink = e.target.closest ? e.target.closest(TAB_LINK_SELECTOR) : null;
    if (tabLink) {
      var widget = getWidgetContainer(tabLink);
      if (!widget) return;

      e.preventDefault();
      e.stopPropagation();

      var directoryType = tabLink.getAttribute("data-listing_type") || "";
      if (!directoryType) return;

      // Mark active tab immediately.
      var tabItems = widget.querySelectorAll(".directorist-type-nav__list > li");
      for (var i = 0; i < tabItems.length; i++) {
        tabItems[i].classList.remove(ACTIVE_TAB_CLASS);
      }
      var clickedLi = tabLink.parentElement;
      if (clickedLi && clickedLi.tagName === "LI") {
        clickedLi.classList.add(ACTIVE_TAB_CLASS);
      }

      // Store active directory type on widget for pagination context.
      widget.setAttribute("data-active-directory-type", directoryType);

      fetchTaxonomyContent(widget, { activeDirectoryType: directoryType });
      return;
    }

    // Handle pagination clicks.
    var pageLink = e.target.closest ? e.target.closest(PAGINATION_LINK_SELECTOR) : null;
    if (pageLink) {
      var pWidget = getWidgetContainer(pageLink);
      if (!pWidget) return;

      e.preventDefault();
      e.stopPropagation();

      var page = parseInt(pageLink.getAttribute("data-page"), 10);
      if (!page || page < 1) return;

      var activeDir = pWidget.getAttribute("data-active-directory-type") || "";

      // Merge page into shortcode atts.
      var base = getWidgetPayload(pWidget);
      if (!base) return;

      var attsWithPage = {};
      for (var ak in base.atts) { if (base.atts.hasOwnProperty(ak)) attsWithPage[ak] = base.atts[ak]; }
      attsWithPage.paged = String(page);

      fetchTaxonomyContent(pWidget, {
        atts: attsWithPage,
        activeDirectoryType: activeDir,
      });
      return;
    }
  }

  function bindWidgetListeners(root) {
    var ctx = root || document;
    var widgets = ctx.matches && ctx.matches(WIDGET_SELECTOR) ? [ctx] : [];
    if (widgets.length === 0 && typeof ctx.querySelectorAll === "function") {
      var found = ctx.querySelectorAll(WIDGET_SELECTOR);
      for (var i = 0; i < found.length; i++) widgets.push(found[i]);
    }

    for (var j = 0; j < widgets.length; j++) {
      var w = widgets[j];
      if (w.__directoristWidgetBound) continue;
      w.__directoristWidgetBound = true;
      w.addEventListener("click", handleWidgetClick);
    }
  }

  // ---------------------------------------------------------------------------
  // Auto-initialize
  // ---------------------------------------------------------------------------

  function bootAll() {
    initAll();
    bindWidgetListeners();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bootAll);
  } else {
    bootAll();
  }

  // Re-initialize after Elementor frontend renders widgets.
  if (typeof jQuery !== "undefined") {
    jQuery(window).on("elementor/frontend/init", function () {
      if (window.elementorFrontend && typeof window.elementorFrontend.hooks !== "undefined") {
        window.elementorFrontend.hooks.addAction("frontend/element_ready/directorist_all_categories.default", function ($el) {
          initAll($el[0]);
          bindWidgetListeners($el[0]);
        });
        window.elementorFrontend.hooks.addAction("frontend/element_ready/directorist_all_locations.default", function ($el) {
          initAll($el[0]);
          bindWidgetListeners($el[0]);
        });
      }
    });
  }

  // Expose for external use.
  window.directoristElementorTaxonomySlider = {
    init: initAll,
    destroy: destroyAll,
    bindWidgets: bindWidgetListeners,
  };
})();
