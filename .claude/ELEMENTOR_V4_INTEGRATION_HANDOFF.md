# Directorist Elementor v4 Integration Master Handoff

Updated: 2026-04-01

## 1) Document Intent

This document is a handoff for building and shipping **Elementor v4 integration** inside current working directory.

It is intentionally not a Gutenberg implementation guide. Gutenberg, Directorist core, and extension plugins are referenced only to:

- keep functional parity,
- reuse proven query/render contracts,
- avoid regressions across shared frontend behavior.

If there is a conflict between this document and old Gutenberg-oriented notes, this document wins for Elementor work.

## 2) Scope and Non-Goals

### In scope

- Elementor 4-only integration.
- Full Directorist widget coverage equivalent to existing Gutenberg block surface.
- Composition-first loop card system (directory type + view aware).
- Archive utilities (search/filters/pagination/header) integrated with loop context.
- Single listing widgets (core + extension-driven).
- Extension active/inactive gating and preset field filtering (`submission_form_fields`).
- Editor and frontend parity for data rendering and interactions.

### Out of scope

- Elementor < 4 compatibility layers.
- Legacy Addonskit widget architecture migration.
- Backward data migration from any old Elementor prototype in this plugin.
- Re-implementing Gutenberg design-control UX in Elementor.

## 3) Hard Product Constraints

- Elementor version target is **4.x** only.
- Styling UX must use **Elementor native Style controls**.
- Loop composition must be editable via a **Structure widget** (nested architecture), not static shortcode-only templates.
- Directory and view switching state in editor must not depend on URL/query args.
- Extension widgets must not output when extension plugin is inactive.
- Preset field filtering for directory-specific contexts must align with Directorist schema behavior.
- Multi-instance isolation is mandatory (no cross-instance tab/pagination/slider side effects).

## 4) Baseline Context the Next Agent Must Assume

- Gutenberg integration in this plugin is already deep and provides expected behavior contracts.
- Elementor integration in this plugin does not exist yet as a first-class system.
- Directorist core contains partial/legacy Elementor integration points; reuse references, not architecture.
- Addonskit has many Elementor widgets but is shortcode-centric and not composition-centric.

## 5) Must-Read Reference Map

Read these before coding anything.

### 5.1 This plugin (Gutenberg reference behavior and reusable services)

- `inc/core/Plugin.php`
- `inc/services/BlockRegistryService.php`
- `inc/services/BlockAssetsService.php`
- `inc/services/ContextResolverService.php`
- `inc/services/ExtensionStatusService.php`
- `inc/legacy-block-functions.php`
- `inc/single-listing-block-functions.php`
- `inc/extension-block-functions.php`
- `inc/extension-fields/*.php`
- `src/blocks/listings-loop/render.php`
- `src/blocks/listing-card-template/edit.js`
- `src/blocks/single-listing-related-listings/render.php`
- `src/blocks/all-categories/render.php`
- `src/blocks/all-locations/render.php`
- `src/resources/js/gutenberg/instantSearch.js`
- `src/resources/js/gutenberg/taxonomy-slider.js`
- `src/resources/js/gutenberg/related-listings-slider.js`

### 5.2 Directorist core (query models and single listing data sources)

- `../directorist/includes/model/Listings.php`
- `../directorist/includes/model/SingleListing.php`
- `../directorist/includes/model/ListingForm.php`
- `../directorist/includes/model/SearchForm.php`
- `../directorist/includes/elementor/init.php`

### 5.3 Extension behavior references

- `inc/services/ExtensionStatusService.php` (in this plugin)
- `inc/extension-fields/*.php` (in this plugin)
- Directorist extension plugins in WordPress plugins directory (names start with `directorist-`)
- `submission_form_fields` term meta in directory type taxonomy (used for preset visibility rules)

### 5.4 Elementor v4 API references

- `../elementor/elementor.php` (version check)
- `../elementor/modules/nested-elements/base/widget-nested-base.php`
- `../elementor/modules/nested-elements/controls/control-nested-repeater.php`
- `../elementor/modules/nested-tabs/widgets/nested-tabs.php`

### 5.5 Addonskit references (only for ecosystem awareness)

- `../addonskit-for-elementor/app/Elements/Elements.php`
- `../addonskit-for-elementor/app/Elements/AllListings/AllListings.php`

## 6) Target Architecture (Elementor-Only)

Implement a dedicated module under this plugin.

Suggested structure:

```text
inc/elementor-v4/
  Bootstrap.php
  Compatibility.php
  CategoryRegistrar.php
  WidgetRegistrar.php
  Assets/
    AssetManager.php
    EditorAssetManager.php
    FrontendAssetManager.php
  Context/
    RenderContext.php
    EditorContext.php
    InstanceState.php
  Query/
    QueryArgsBuilder.php
    ListingsQueryService.php
    QueryModeResolver.php
  Composition/
    BranchResolver.php
    StructureSerializer.php
    StructureDefaults.php
  Bridge/
    GutenbergBlockBridge.php
    DirectoristBridge.php
  Ajax/
    LoopAjaxController.php
    RelatedAjaxController.php
    TaxonomyAjaxController.php
  Widgets/
    Base/
      AbstractDirectoristWidget.php
      AbstractLoopAwareWidget.php
      AbstractSingleListingWidget.php
      ControlTraits/*.php
    Loop/
      ListingsLoopWidget.php
      ListingCardTemplateWidget.php
      ListingHeaderWidget.php
      ListingSearchWidget.php
      ListingFiltersWidget.php
      ListingPaginationWidget.php
    Taxonomy/
      AllCategoriesWidget.php
      AllLocationsWidget.php
      AllListingsWidget.php
    Single/
      *.php
    FieldsPreset/
      *.php
    FieldsCustom/
      *.php
    Extensions/
      *.php
```

### 6.1 Bootstrap responsibilities

`Bootstrap.php` should:

- gate by plugin dependencies (Directorist + Elementor),
- hard-gate Elementor major version 4,
- load category + widgets + assets + ajax controllers,
- register diagnostics/admin notices when requirements fail.

### 6.2 Compatibility responsibilities

`Compatibility.php` should:

- check Elementor nested-elements support availability,
- expose a single capability method for other classes,
- provide a fallback strategy message if nested API is not available.

## 7) Composition Model (Core of the System)

This section is the most critical implementation area.

### 7.1 Problem to solve

In Gutenberg, composition is driven by listing loop context + toolbar switches (directory/view). Elementor must offer the same power but through widget settings and nested structure.

### 7.2 Proposed widget pair

- `ListingsLoopWidget` (query source + current directory/view context)
- `ListingCardTemplateWidget` (nested structure composer)

`ListingCardTemplateWidget` should be nested-capable and contain branch definitions that map to editable child containers.

### 7.3 Branch schema

Each branch needs:

- `branch_key` (stable id)
- `directory_type_id` (0 = All)
- `view_type` (`grid`, `list`, `map`)
- `label` (editor readability)
- `is_default` (optional)

### 7.4 Branch resolution algorithm

Given active directory type and view:

1. exact directory + exact view
2. exact directory + grid fallback
3. all directory + exact view
4. all directory + grid fallback
5. first branch
6. hard fallback card markup

### 7.5 How to represent Gutenberg toolbar behavior in Elementor

Elementor equivalent controls in `ListingsLoopWidget`:

- `active_directory_type_id` (editor-only preview resolver, not frontend query arg)
- `active_view_type` (editor-only preview resolver)

These controls drive which `ListingCardTemplateWidget` branch is shown while editing.

Frontend uses runtime query + user interaction state, not editor-preview controls.

### 7.6 Storage strategy

Do not create custom DB tables.

Persist in Elementor document JSON:

- loop widget settings,
- branch metadata in widget settings,
- branch child containers in nested elements.

Example conceptual storage shape:

```json
{
  "widgetType": "directorist_gbi_listing_card_template",
  "settings": {
    "branches": [
      {
        "_id": "b1",
        "branch_key": "b1",
        "directory_type_id": "0",
        "view_type": "grid",
        "label": "All / Grid"
      }
    ]
  },
  "elements": [
    {
      "elType": "container",
      "settings": { "_title": "All / Grid" },
      "elements": [
        { "widgetType": "directorist_gbi_listing_card_title", "settings": {} }
      ]
    }
  ]
}
```

## 8) Render Context and Runtime State Design

Avoid `$GLOBALS` for runtime state.

### 8.1 PHP request-lifecycle state

Use `RenderContext` stack:

- `push_loop_context(instance_id, query_args, active_view, active_directory)`
- `push_listing_context(listing_id, index, directory_type_id)`
- `current_loop_context()`
- `current_listing_context()`
- `pop_listing_context()`
- `pop_loop_context()`

All field widgets read from this context. No widget should infer context from URL query args.

### 8.2 Frontend JS state

Per-instance state maps:

- `Map<instanceId, LoopState>`
- `Map<instanceId, SwiperState>`
- `Map<instanceId, TabState>`
- `Map<instanceId, RequestState>`

Use instance id + block hash to scope actions and avoid cross-widget bleed.

### 8.3 Editor JS state

Use iframe-safe initialization:

- mount observers scoped to widget root,
- do not rely on global document selectors,
- avoid one-time global swiper init assumptions.

## 9) Rendering Flows (Editor and Frontend)

### 9.1 Loop editor flow

1. Editor loads loop widget.
2. Loop widget resolves preview listing ids (small sample set).
3. Active directory/view controls determine branch selection.
4. Card template widget renders selected branch for each preview listing.
5. Field widgets pull listing data from `RenderContext`.
6. Style controls apply through Elementor selectors (native).

### 9.2 Loop frontend flow

1. Loop widget resolves query args and runs Directorist query.
2. For each listing:
   - push listing context,
   - resolve branch,
   - render nested widgets for that branch,
   - pop listing context.
3. Archive utility widgets (search/filter/pagination) post scoped requests by instance id.
4. Response replaces only target loop subtree.
5. Reinitialize dependent scripts (swiper/isotope/map) for that subtree only.

### 9.3 Single listing flow

1. Single listing context resolves current listing id and directory type.
2. Preset/core/extension widgets render with context helpers.
3. Extension widget output is gated by extension active status.
4. Preset field visibility respects directory schema constraints.

### 9.4 Taxonomy widgets flow (all categories/all locations)

1. Render tabs (directories + optional All tab) with per-instance hash.
2. Tab click sends POST with instance hash + directory context + widget settings.
3. Server returns new tab content markup only for that widget instance.
4. Client swaps content and re-runs slider/masonry init for this instance only.

## 10) Query Model and Arg Mapping

Elementor controls must map to Directorist query args (core-compatible naming).

| Elementor setting | Core arg key | Notes |
| --- | --- | --- |
| `query_mode` | internal | `default` or `custom` |
| `query_type` | internal | `regular` or `selective` |
| `directory_type_ids` | `directory_type_ids` | normalized int array |
| `default_directory_type_id` | `default_directory_type` | validate membership |
| `view_type` | `view` | `grid`, `list`, `map` |
| `columns` | `columns` | responsive capable |
| `listings_per_page` | `listings_per_page` | integer |
| `order_by` | `orderby` | core whitelist |
| `order` | `order` | `ASC` or `DESC` |
| `pagination_type` | `pagination_type` | numbered, infinite, slider-specific behavior |
| `featured_only` | `featured_only` | bool |
| `popular_only` | `popular_only` | bool |
| `logged_in_user_only` | `logged_in_user_only` | bool |
| `category_ids` | `category` | normalized |
| `location_ids` | `location` | normalized |
| `tag_ids` | `tag` | normalized |
| `listing_ids` | `ids` | selective mode only |

Default mode should match current template/route query context semantics, same as current Directorist behavior.

## 11) AJAX Contract Blueprint

All dynamic handlers must use POST and include nonce + instance id.

### 11.1 Loop update endpoint

Request:

- `instance_id`
- `query_state`
- `pagination_state`
- `view_state`
- `action_source` (`search`, `filter`, `sort`, `paginate`, `view_switch`)

Response:

- `html` (loop body fragment)
- `pagination_html` (if separated)
- `header_html` (if needed)
- `state` (normalized current page, total pages, counts)

### 11.2 Taxonomy tab endpoint

Request:

- `instance_id`
- `widget_type` (`all_categories`, `all_locations`)
- `active_directory_type_id`
- `settings`

Response:

- `html`
- `active_tab`
- `state`

### 11.3 Related listings endpoint

Request:

- `instance_id`
- `listing_id`
- `mode` (`slider` or `pagination`)
- `page` (pagination mode only)
- settings needed for query

Response:

- `html`
- `state`
- `has_more` (if needed)

## 12) Styling Strategy (Elementor Native Controls Only)

- Use Elementor native `Content`, `Style`, and `Advanced` tabs.
- Do not port Gutenberg design panel controls into Elementor.
- Map selectors to existing Directorist class structure where possible.
- Keep wrapper class conventions stable for script + CSS targeting.

### 12.1 Responsive and hover strategy

- Use Elementor native responsive controls for CSS properties.
- Hover states should apply only where style property makes sense.
- For non-CSS settings (columns/slides), use responsive-capable control values and resolve per breakpoint in runtime JS when necessary.

### 12.2 Selector discipline

Each widget must expose clear selector constants for:

- container,
- primary text,
- icon,
- media,
- actions,
- active states.

Avoid ambiguous selector overlap between neighboring widgets.

## 13) Widget Surface to Implement (Parity Target)

Target parity with existing Gutenberg block surface (organized for Elementor delivery).

### 13.1 Loop root and archive utilities

- Listings Loop
- Listing Card Template (structure/composition owner)
- Listings Header
- Listings Search
- Listings Filters
- Listings Pagination
- All Listings
- All Categories
- All Locations

### 13.2 Loop card preset field widgets

- Address
- Favorite badge
- Featured badge
- New badge
- Popular badge
- Category
- Email
- Fax
- Images slider
- Location
- Phone
- Phone two
- Posted date
- Pricing
- Rating
- Thumbnail
- Title
- User avatar
- View count
- Website
- Zip code

### 13.3 Loop card custom field widgets

- Custom checkbox
- Custom color
- Custom date
- Custom file
- Custom number
- Custom radio
- Custom select
- Custom text
- Custom textarea
- Custom time
- Custom url

### 13.4 Single listing core/others widgets

- Author info
- Back
- Bookmark
- Contact owner form
- Custom content
- Formgent form
- Related listings
- Report
- Review
- Share

### 13.5 Extension widgets

- Booking fields
- Claim fields
- Compare fields
- Directory linking
- FAQ fields
- Gallery fields
- Job manager application form
- Job manager deadline
- Job manager fields
- Job manager job type
- Job manager open position
- Job manager salary
- Live chat fields
- Marketplace fields
- Social fields

## 14) Extension and Preset Rules (Do Not Deviate)

### 14.1 Extension gating

- Use `ExtensionStatusService` equivalent checks.
- If extension inactive:
  - widget should show editor notice (non-fatal),
  - frontend output should be empty or safe fallback wrapper (based on UX decision).

### 14.2 Preset field schema filtering

- Use directory type `submission_form_fields` term meta.
- Directory-scoped template contexts show filtered preset fields.
- Default/global single template context can show all preset fields.

### 14.3 Directory linking special handling

- Editor control: single directory selector.
- Render logic: resolve effective field key and values per selected directory.
- Do not expose low-level generated field-per-directory implementation in UI.

## 15) Composition Storage and Retrieval Details

### 15.1 Persistence source

- Elementor document JSON is the source of truth.
- No duplicate option/meta storage for branch trees.

### 15.2 Serialization helper

`StructureSerializer` should provide:

- normalize branch settings,
- ensure child container order matches branch order,
- remove orphan branch references,
- generate missing stable keys.

### 15.3 Retrieval helper

At render time:

- parse current widget settings,
- build branch registry keyed by `branch_key`,
- map registry to child element ids,
- resolve selected branch from active context.

## 16) Editor UX Blueprint

### 16.1 Listings loop control UX

Content tab:

- query mode switcher (`Default` / `Custom`)
- custom query controls
- directory type controls
- preview directory selector
- preview view selector

Style tab:

- container, loop grid/list/map specific style groups,
- responsive options via Elementor controls.

### 16.2 Structure widget UX

Content tab:

- branch manager repeater (add/remove/reorder)
- branch metadata controls (directory, view, label)
- active branch quick-switch

Style tab:

- only structure-level wrappers (if needed), not per-field styles.

### 16.3 Field widgets UX

- minimal content controls where field behavior requires options,
- full style controls on widget-specific selectors.

## 17) Frontend Interaction System

### 17.1 Instance isolation contract

Every dynamic widget root must include:

- `data-dgbi-instance`
- `data-dgbi-widget`
- `data-dgbi-hash`

All JS queries and events must scope to nearest instance root.

### 17.2 Swiper behavior

- Use same core handles as existing frontend where possible.
- Re-init only changed subtree after AJAX responses.
- Preserve functional options: slides per view, autoplay, arrows, dots, effects.

### 17.3 Masonry behavior

- Load isotope only when masonry mode is active.
- Destroy/rebuild per instance on content replacement.

### 17.4 Pagination behavior

- Numbered mode: update current page and icons correctly.
- Infinite mode: hide numbered UI and show loader UI only when loading.
- Slider mode interactions should not conflict with pagination assumptions.

## 18) Implementation Phases

### Phase 0: Foundation

- create `inc/elementor-v4` module skeleton,
- implement bootstrap/version gating/category registration,
- register asset manager and shared context services.

### Phase 1: Loop + Structure core

- implement `ListingsLoopWidget`,
- implement `ListingCardTemplateWidget` with nested branch storage,
- implement branch resolver and render context stack.

### Phase 2: Loop utilities

- implement listings header/search/filters/pagination widgets,
- wire loop-scoped AJAX update contract,
- ensure editor/frontend parity for utility behavior.

### Phase 3: Preset + custom field widgets

- implement field widget base classes,
- add bridge rendering path to reuse existing backend logic,
- verify per-field style selectors and listing context retrieval.

### Phase 4: Single listing widgets

- implement core single widgets including share/back/bookmark/report/related,
- ensure behavior parity with current frontend actions.

### Phase 5: Extension widgets

- implement all extension widgets with active/inactive gating,
- enforce schema filtering and directory linking rules.

### Phase 6: Standalone archive taxonomy widgets

- implement all categories/all locations/all listings behavior,
- include tabs, slider, masonry, pagination mode handling,
- enforce strict instance hash isolation.

### Phase 7: QA and stabilization

- run automated eval/audit scripts,
- run manual editor/frontend matrix across templates and themes,
- fix all parity and style gaps.

### Phase 8: Release readiness

- freeze widget ids and setting keys,
- finalize docs for maintenance and onboarding.

## 19) QA Plan (Block-by-Block Equivalent, Elementor Edition)

### 19.1 Data fixtures required

- create enough listings per directory type,
- ensure categories/locations have icon/image/description meta,
- seed custom fields values for all custom field types,
- activate/deactivate extension plugins and verify gating behavior.

### 19.2 Validation axes per widget

For each widget:

- renders in editor,
- renders in frontend,
- style controls apply to intended selectors,
- responsive behavior applies correctly,
- settings persist and reload,
- no cross-instance interference,
- no console or PHP notices.

### 19.3 High-risk scenarios

- two loop instances on one page,
- loop + taxonomy widgets together on same page,
- directory-specific single templates,
- extension disabled but widget present in saved template,
- slider + ajax updates + breakpoint changes.

## 20) Known Risks and Mitigations

- Nested API changes in Elementor 4 minors:
  - isolate nested API usage into structure widget and compatibility adapter.
- Query arg drift from Directorist core:
  - centralize mapping in `QueryArgsBuilder` and unit-test it.
- Extension plugin variability:
  - centralize active checks and schema checks in one service layer.
- Frontend state leakage:
  - enforce instance-scoped store and selectors only.

## 21) Definition of Done

Integration is done only when all are true:

- Elementor widgets cover full parity scope listed in this document.
- Loop composition supports directory+view branches in editor and frontend.
- Query behavior matches Directorist core expectations.
- Extension widgets correctly gate by plugin activation.
- Preset field filtering respects directory schema in scoped contexts.
- Dynamic interactions (tabs, slider, pagination, filters) are instance-isolated.
- Editor and frontend outputs are functionally consistent.
- QA matrix is complete with no unresolved critical regressions.

## 22) Immediate Next-Agent Checklist

1. Re-verify Elementor v4 and nested-elements availability in local environment.
2. Scaffold `inc/elementor-v4` with bootstrap, compatibility, and registrars.
3. Build `RenderContext`, `QueryArgsBuilder`, and `BranchResolver` first.
4. Implement Loop + Structure widgets before any field widget.
5. Lock AJAX payload/response contracts early to avoid rework.
6. Add one preset field widget and one extension widget as vertical slices.
7. Expand to full widget catalog after slice parity is proven.

This is the authoritative Elementor integration handoff for this repository.
