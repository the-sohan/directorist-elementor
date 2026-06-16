( function( $, window ) {
	const LOOP_WIDGET = 'directorist_listings_loop';
	const HOME_SEARCH_LOOP_WIDGET = 'directorist_homepage_search_loop';
	const HOME_SEARCH_WIDGET = 'directorist_homepage_search';
	const LOOP_WIDGETS = [ LOOP_WIDGET, HOME_SEARCH_LOOP_WIDGET ];
	const CARD_TEMPLATE_WIDGET = 'directorist_listing_card_template';
	const PRICING_PLANS_WIDGET = 'directorist_pricing_plans';
	const AUTHOR_PROFILE_WIDGET = 'directorist_single_listing_author_profile';
	const RELATED_LISTINGS_WIDGET = 'directorist_single_listing_related_listings';
	const SINGLE_MAP_WIDGET = 'directorist_single_listing_map';
	const ALL_CATEGORIES_WIDGET = 'directorist_all_categories';
	const ALL_LOCATIONS_WIDGET = 'directorist_all_locations';
	const TAXONOMY_COMPOSITION_WIDGETS = [ ALL_CATEGORIES_WIDGET, ALL_LOCATIONS_WIDGET ];
	const LOOP_UTILITY_WIDGETS = [
		HOME_SEARCH_WIDGET,
		'directorist_listings_search',
		'directorist_listings_header',
		'directorist_listings_filters',
		'directorist_listings_pagination',
	];
	const DIRECTORIST_NESTED_WIDGETS = [ CARD_TEMPLATE_WIDGET, RELATED_LISTINGS_WIDGET, SINGLE_MAP_WIDGET, ALL_CATEGORIES_WIDGET, ALL_LOCATIONS_WIDGET ];

	let elementTypesRegistered = false;
	let panelPatchApplied = false;
	let retryTimer = 0;
	let navigatorObserver = null;
	let navigatorSyncQueued = false;
	const branchSyncLocks = new Set();
	const cardWrapperDesignLocks = new Set();
	const trackedCardTemplateContainers = new Map();
	const trackedRelatedListingsContainers = new Map();
	const trackedSingleMapContainers = new Map();
	const trackedTaxonomyCompositionContainers = new Map();
	const previewTimers = new Map();
	const previewRequests = new Map();
	const editorDeviceClasses = [
		'directorist-elementor--device-desktop',
		'directorist-elementor--device-tablet',
		'directorist-elementor--device-mobile',
	];
	const loopViewClasses = [
		'directorist-elementor-loop--grid',
		'directorist-elementor-loop--list',
		'directorist-elementor-loop--map',
	];
	const cardTemplateViewClasses = [
		'directorist-elementor-card-template--grid',
		'directorist-elementor-card-template--list',
		'directorist-elementor-card-template--map',
	];
	const cardWrapperProxyPrefix = 'template_container_';
	const cardWrapperProxyKeys = [
		'template_container_background_background',
		'template_container_background_color',
		'template_container_background_color_stop',
		'template_container_background_color_b',
		'template_container_background_color_b_stop',
		'template_container_background_gradient_type',
		'template_container_background_gradient_angle',
		'template_container_background_gradient_position',
		'template_container_background_image',
		'template_container_background_position',
		'template_container_background_attachment',
		'template_container_background_repeat',
		'template_container_background_size',
		'template_container_border_border',
		'template_container_border_width',
		'template_container_border_width_tablet',
		'template_container_border_width_mobile',
		'template_container_border_color',
		'template_container_box_shadow_box_shadow_type',
		'template_container_box_shadow_box_shadow_horizontal',
		'template_container_box_shadow_box_shadow_vertical',
		'template_container_box_shadow_box_shadow_blur',
		'template_container_box_shadow_box_shadow_spread',
		'template_container_box_shadow_box_shadow_color',
		'template_container_box_shadow_box_shadow_position',
		'template_container_padding',
		'template_container_padding_tablet',
		'template_container_padding_mobile',
		'template_container_border_radius',
		'template_container_border_radius_tablet',
		'template_container_border_radius_mobile',
		'template_container_min_height',
		'template_container_min_height_tablet',
		'template_container_min_height_mobile',
		'template_container_overflow',
	];

	const registeredElementTypes = {};
	const viewCache = {};
	const modelCache = {};
	let responsiveDeviceBridgeBound = false;
	let previewLoadedBridgeBound = false;

	function isPromiseLike( value ) {
		return !! value && ( 'object' === typeof value || 'function' === typeof value ) && 'function' === typeof value.then;
	}

	function isConstructorLike( value ) {
		return 'function' === typeof value && value.prototype;
	}

	function getEditorConfig() {
		const config = window.directoristElementorV4Editor || {};

		return {
			directoryOptions: config.directoryOptions || {},
			viewLabels: config.viewLabels || {
				grid: 'Grid',
				list: 'List',
				map: 'Map',
			},
			strings: config.strings || {
				directoryFallback: 'Directory',
				firstSelectedDirectory: 'Use First Selected Directory',
				cardTemplateTitle: 'Listing Card Template',
				activeBranchPrefix: 'Editing',
			},
			preview: config.preview || {},
		};
	}

	function getPreviewConfig() {
		const preview = getEditorConfig().preview || {};

		return {
			ajaxUrl: preview.ajaxUrl || '',
			nonce: preview.nonce || '',
			actions: preview.actions || {},
		};
	}

	function getElementTypeConfig( elementType ) {
		if ( ! elementType || ! window.elementor ) {
			return {};
		}

		if ( window.elementor.widgetsCache && window.elementor.widgetsCache[ elementType ] ) {
			return window.elementor.widgetsCache[ elementType ];
		}

		if (
			window.elementor.config &&
			window.elementor.config.elements &&
			window.elementor.config.elements[ elementType ]
		) {
			return window.elementor.config.elements[ elementType ];
		}

		return {};
	}

	function isDefaultChildAvailable( element ) {
		if ( ! element || 'object' !== typeof element ) {
			return false;
		}

		if ( 'widget' !== element.elType ) {
			return true;
		}

		return !! ( element.widgetType && Object.keys( getElementTypeConfig( element.widgetType ) ).length );
	}

	function cloneDefaultChildren( defaultChildren ) {
		if ( ! Array.isArray( defaultChildren ) ) {
			return [];
		}

		return $.extend( true, [], defaultChildren ).filter( isDefaultChildAvailable );
	}

	function getCardTemplateDefaultBranchElements() {
		const config = getElementTypeConfig( CARD_TEMPLATE_WIDGET );

		return cloneDefaultChildren(
			config.directorist_default_branch_elements ||
			config.default_branch_elements ||
			[]
		);
	}

	function getPricingPlanDefaultElements() {
		const config = getElementTypeConfig( PRICING_PLANS_WIDGET );

		return cloneDefaultChildren(
			config.directorist_default_plan_elements ||
			config.default_plan_elements ||
			[]
		);
	}

	function getAuthorProfileDefaultElements() {
		const config = getElementTypeConfig( AUTHOR_PROFILE_WIDGET );

		return cloneDefaultChildren(
			config.directorist_default_author_elements ||
			config.default_author_elements ||
			[]
		);
	}

	function isDirectoristNestedWidget( widgetType ) {
		return -1 !== DIRECTORIST_NESTED_WIDGETS.indexOf( widgetType );
	}

	function isRelatedListingsWidget( widgetType ) {
		return RELATED_LISTINGS_WIDGET === widgetType;
	}

	function isTaxonomyCompositionWidget( widgetType ) {
		return -1 !== TAXONOMY_COMPOSITION_WIDGETS.indexOf( widgetType );
	}

	function isLoopUtilityWidget( widgetType ) {
		return -1 !== LOOP_UTILITY_WIDGETS.indexOf( widgetType );
	}

	function isLoopWidget( widgetType ) {
		return -1 !== LOOP_WIDGETS.indexOf( widgetType );
	}

	function isElementCreateTrace() {
		return !! (
			window.$e &&
			window.$e.commands &&
			Array.isArray( window.$e.commands.currentTrace ) &&
			window.$e.commands.currentTrace.includes( 'document/elements/create' )
		);
	}

	function getSafeNestedModelClass( nestedRepeater, widgetType ) {
		if ( modelCache[ widgetType ] ) {
			return modelCache[ widgetType ];
		}

		const BaseModel = nestedRepeater.NestedModelBase;
		const ElementModel =
			window.elementor &&
			window.elementor.modules &&
			window.elementor.modules.elements &&
			window.elementor.modules.elements.models
				? window.elementor.modules.elements.models.Element
				: null;
		const parentDefaults =
			'function' === typeof BaseModel.prototype.defaults
				? BaseModel.prototype.defaults()
				: ( BaseModel.prototype.defaults || {} );

		modelCache[ widgetType ] = BaseModel.extend( {
			defaults: function() {
				return $.extend( true, {}, parentDefaults, {
					elements: [],
				} );
			},

			initialize: function( options ) {
				const normalizedOptions = $.extend( {}, options, {
					widgetType:
						( options && options.widgetType ) ||
						this.get( 'widgetType' ) ||
						widgetType,
				} );
				const elements = this.get( 'elements' ) || [];

				this.config = window.elementor.widgetsCache[ normalizedOptions.widgetType ] || {};
				this.set( 'supportRepeaterChildren', true );

				if (
					0 === elements.length &&
					isElementCreateTrace() &&
					this.config &&
					this.config.defaults
				) {
					this.onElementCreate();
				}

				if ( ElementModel && ElementModel.prototype && 'function' === typeof ElementModel.prototype.initialize ) {
					ElementModel.prototype.initialize.call( this, normalizedOptions );
				}
			},
		} );

		return modelCache[ widgetType ];
	}

	function getNestedRepeaterExports() {
		if (
			! window.$e ||
			! window.$e.components ||
			typeof window.$e.components.get !== 'function'
		) {
			return null;
		}

		try {
			const component = window.$e.components.get( 'nested-elements/nested-repeater' );
			const exports = component && component.exports ? component.exports : null;

			if (
				! exports ||
				isPromiseLike( exports ) ||
				isPromiseLike( exports.NestedModelBase ) ||
				isPromiseLike( exports.NestedViewBase ) ||
				! isConstructorLike( exports.NestedModelBase ) ||
				! exports.NestedViewBase
			) {
				return null;
			}

			return exports;
		} catch ( error ) {
			return null;
		}
	}

	function getContainerType( container ) {
		if ( ! container || ! container.model || typeof container.model.get !== 'function' ) {
			return '';
		}

		return container.model.get( 'widgetType' ) || container.model.get( 'elType' ) || '';
	}

	function normalizeContainer( container ) {
		if ( ! container ) {
			return null;
		}

		if ( 'function' === typeof container.lookup ) {
			try {
				const lookedUp = container.lookup();

				if ( lookedUp ) {
					return lookedUp;
				}
			} catch ( error ) {
				return container;
			}
		}

		return container;
	}

	function getClosestAncestorWidget( container, widgetType ) {
		if ( Array.isArray( widgetType ) ) {
			let closest = null;

			widgetType.forEach( function( currentWidgetType ) {
				const found = getClosestAncestorWidget( container, currentWidgetType );

				if ( found && ( ! closest || getAncestorDepth( found ) > getAncestorDepth( closest ) ) ) {
					closest = found;
				}
			} );

			return closest;
		}

		let current = container;

		while ( current ) {
			if ( widgetType === getContainerType( current ) ) {
				return current;
			}

			current = current.parent || null;
		}

		return null;
	}

	function getAncestorDepth( container ) {
		let depth = 0;
		let current = container;

		while ( current ) {
			depth++;
			current = current.parent || null;
		}

		return depth;
	}

	function getContainerView( container ) {
		container = normalizeContainer( container );

		if ( ! container ) {
			return null;
		}

		if ( container.view ) {
			return container.view;
		}

		if ( container.renderer && container.renderer.view ) {
			return container.renderer.view;
		}

		return null;
	}

	function getChildContainerAtIndex( container, index ) {
		container = normalizeContainer( container );

		if ( container && Array.isArray( container.children ) && container.children[ index ] ) {
			return normalizeContainer( container.children[ index ] );
		}

		if (
			container &&
			container.model &&
			typeof container.model.get === 'function' &&
			window.elementor &&
			typeof window.elementor.getContainer === 'function'
		) {
			const elements = container.model.get( 'elements' );

			if ( elements && typeof elements.at === 'function' ) {
				const childModel = elements.at( index );

				if ( childModel ) {
					const childContainer = window.elementor.getContainer( childModel.get( 'id' ) );

					if ( childContainer ) {
						return normalizeContainer( childContainer );
					}
				}
			}
		}

		const view = getContainerView( container );

		if ( ! view || ! view.children ) {
			return null;
		}

		if ( typeof view.children.findByIndex === 'function' ) {
			const childView = view.children.findByIndex( index );

			return childView && typeof childView.getContainer === 'function'
				? normalizeContainer( childView.getContainer() )
				: null;
		}

		const childViews = Object.values( view.children._views || {} );
		const childView = childViews[ index ] || null;

		return childView && typeof childView.getContainer === 'function'
			? normalizeContainer( childView.getContainer() )
			: null;
	}

	function getChildContainers( container ) {
		container = normalizeContainer( container );

		if (
			! container ||
			! container.model ||
			'function' !== typeof container.model.get
		) {
			return [];
		}

		const elements = container.model.get( 'elements' );
		const childContainers = [];

		if ( ! elements || 'function' !== typeof elements.forEach ) {
			return childContainers;
		}

		elements.forEach( function( childModel ) {
			if (
				! childModel ||
				! window.elementor ||
				'function' !== typeof window.elementor.getContainer
			) {
				return;
			}

			const childContainer = window.elementor.getContainer( childModel.get( 'id' ) );

			if ( childContainer ) {
				childContainers.push( normalizeContainer( childContainer ) );
			}
		} );

		return childContainers;
	}

	function getContainerSettings( container ) {
		if ( ! container ) {
			return null;
		}

		if ( container.settings ) {
			return container.settings;
		}

		if (
			container.model &&
			typeof container.model.get === 'function' &&
			container.model.get( 'settings' )
		) {
			return container.model.get( 'settings' );
		}

		return null;
	}

	function getSettingValue( settings, key, fallback ) {
		if ( ! settings ) {
			return fallback;
		}

		const value = typeof settings.get === 'function'
			? settings.get( key )
			: settings[ key ];

		return undefined === value || null === value ? fallback : value;
	}

	function normalizeDirectoryIds( value ) {
		if ( 'string' === typeof value ) {
			value = value.split( ',' );
		}

		if ( ! Array.isArray( value ) ) {
			return [];
		}

		const seen = new Set();

		return value
			.map( toInt )
			.filter( function( directoryId ) {
				if ( directoryId <= 0 || seen.has( directoryId ) ) {
					return false;
				}

				seen.add( directoryId );
				return true;
			} );
	}

	function normalizeLoopColumns( value ) {
		const columns = parseInt( value, 10 ) || 0;

		return Math.max( 1, Math.min( 6, columns || 3 ) );
	}

	function resolveResponsiveLoopColumns( settings, key, fallback ) {
		const value = getSettingValue( settings, key, '' );

		if ( '' === String( value || '' ).trim() ) {
			return fallback;
		}

		return normalizeLoopColumns( value );
	}

	function applyLoopEditorRootState( container ) {
		const containerType = getContainerType( container );

		if ( ! isLoopWidget( containerType ) ) {
			return;
		}

		const view = getContainerView( container );
		const settings = getContainerSettings( container );

		if ( ! view || ! view.$el || ! settings ) {
			return;
		}

		const activeView = resolveLoopPreviewView( settings );
		let columnsDesktop = normalizeLoopColumns( getSettingValue( settings, 'columns', 3 ) );
		let columnsTablet = resolveResponsiveLoopColumns( settings, 'columns_tablet', columnsDesktop );
		let columnsMobile = resolveResponsiveLoopColumns( settings, 'columns_mobile', columnsTablet );
		const gap = Math.max( 0, parseInt( getSettingValue( settings, 'card_gap', 20 ), 10 ) || 0 );

		if ( 'grid' !== activeView ) {
			columnsDesktop = 1;
			columnsTablet = 1;
			columnsMobile = 1;
		}

		view.$el
			.addClass(
				'directorist-elementor-listings-loop directorist-elementor-loop directorist-archive-contents directorist-contents-wrap directorist-w-100'
			)
			.toggleClass( 'directorist-elementor-homepage-search-loop', HOME_SEARCH_LOOP_WIDGET === containerType )
			.removeClass( loopViewClasses.join( ' ' ) )
			.addClass( `directorist-elementor-loop--${ activeView }` )
			.attr( 'data-direl-view', activeView );

		const rootElement = view.el || view.$el.get( 0 );

		if ( rootElement && rootElement.style ) {
			rootElement.style.setProperty( '--direl-loop-columns', String( columnsDesktop ) );
			rootElement.style.setProperty( '--direl-loop-columns-tablet', String( columnsTablet ) );
			rootElement.style.setProperty( '--direl-loop-columns-mobile', String( columnsMobile ) );
			rootElement.style.setProperty( '--direl-loop-gap', `${ gap }px` );
		}
	}

	function normalizeEditorDeviceMode( deviceMode ) {
		const normalized = String( deviceMode || 'desktop' );

		if ( 0 === normalized.indexOf( 'mobile' ) ) {
			return 'mobile';
		}

		if ( 0 === normalized.indexOf( 'tablet' ) ) {
			return 'tablet';
		}

		return 'desktop';
	}

	function getCurrentEditorDeviceMode() {
		if (
			window.elementor &&
			window.elementor.channels &&
			window.elementor.channels.deviceMode &&
			'function' === typeof window.elementor.channels.deviceMode.request
		) {
			return normalizeEditorDeviceMode(
				window.elementor.channels.deviceMode.request( 'currentMode' )
			);
		}

		return 'desktop';
	}

	function applyEditorDeviceModeClasses( $elements ) {
		if ( ! $elements || ! $elements.length ) {
			return;
		}

		const deviceMode = getCurrentEditorDeviceMode();

		$elements
			.removeClass( editorDeviceClasses.join( ' ' ) )
			.addClass( `directorist-elementor--device-${ deviceMode }` )
			.attr( 'data-direl-editor-device', deviceMode );
	}

	function syncEditorDeviceModeForContainer( container ) {
		const view = getContainerView( container );

		if ( ! view || ! view.$el ) {
			return;
		}

		let $targets = view.$el.find( '.directorist-elementor-loop, .directorist-elementor-card-template, .directorist-elementor-taxonomy-widget, .directorist-elementor-pricing-plans, .directorist-elementor-author-profile' );

		if ( view.$el.is( '.directorist-elementor-loop, .directorist-elementor-card-template, .directorist-elementor-taxonomy-widget, .directorist-elementor-pricing-plans, .directorist-elementor-author-profile' ) ) {
			$targets = $targets.add( view.$el );
		}

		applyEditorDeviceModeClasses( $targets );
	}

	function syncAllEditorDeviceModeClasses() {
		if ( ! window.elementor || ! window.elementor.$previewContents ) {
			return;
		}

		applyEditorDeviceModeClasses(
			window.elementor.$previewContents.find( '.directorist-elementor-loop, .directorist-elementor-card-template, .directorist-elementor-taxonomy-widget, .directorist-elementor-pricing-plans, .directorist-elementor-author-profile' )
		);
	}

	function bindResponsiveDeviceBridge() {
		if ( responsiveDeviceBridgeBound ) {
			return;
		}

		responsiveDeviceBridgeBound = true;

		const syncDeviceMode = function() {
			window.requestAnimationFrame( syncAllEditorDeviceModeClasses );
		};

		if (
			window.elementor &&
			window.elementor.channels &&
			window.elementor.channels.deviceMode &&
			'function' === typeof window.elementor.listenTo
		) {
			window.elementor.listenTo(
				window.elementor.channels.deviceMode,
				'change',
				syncDeviceMode
			);
		}

		window.addEventListener( 'elementor/device-mode/change', syncDeviceMode );
	}

	function normalizeLoopView( view ) {
		const normalizedView = String( view || '' );

		return -1 !== [ 'grid', 'list', 'map' ].indexOf( normalizedView )
			? normalizedView
			: '';
	}

	function resolveLoopFrontendView( settings ) {
		return normalizeLoopView( getSettingValue( settings, 'view_type', '' ) ) || 'grid';
	}

	function resolveLoopPreviewView( settings ) {
		return normalizeLoopView( getSettingValue( settings, 'active_view_type', '' ) ) || resolveLoopFrontendView( settings );
	}

	function setSettingValue( container, key, value ) {
		const settings = getContainerSettings( container );

		if ( ! settings || typeof settings.setExternalChange !== 'function' ) {
			return;
		}

		settings.setExternalChange( key, value );
	}

	function getContainerLockKey( container, prefix ) {
		return `${ prefix }:${ container && ( container.id || ( container.model ? container.model.cid : '' ) ) || '' }`;
	}

	function parseCardWrapperDesign( value ) {
		if ( ! value ) {
			return {};
		}

		if ( 'object' === typeof value ) {
			return value;
		}

		if ( 'string' !== typeof value ) {
			return {};
		}

		try {
			const parsed = JSON.parse( value );

			return parsed && 'object' === typeof parsed ? parsed : {};
		} catch ( error ) {
			return {};
		}
	}

	function areCardWrapperValuesEqual( currentValue, nextValue ) {
		return JSON.stringify( currentValue ?? '' ) === JSON.stringify( nextValue ?? '' );
	}

	function isCardWrapperProxyKey( key ) {
		return 'string' === typeof key && 0 === key.indexOf( cardWrapperProxyPrefix );
	}

	function hasCardWrapperGlobalChange( settings, changedKeys ) {
		return -1 !== changedKeys.indexOf( '__globals__' );
	}

	function getActiveCardBranchModel( container ) {
		const settings = getContainerSettings( container );
		const branches =
			settings && typeof settings.get === 'function'
				? settings.get( 'branches' )
				: null;

		if ( ! branches || 'function' !== typeof branches.at ) {
			return null;
		}

		return branches.at( resolveCardBranchIndex( container ) ) || null;
	}

	function extractCardWrapperProxyDesign( settings ) {
		if ( ! settings ) {
			return {};
		}

		const design = {};
		const source = 'function' === typeof settings.toJSON
			? settings.toJSON()
			: ( settings.attributes || {} );
		const globals = source && source.__globals__ && 'object' === typeof source.__globals__
			? source.__globals__
			: {};

		Object.keys( source || {} ).forEach( function( key ) {
			const value = source[ key ];

			if (
				isCardWrapperProxyKey( key ) &&
				undefined !== value &&
				null !== value &&
				'' !== value
			) {
				design[ key ] = value;
			}
		} );

		Object.keys( globals ).forEach( function( key ) {
			const value = globals[ key ];

			if ( isCardWrapperProxyKey( key ) && value ) {
				if ( ! design.__globals__ ) {
					design.__globals__ = {};
				}

				design.__globals__[ key ] = value;
			}
		} );

		return design;
	}

	function hydrateCardWrapperProxyFromActiveBranch( container ) {
		const settings = getContainerSettings( container );

		if ( ! settings || 'function' !== typeof settings.setExternalChange ) {
			return false;
		}

		const branchModel = getActiveCardBranchModel( container );
		const design = parseCardWrapperDesign(
			branchModel && 'function' === typeof branchModel.get
				? branchModel.get( 'wrapper_design' )
				: ''
		);
		const lockKey = getContainerLockKey( container, 'card-wrapper-design' );

		if ( ! lockKey ) {
			return false;
		}

		cardWrapperDesignLocks.add( lockKey );
		let changed = false;

		try {
			cardWrapperProxyKeys.forEach( function( key ) {
				const nextValue = Object.prototype.hasOwnProperty.call( design, key )
					? design[ key ]
					: '';

				if ( ! areCardWrapperValuesEqual( getSettingValue( settings, key, '' ), nextValue ) ) {
					settings.setExternalChange( key, nextValue );
					changed = true;
				}
			} );

			const sourceGlobals = 'function' === typeof settings.get
				? settings.get( '__globals__' )
				: {};
			const nextGlobals = $.extend( {}, sourceGlobals && 'object' === typeof sourceGlobals ? sourceGlobals : {} );
			const designGlobals = design.__globals__ && 'object' === typeof design.__globals__
				? design.__globals__
				: {};

			cardWrapperProxyKeys.forEach( function( key ) {
				if ( Object.prototype.hasOwnProperty.call( designGlobals, key ) && designGlobals[ key ] ) {
					nextGlobals[ key ] = designGlobals[ key ];
				} else if ( Object.prototype.hasOwnProperty.call( nextGlobals, key ) ) {
					delete nextGlobals[ key ];
				}
			} );

			const currentGlobals = sourceGlobals && 'object' === typeof sourceGlobals ? sourceGlobals : {};

			if ( JSON.stringify( currentGlobals ) !== JSON.stringify( nextGlobals ) ) {
				settings.setExternalChange( '__globals__', nextGlobals );
				changed = true;
			}
		} finally {
			cardWrapperDesignLocks.delete( lockKey );
		}

		return changed;
	}

	function persistActiveCardWrapperDesign( container ) {
		const settings = getContainerSettings( container );
		const branchModel = getActiveCardBranchModel( container );
		const lockKey = getContainerLockKey( container, 'card-wrapper-design' );

		if (
			! settings ||
			! branchModel ||
			'function' !== typeof branchModel.set ||
			cardWrapperDesignLocks.has( lockKey )
		) {
			return false;
		}

		const serialized = JSON.stringify( extractCardWrapperProxyDesign( settings ) );

		if ( branchModel.get( 'wrapper_design' ) === serialized ) {
			return false;
		}

		branchModel.set( 'wrapper_design', serialized );

		return true;
	}

	function getEditorPostId() {
		if (
			window.elementor &&
			window.elementor.config &&
			window.elementor.config.document &&
			window.elementor.config.document.id
		) {
			return toInt( window.elementor.config.document.id );
		}

		return 0;
	}

	function getSelectedEditorContainer() {
		const selection =
			window.elementor &&
			window.elementor.selection &&
			'function' === typeof window.elementor.selection.getElements
				? window.elementor.selection.getElements()
				: [];
		const selected = Array.isArray( selection ) ? selection[ 0 ] : null;

		return selected && selected.view && 'function' === typeof selected.view.getContainer
			? normalizeContainer( selected.view.getContainer() )
			: null;
	}

	function getCurrentPanelPageView() {
		if (
			! window.elementor ||
			'function' !== typeof window.elementor.getPanelView
		) {
			return null;
		}

		const panelView = window.elementor.getPanelView();

		return panelView && 'function' === typeof panelView.getCurrentPageView
			? panelView.getCurrentPageView()
			: null;
	}

	function refreshCardTemplateControlPanel( container ) {
		const selectedContainer = getSelectedEditorContainer();

		if (
			! container ||
			! selectedContainer ||
			selectedContainer.id !== container.id
		) {
			return;
		}

		const pageView = getCurrentPanelPageView();
		const containerView = getContainerView( container );

		if (
			! pageView ||
			! containerView ||
			'function' !== typeof pageView.getOption ||
			pageView.getOption( 'editedElementView' ) !== containerView ||
			'function' !== typeof pageView.render
		) {
			return;
		}

		window.requestAnimationFrame( function() {
			pageView.render();
		} );
	}

	function ensureLoopContentTabActive( view ) {
		if ( ! view || ! view.model ) {
			return;
		}

		const pageView = getCurrentPanelPageView();

		if (
			! pageView ||
			'function' !== typeof pageView.getOption ||
			'function' !== typeof pageView.activateTab
		) {
			return;
		}

		const editedElementView = pageView.getOption( 'editedElementView' );

		if ( editedElementView !== view ) {
			return;
		}

		if ( 'content' !== pageView.activeTab ) {
			pageView.activateTab( 'content' );
		}
	}

	function toInt( value ) {
		const parsed = parseInt( value, 10 );

		return Number.isNaN( parsed ) ? 0 : parsed;
	}

	function getDirectoryLabel( directoryTypeId ) {
		const config = getEditorConfig();
		const key = String( toInt( directoryTypeId ) );
		const label = config.directoryOptions[ key ];

		return label || config.strings.directoryFallback || 'Directory';
	}

	function getViewLabel( viewType ) {
		const config = getEditorConfig();
		const key = String( viewType || 'grid' );

		return config.viewLabels[ key ] || config.viewLabels.grid || 'Grid';
	}

	function getCardActiveViewLabel( viewType ) {
		const strings = getEditorConfig().strings || {};

		switch ( String( viewType || 'grid' ) ) {
			case 'list':
				return strings.editingListCard || 'Editing List Card';
			case 'map':
				return strings.editingMapCard || 'Editing Map Card';
			case 'grid':
			default:
				return strings.editingGridCard || 'Editing Grid Card';
		}
	}

	function getHomepageSearchChildSettings( container ) {
		if ( HOME_SEARCH_LOOP_WIDGET !== getContainerType( container ) || ! container || ! container.model ) {
			return null;
		}

		let childSettings = null;

		walkElementModels( container.model, function( elementModel, depth ) {
			if ( childSettings || depth <= 0 || ! elementModel || 'function' !== typeof elementModel.get ) {
				return;
			}

			const elementType = elementModel.get( 'widgetType' ) || elementModel.get( 'elType' ) || '';

			if ( HOME_SEARCH_WIDGET === elementType ) {
				childSettings = elementModel.get( 'settings' ) || null;
			}
		} );

		return childSettings;
	}

	function getLoopDirectoryIds( settings, container ) {
		const childSettings = getHomepageSearchChildSettings( container );
		const childDirectoryIds = normalizeDirectoryIds(
			getSettingValue( childSettings, 'directory_type_ids', [] )
		);

		if ( childDirectoryIds.length ) {
			return childDirectoryIds;
		}

		return normalizeDirectoryIds( getSettingValue( settings, 'directory_type_ids', [] ) );
	}

	function getLoopDirectoryTabs( settings, container ) {
		const config = getEditorConfig();
		const directoryOptions = config.directoryOptions || {};
		const selectedDirectoryIds = getLoopDirectoryIds( settings, container );
		const seenDirectories = new Set();
		const tabs = [];
		const pushDirectoryTab = ( directoryId ) => {
			const normalizedId = toInt( directoryId );

			if ( normalizedId <= 0 || seenDirectories.has( normalizedId ) ) {
				return;
			}

			const key = String( normalizedId );

			if ( undefined === directoryOptions[ key ] ) {
				return;
			}

			seenDirectories.add( normalizedId );
			tabs.push( {
				id: normalizedId,
				label: directoryOptions[ key ],
			} );
		};

		if ( selectedDirectoryIds.length ) {
			selectedDirectoryIds.forEach( pushDirectoryTab );
		} else {
			Object.keys( directoryOptions ).forEach( pushDirectoryTab );
		}

		return tabs;
	}

	function getLoopDefaultDirectoryOptions( settings, container ) {
		const strings = getEditorConfig().strings || {};
		const options = {
			0: strings.firstSelectedDirectory || 'Use First Selected Directory',
		};

		getLoopDirectoryTabs( settings, container ).forEach( function( tab ) {
			options[ String( tab.id ) ] = tab.label;
		} );

		return options;
	}

	function resolveLoopActiveDirectoryId( settings, container ) {
		const tabs = getLoopDirectoryTabs( settings, container );
		const activeDirectoryId = toInt( getSettingValue( settings, 'active_directory_type_id', 0 ) );

		if ( tabs.some( ( tab ) => tab.id === activeDirectoryId ) ) {
			return activeDirectoryId;
		}

		return tabs.length ? tabs[ 0 ].id : 0;
	}

	function normalizeRepeaterItems( items ) {
		if ( ! items ) {
			return [];
		}

		if ( Array.isArray( items ) ) {
			return items;
		}

		if ( items.models && Array.isArray( items.models ) ) {
			return items.models.map( ( item ) => {
				if ( item && typeof item.toJSON === 'function' ) {
					return item.toJSON();
				}

				return item && item.attributes ? item.attributes : item;
			} );
		}

		return [];
	}

	function serializeEditorValue( value ) {
		if ( null === value || undefined === value ) {
			return value;
		}

		if ( Array.isArray( value ) ) {
			return value.map( serializeEditorValue );
		}

		if ( value && value.models && Array.isArray( value.models ) ) {
			return value.models.map( serializeEditorValue );
		}

		if ( value && value.attributes ) {
			const serialized = {};

			Object.keys( value.attributes ).forEach( function( key ) {
				serialized[ key ] = serializeEditorValue( value.attributes[ key ] );
			} );

			return serialized;
		}

		if ( value && 'object' === typeof value ) {
			const serialized = {};

			Object.keys( value ).forEach( function( key ) {
				serialized[ key ] = serializeEditorValue( value[ key ] );
			} );

			return serialized;
		}

		return value;
	}

	function serializeElementModel( model ) {
		if ( ! model || 'function' !== typeof model.get ) {
			return null;
		}

		const childElements = model.get( 'elements' );
		const elements = [];

		if ( childElements && 'function' === typeof childElements.forEach ) {
			childElements.forEach( function( childModel ) {
				const serializedChild = serializeElementModel( childModel );

				if ( serializedChild ) {
					elements.push( serializedChild );
				}
			} );
		}

		const elementData = {
			id: model.get( 'id' ),
			elType: model.get( 'elType' ),
			settings: serializeEditorValue( model.get( 'settings' ) ),
			elements: elements,
			isInner: !! model.get( 'isInner' ),
		};

		if ( model.get( 'widgetType' ) ) {
			elementData.widgetType = model.get( 'widgetType' );
		}

		return elementData;
	}

	function buildLoopPayload( container ) {
		const settings = getContainerSettings( container );
		const elementType = getContainerType( container );
		const elementData = HOME_SEARCH_LOOP_WIDGET === elementType && container && container.model
			? serializeElementModel( container.model )
			: null;

		if ( ! settings ) {
			return null;
		}

		return {
			id: container && container.model ? container.model.get( 'id' ) : '',
			elType: elementType,
			settings: serializeEditorValue( settings ),
			elements: HOME_SEARCH_LOOP_WIDGET === elementType && elementData && Array.isArray( elementData.elements )
				? elementData.elements
				: [],
		};
	}

	function abortPreviewRequest( key ) {
		const request = previewRequests.get( key );

		if ( request && 'function' === typeof request.abort ) {
			request.abort();
		}

		previewRequests.delete( key );
	}

	function sendPreviewRequest( key, action, payload ) {
		const previewConfig = getPreviewConfig();

		if ( ! previewConfig.ajaxUrl || ! previewConfig.nonce || ! action ) {
			return $.Deferred().reject().promise();
		}

		abortPreviewRequest( key );

		const request = $.ajax( {
			url: previewConfig.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: action,
				nonce: previewConfig.nonce,
				payload: JSON.stringify( $.extend( {
					editor_post_id: getEditorPostId(),
				}, payload || {} ) ),
			},
		} );

		previewRequests.set( key, request );

		request.always( function() {
			if ( previewRequests.get( key ) === request ) {
				previewRequests.delete( key );
			}
		} );

		return request;
	}

	function queuePreviewRequest( key, callback, delay ) {
		if ( previewTimers.has( key ) ) {
			window.clearTimeout( previewTimers.get( key ) );
		}

		previewTimers.set(
			key,
			window.setTimeout( function() {
				previewTimers.delete( key );
				callback();
			}, delay || 120 )
		);
	}

	function getBranchDisplayTitle( branch ) {
		if ( ! branch ) {
			return '';
		}

		return `${ getDirectoryLabel( branch.directory_type_id ) } / ${ getViewLabel( branch.view_type ) }`;
	}

	function buildCardBranchKey( directoryTypeId, viewType ) {
		return `dir-${ toInt( directoryTypeId ) }-${ String( viewType || 'grid' ) }`;
	}

	function buildDesiredCardBranch( directoryTypeId, viewType ) {
		return {
			branch_key: buildCardBranchKey( directoryTypeId, viewType ),
			directory_type_id: String( toInt( directoryTypeId ) ),
			view_type: String( viewType || 'grid' ),
			label: `${ getDirectoryLabel( directoryTypeId ) } / ${ getViewLabel( viewType ) }`,
		};
	}

	function getDesiredCardBranches( container ) {
		const loopEditingState = getLoopEditingState( container );

		if ( ! loopEditingState ) {
			return [];
		}

		const loopSettings = getContainerSettings( loopEditingState.container );
		const loopTabs = getLoopDirectoryTabs( loopSettings, loopEditingState.container );
		const directoryTabs = loopTabs.length
			? loopTabs
			: [ {
				id: loopEditingState.activeDirectoryId,
				label: getDirectoryLabel( loopEditingState.activeDirectoryId ),
			} ];
		const views = [ 'grid', 'list', 'map' ];
		const branches = [];

		directoryTabs.forEach( ( tab ) => {
			views.forEach( ( viewType ) => {
				branches.push( buildDesiredCardBranch( tab.id, viewType ) );
			} );
		} );

		return branches;
	}

	function getScopeDisplayTitle( directoryTypeId, viewType ) {
		return `${ getDirectoryLabel( directoryTypeId ) } / ${ getViewLabel( viewType ) }`;
	}

	function getActiveCardScopeTitle( container, activeBranch ) {
		const loopEditingState = getLoopEditingState( container );

		if ( loopEditingState ) {
			return getScopeDisplayTitle(
				loopEditingState.activeDirectoryId,
				loopEditingState.activeView
			);
		}

		if ( activeBranch ) {
			return getScopeDisplayTitle(
				toInt( activeBranch._directory_type_id || activeBranch.directory_type_id ),
				String( activeBranch._view || activeBranch.view_type || 'grid' )
			);
		}

		return '';
	}

	function getCardTemplateNavigatorTitle( title ) {
		const config = getEditorConfig();

		if ( ! title ) {
			return config.strings.cardTemplateTitle || 'Listing Card Template';
		}

		return `${ config.strings.cardTemplateTitle || 'Listing Card Template' } · ${ title }`;
	}

	function getBranchNavigatorTitle( title, isActive ) {
		const config = getEditorConfig();

		if ( ! title ) {
			return '';
		}

		return isActive
			? `${ config.strings.activeBranchPrefix || 'Editing' }: ${ title }`
			: title;
	}

	function getLoopEditingState( container ) {
		const loopContainer = isLoopWidget( getContainerType( container ) )
			? container
			: getClosestAncestorWidget( container ? container.parent : null, LOOP_WIDGETS );
		const loopSettings = getContainerSettings( loopContainer );

		if ( ! loopContainer || ! loopSettings ) {
			return null;
		}

		return {
			container: loopContainer,
			activeView: resolveLoopPreviewView( loopSettings ),
			activeDirectoryId: resolveLoopActiveDirectoryId( loopSettings, loopContainer ),
		};
	}

	function normalizeLoopScopeSettings( container ) {
		if ( ! isLoopWidget( getContainerType( container ) ) ) {
			return;
		}

		const settings = getContainerSettings( container );
		const loopTabs = getLoopDirectoryTabs( settings, container );
		const activeDirectoryId = resolveLoopActiveDirectoryId( settings, container );
		const defaultDirectoryId = toInt( getSettingValue( settings, 'default_directory_type_id', 0 ) );
		const storedActiveDirectoryId = toInt( getSettingValue( settings, 'active_directory_type_id', 0 ) );
		const defaultDirectoryVisible = loopTabs.some( ( tab ) => tab.id === defaultDirectoryId );
		const activeView = normalizeLoopView( getSettingValue( settings, 'active_view_type', '' ) );
		const frontendView = resolveLoopFrontendView( settings );
		const previewMode = String( getSettingValue( settings, 'editor_preview_mode', '' ) || '' );

		if ( ! loopTabs.length ) {
			if ( 0 !== storedActiveDirectoryId ) {
				setSettingValue( container, 'active_directory_type_id', '0' );
			}

			if ( 0 !== defaultDirectoryId ) {
				setSettingValue( container, 'default_directory_type_id', '0' );
			}
		} else if ( activeDirectoryId > 0 && activeDirectoryId !== storedActiveDirectoryId ) {
			setSettingValue( container, 'active_directory_type_id', String( activeDirectoryId ) );
		}

		if ( loopTabs.length && defaultDirectoryId > 0 && ! defaultDirectoryVisible ) {
			setSettingValue( container, 'default_directory_type_id', '0' );
		}

		if ( ! activeView ) {
			setSettingValue( container, 'active_view_type', frontendView );
		}

		if ( 'results' !== previewMode ) {
			setSettingValue( container, 'editor_preview_mode', 'results' );
		}
	}

	function syncLoopDefaultDirectoryControl( container ) {
		if ( LOOP_WIDGET !== getContainerType( container ) || ! container || ! container.model ) {
			return;
		}

		const selectedContainer = getSelectedEditorContainer();

		if (
			! selectedContainer ||
			! selectedContainer.model ||
			selectedContainer.model.get( 'id' ) !== container.model.get( 'id' )
		) {
			return;
		}

		const pageView = getCurrentPanelPageView();

		if (
			! pageView ||
			! pageView.collection ||
			'function' !== typeof pageView.collection.findWhere
		) {
			return;
		}

		const controlModel = pageView.collection.findWhere( {
			name: 'default_directory_type_id',
		} );

		if ( ! controlModel ) {
			return;
		}

		const options = getLoopDefaultDirectoryOptions( getContainerSettings( container ), container );

		if ( JSON.stringify( controlModel.get( 'options' ) || {} ) !== JSON.stringify( options ) ) {
			controlModel.set( 'options', options );
		}

		const controlView =
			pageView.children && 'function' === typeof pageView.children.findByModelCid
				? pageView.children.findByModelCid( controlModel.cid )
				: null;

		if ( controlView && 'function' === typeof controlView.render ) {
			controlView.render();
		}
	}

	function updateModelEditorSettings( model, patch ) {
		if (
			! model ||
			typeof model.get !== 'function' ||
			typeof model.set !== 'function'
		) {
			return;
		}

		const currentSettings = model.get( 'editor_settings' ) || {};
		const nextSettings = $.extend( {}, currentSettings, patch );
		const hasChanges = Object.keys( patch ).some(
			( key ) => currentSettings[ key ] !== nextSettings[ key ]
		);

		if ( ! hasChanges ) {
			return;
		}

		model.set( 'editor_settings', nextSettings );
	}

	function trackCardTemplateContainer( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) || ! container ) {
			return;
		}

		const containerId = container.id || ( container.model ? container.model.get( 'id' ) : '' );

		if ( ! containerId ) {
			return;
		}

		trackedCardTemplateContainers.set( containerId, container );
	}

	function trackRelatedListingsContainer( container ) {
		if ( RELATED_LISTINGS_WIDGET !== getContainerType( container ) || ! container ) {
			return;
		}

		const containerId = container.id || ( container.model ? container.model.get( 'id' ) : '' );

		if ( ! containerId ) {
			return;
		}

		trackedRelatedListingsContainers.set( containerId, container );
	}

	function trackSingleMapContainer( container ) {
		if ( SINGLE_MAP_WIDGET !== getContainerType( container ) || ! container ) {
			return;
		}

		const containerId = container.id || ( container.model ? container.model.get( 'id' ) : '' );

		if ( ! containerId ) {
			return;
		}

		trackedSingleMapContainers.set( containerId, container );
	}

	function trackTaxonomyCompositionContainer( container ) {
		if ( ! isTaxonomyCompositionWidget( getContainerType( container ) ) || ! container ) {
			return;
		}

		const containerId = container.id || ( container.model ? container.model.get( 'id' ) : '' );

		if ( ! containerId ) {
			return;
		}

		trackedTaxonomyCompositionContainers.set( containerId, container );
	}

	function getNavigatorElement( modelId ) {
		if ( ! modelId ) {
			return $();
		}

		return $( `#elementor-navigator .elementor-navigator__element[data-id="${ modelId }"]` ).first();
	}

	function syncCardTemplateNavigatorProjection( container, attempt ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const settings = getContainerSettings( container );
		const branches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );
		const activeBranchIndex = resolveCardBranchIndex( container );
		const containerModelId =
			container && container.model && 'function' === typeof container.model.get
				? container.model.get( 'id' )
				: '';
		const $cardNavigatorElement = getNavigatorElement( containerModelId );
		let missingNavigatorItems = false;

		if ( $cardNavigatorElement.length ) {
			$cardNavigatorElement
				.addClass( 'directorist-elementor-navigator-card-template' )
				.attr( 'data-direl-active-branch', String( activeBranchIndex ) );
		}

		branches.forEach( ( branch, index ) => {
			const childContainer = getChildContainerAtIndex( container, index );
			const childModelId = childContainer && childContainer.model
				? childContainer.model.get( 'id' )
				: '';
			const $navigatorElement = getNavigatorElement( childModelId );

			if ( ! $navigatorElement.length ) {
				missingNavigatorItems = true;
				return;
			}

			$navigatorElement
				.toggleClass( 'directorist-elementor-panel-hidden', index !== activeBranchIndex )
				.toggleClass( 'directorist-elementor-navigator-bridge', index === activeBranchIndex )
				.attr( 'aria-hidden', index === activeBranchIndex ? 'false' : 'true' );
		} );

		if ( missingNavigatorItems && ( attempt || 0 ) < 4 ) {
			window.requestAnimationFrame( function() {
				syncCardTemplateNavigatorProjection( container, ( attempt || 0 ) + 1 );
			} );
		}
	}

	function queueTrackedCardTemplateNavigatorSync() {
		if ( navigatorSyncQueued ) {
			return;
		}

		navigatorSyncQueued = true;

		window.requestAnimationFrame( function() {
			navigatorSyncQueued = false;

			trackedCardTemplateContainers.forEach( function( container, key ) {
				if ( ! container || ! container.model ) {
					trackedCardTemplateContainers.delete( key );
					return;
				}

				syncCardTemplateNavigatorProjection( container, 0 );
			} );
		} );
	}

	function syncRelatedListingsNavigatorProjection( container, attempt ) {
		if ( RELATED_LISTINGS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const containerModelId =
			container && container.model && 'function' === typeof container.model.get
				? container.model.get( 'id' )
				: '';
		const $widgetNavigatorElement = getNavigatorElement( containerModelId );
		const templateContainer = getRelatedListingsTemplateContainer( container );
		const templateModelId =
			templateContainer && templateContainer.model && 'function' === typeof templateContainer.model.get
				? templateContainer.model.get( 'id' )
				: '';
		const $templateNavigatorElement = getNavigatorElement( templateModelId );

		if ( $widgetNavigatorElement.length ) {
			$widgetNavigatorElement.addClass( 'directorist-elementor-navigator-related-listings' );
		}

		if ( $templateNavigatorElement.length ) {
			$templateNavigatorElement
				.removeClass( 'directorist-elementor-panel-hidden' )
				.addClass( 'directorist-elementor-navigator-bridge' )
				.attr( 'aria-hidden', 'false' );
			return;
		}

		if ( ( attempt || 0 ) < 4 ) {
			window.requestAnimationFrame( function() {
				syncRelatedListingsNavigatorProjection( container, ( attempt || 0 ) + 1 );
			} );
		}
	}

	function syncTaxonomyCompositionNavigatorProjection( container, attempt ) {
		if ( ! isTaxonomyCompositionWidget( getContainerType( container ) ) ) {
			return;
		}

		const containerModelId =
			container && container.model && 'function' === typeof container.model.get
				? container.model.get( 'id' )
				: '';
		const $widgetNavigatorElement = getNavigatorElement( containerModelId );
		const templateContainer = getTaxonomyCompositionTemplateContainer( container );
		const templateModelId =
			templateContainer && templateContainer.model && 'function' === typeof templateContainer.model.get
				? templateContainer.model.get( 'id' )
				: '';
		const $templateNavigatorElement = getNavigatorElement( templateModelId );

		if ( $widgetNavigatorElement.length ) {
			$widgetNavigatorElement.addClass( 'directorist-elementor-navigator-taxonomy-composition' );
		}

		if ( $templateNavigatorElement.length ) {
			$templateNavigatorElement
				.removeClass( 'directorist-elementor-panel-hidden' )
				.addClass( 'directorist-elementor-navigator-bridge' )
				.attr( 'aria-hidden', 'false' );
			return;
		}

		if ( ( attempt || 0 ) < 4 ) {
			window.requestAnimationFrame( function() {
				syncTaxonomyCompositionNavigatorProjection( container, ( attempt || 0 ) + 1 );
			} );
		}
	}

	function syncSingleMapNavigatorProjection( container, attempt ) {
		if ( SINGLE_MAP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const containerModelId =
			container && container.model && 'function' === typeof container.model.get
				? container.model.get( 'id' )
				: '';
		const $widgetNavigatorElement = getNavigatorElement( containerModelId );
		const templateContainer = getSingleMapTemplateContainer( container );
		const templateModelId =
			templateContainer && templateContainer.model && 'function' === typeof templateContainer.model.get
				? templateContainer.model.get( 'id' )
				: '';
		const $templateNavigatorElement = getNavigatorElement( templateModelId );

		if ( $widgetNavigatorElement.length ) {
			$widgetNavigatorElement.addClass( 'directorist-elementor-navigator-single-map' );
		}

		if ( $templateNavigatorElement.length ) {
			$templateNavigatorElement
				.removeClass( 'directorist-elementor-panel-hidden' )
				.addClass( 'directorist-elementor-navigator-bridge' )
				.attr( 'aria-hidden', 'false' );
			return;
		}

		if ( ( attempt || 0 ) < 4 ) {
			window.requestAnimationFrame( function() {
				syncSingleMapNavigatorProjection( container, ( attempt || 0 ) + 1 );
			} );
		}
	}

	function queueTrackedRelatedListingsNavigatorSync() {
		if ( navigatorSyncQueued ) {
			return;
		}

		navigatorSyncQueued = true;

		window.requestAnimationFrame( function() {
			navigatorSyncQueued = false;

			trackedCardTemplateContainers.forEach( function( container, key ) {
				if ( ! container || ! container.model ) {
					trackedCardTemplateContainers.delete( key );
					return;
				}

				syncCardTemplateNavigatorProjection( container, 0 );
			} );

			trackedRelatedListingsContainers.forEach( function( container, key ) {
				if ( ! container || ! container.model ) {
					trackedRelatedListingsContainers.delete( key );
					return;
				}

				syncRelatedListingsNavigatorProjection( container, 0 );
			} );

			trackedSingleMapContainers.forEach( function( container, key ) {
				if ( ! container || ! container.model ) {
					trackedSingleMapContainers.delete( key );
					return;
				}

				syncSingleMapNavigatorProjection( container, 0 );
			} );

			trackedTaxonomyCompositionContainers.forEach( function( container, key ) {
				if ( ! container || ! container.model ) {
					trackedTaxonomyCompositionContainers.delete( key );
					return;
				}

				syncTaxonomyCompositionNavigatorProjection( container, 0 );
			} );
		} );
	}

	function initNavigatorObserver() {
		const navigatorRoot = document.getElementById( 'elementor-navigator' );

		if ( navigatorObserver || ! navigatorRoot || 'undefined' === typeof MutationObserver ) {
			return !! navigatorRoot;
		}

		navigatorObserver = new MutationObserver( function() {
			queueTrackedRelatedListingsNavigatorSync();
		} );
		navigatorObserver.observe( navigatorRoot, {
			childList: true,
			subtree: true,
		} );

		return true;
	}

	function resolveCardBranchIndex( container ) {
		const settings = getContainerSettings( container );
		const branches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );
		const loopEditingState = getLoopEditingState( container );
		const activeView = loopEditingState
			? loopEditingState.activeView
			: resolveLoopPreviewView( settings );
		const activeDirectoryId = loopEditingState
			? loopEditingState.activeDirectoryId
			: toInt( getSettingValue( settings, 'active_directory_type_id', 0 ) );
		if ( ! branches.length ) {
			return 0;
		}

		const matchIndex = branches.findIndex(
			( branch ) =>
				toInt( branch.directory_type_id ) === activeDirectoryId &&
				String( branch.view_type || 'grid' ) === activeView
		);

		return -1 !== matchIndex ? matchIndex : 0;
	}

	function hasChildElements( container ) {
		if ( ! container || ! container.model || 'function' !== typeof container.model.get ) {
			return false;
		}

		const childElements = container.model.get( 'elements' );

		return !! ( childElements && childElements.length );
	}

	function isLegacyAuthorProfileFieldsWrapper( container ) {
		if ( 'container' !== getContainerType( container ) ) {
			return false;
		}

		const settings = getContainerSettings( container );

		return 'Author Profile Fields' === String( getSettingValue( settings, '_title', '' ) || '' );
	}

	function unwrapLegacyAuthorProfileFieldsWrapper( container ) {
		if (
			AUTHOR_PROFILE_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return false;
		}

		const lockKey = `author-profile-unwrap:${ container.id || ( container.model ? container.model.cid : '' ) }`;

		if ( branchSyncLocks.has( lockKey ) ) {
			return false;
		}

		const children = getChildContainers( container );

		if ( 1 !== children.length || ! isLegacyAuthorProfileFieldsWrapper( children[ 0 ] ) ) {
			return false;
		}

		branchSyncLocks.add( lockKey );

		const wrapper = children[ 0 ];
		const wrapperChildren = getChildContainers( wrapper );

		try {
			if ( wrapperChildren.length ) {
				wrapperChildren.forEach( function( childContainer, index ) {
					window.$e.run( 'document/elements/move', {
						container: childContainer,
						target: container,
						options: {
							at: index,
							edit: false,
						},
					} );
				} );
			}

			window.setTimeout( function() {
				window.$e.run( 'document/elements/delete', {
					container: wrapper,
					force: true,
				} );

				branchSyncLocks.delete( lockKey );
				refreshAuthorProfileEditorState( container );
			}, 0 );
		} catch ( error ) {
			branchSyncLocks.delete( lockKey );
			return false;
		}

		return true;
	}

	function seedCardBranchDefaultsWhenReady( container, branchIndex, attemptsLeft ) {
		if (
			CARD_TEMPLATE_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return;
		}

		const remainingAttempts = Number.isInteger( attemptsLeft ) ? attemptsLeft : 8;
		const branchContainer = getChildContainerAtIndex( container, branchIndex );

		if ( ! branchContainer || ! branchContainer.model ) {
			if ( remainingAttempts > 0 ) {
				window.setTimeout( function() {
					seedCardBranchDefaultsWhenReady( container, branchIndex, remainingAttempts - 1 );
				}, 40 );
			}

			return;
		}

		if ( hasChildElements( branchContainer ) ) {
			return;
		}

		const defaultElements = getCardTemplateDefaultBranchElements();

		if ( ! defaultElements.length ) {
			return;
		}

		defaultElements.forEach( function( element, index ) {
			window.$e.run( 'document/elements/create', {
				container: branchContainer,
				model: element,
				options: {
					edit: false,
					at: index,
				},
			} );
		} );

		syncCardTemplateEditorState( container );
		queuePreviewRequest(
			`card:${ container.id || '' }`,
			() => requestCardTemplatePreview( container ),
			40
		);
	}

	function seedPricingPlanDefaultsWhenReady( container, planIndex, attemptsLeft ) {
		if (
			PRICING_PLANS_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return;
		}

		const remainingAttempts = Number.isInteger( attemptsLeft ) ? attemptsLeft : 8;
		const planContainer = getChildContainerAtIndex( container, planIndex );

		if ( ! planContainer || ! planContainer.model ) {
			if ( remainingAttempts > 0 ) {
				window.setTimeout( function() {
					seedPricingPlanDefaultsWhenReady( container, planIndex, remainingAttempts - 1 );
				}, 40 );
			}

			return;
		}

		if ( hasChildElements( planContainer ) ) {
			return;
		}

		const defaultElements = getPricingPlanDefaultElements();

		if ( ! defaultElements.length ) {
			return;
		}

		defaultElements.forEach( function( element, index ) {
			window.$e.run( 'document/elements/create', {
				container: planContainer,
				model: element,
				options: {
					edit: false,
					at: index,
				},
			} );
		} );

		syncPricingPlanChildPreviewSettingsForIndex( container, planIndex );
	}

	function getPricingPlanContainerPlanId( planContainer ) {
		let planId = '0';

		if ( ! planContainer ) {
			return planId;
		}

		walkDescendantContainers( planContainer, function( childContainer ) {
			if ( '0' !== planId || ! isPricingPlanFieldWidget( getContainerType( childContainer ) ) ) {
				return;
			}

			const childSettings = getContainerSettings( childContainer );
			planId = String( getSettingValue( childSettings, 'preview_plan_id', '0' ) || '0' );
		} );

		return planId;
	}

	function buildElementModelWithIds( element ) {
		const nextElement = $.extend( true, {}, element || {} );

		if ( ! nextElement.id && window.elementorCommon && window.elementorCommon.helpers ) {
			nextElement.id = window.elementorCommon.helpers.getUniqueId();
		}

		nextElement.elements = Array.isArray( nextElement.elements )
			? nextElement.elements.map( buildElementModelWithIds )
			: [];

		return nextElement;
	}

	function buildPricingPlanContainerModel( plan, index ) {
		const planId = String( plan && plan.plan_id ? plan.plan_id : '0' );
		const title = getPricingPlanLabel( plan, Number.isInteger( index ) ? index : 0 );
		const elements = getPricingPlanDefaultElements().map( function( element ) {
			const nextElement = buildElementModelWithIds( element );

			nextElement.settings = $.extend( true, {}, nextElement.settings || {}, {
				preview_plan_id: planId,
			} );

			return nextElement;
		} );

		return {
			elType: 'container',
			isInner: true,
			settings: {
				_title: title,
			},
			elements,
		};
	}

	function getDesiredPricingPlans( plans ) {
		const seen = {};

		return plans.filter( function( plan ) {
			const planId = String( plan && plan.plan_id ? plan.plan_id : '0' );

			if ( '0' === planId || seen[ planId ] ) {
				return false;
			}

			seen[ planId ] = true;

			return true;
		} );
	}

	function getPricingPlanLabel( plan, index ) {
		const fallback = `Pricing Plan ${ index + 1 }`;
		const label = String( plan && plan.label ? plan.label : '' ).trim();

		return label || fallback;
	}

	function updatePricingPlanContainerForPlan( planContainer, plan, index ) {
		if ( ! planContainer ) {
			return;
		}

		const title = getPricingPlanLabel( plan, index );
		const settings = getContainerSettings( planContainer );

		if ( settings && String( getSettingValue( settings, '_title', '' ) || '' ) === title ) {
			return;
		}

		if (
			window.$e &&
			'function' === typeof window.$e.run
		) {
			window.$e.run( 'document/elements/settings', {
				container: planContainer,
				settings: {
					_title: title,
				},
			} );
		}
	}

	function movePricingPlanContainer( parentContainer, childContainer, targetIndex ) {
		if (
			! parentContainer ||
			! childContainer ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return null;
		}

		return window.$e.run( 'document/elements/move', {
			container: childContainer,
			target: parentContainer,
			options: {
				at: targetIndex,
				edit: false,
			},
		} );
	}

	function deletePricingPlanContainer( childContainer ) {
		if (
			! childContainer ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return;
		}

		window.$e.run( 'document/elements/delete', {
			container: childContainer,
			force: true,
		} );
	}

	function syncPricingPlanContainers( container ) {
		if (
			PRICING_PLANS_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return;
		}

		const settings = getContainerSettings( container );
		const plans = getDesiredPricingPlans( normalizeRepeaterItems( getSettingValue( settings, 'plans', [] ) ) );
		const lockKey = `pricing-plans:${ container.id || ( container.model ? container.model.cid : '' ) }`;

		if ( ! lockKey || branchSyncLocks.has( lockKey ) ) {
			return;
		}

		branchSyncLocks.add( lockKey );

		try {
			plans.forEach( function( plan, index ) {
				const planId = String( plan && plan.plan_id ? plan.plan_id : '0' );
				const childContainers = getChildContainers( container );
				let planContainer = childContainers[ index ] || null;

				if ( planContainer && planId === getPricingPlanContainerPlanId( planContainer ) ) {
					updatePricingPlanContainerForPlan( planContainer, plan, index );
					syncPricingPlanChildPreviewSettingsForIndex( container, index );
					return;
				}

				const reusableIndex = childContainers.findIndex( function( childContainer, childIndex ) {
					return childIndex > index && planId === getPricingPlanContainerPlanId( childContainer );
				} );

				if ( -1 !== reusableIndex ) {
					planContainer = movePricingPlanContainer( container, childContainers[ reusableIndex ], index ) || getChildContainerAtIndex( container, index );
					updatePricingPlanContainerForPlan( planContainer, plan, index );
					syncPricingPlanChildPreviewSettingsForIndex( container, index );
					return;
				}

				const remainingPlanIds = plans.slice( index + 1 ).map( function( remainingPlan ) {
					return String( remainingPlan && remainingPlan.plan_id ? remainingPlan.plan_id : '0' );
				} );
				const currentPlanId = planContainer ? getPricingPlanContainerPlanId( planContainer ) : '0';

				if ( planContainer && -1 === remainingPlanIds.indexOf( currentPlanId ) ) {
					updatePricingPlanContainerForPlan( planContainer, plan, index );
					syncPricingPlanChildPreviewSettingsForIndex( container, index );
					return;
				}

				window.$e.run( 'document/elements/create', {
					container: container,
					model: buildPricingPlanContainerModel( plan, index ),
					options: {
						edit: false,
						at: index,
					},
				} );

				seedPricingPlanDefaultsWhenReady( container, index );
			} );

			const currentChildren = getChildContainers( container );

			for ( let index = currentChildren.length - 1; index >= plans.length; index-- ) {
				deletePricingPlanContainer( currentChildren[ index ] );
			}
		} finally {
			branchSyncLocks.delete( lockKey );
		}
	}

	function isPricingPlanFieldWidget( widgetType ) {
		return 'string' === typeof widgetType && 0 === widgetType.indexOf( 'directorist_pricing_plan_' );
	}

	function syncPricingPlanChildPreviewSettingsForIndex( container, planIndex, attemptsLeft ) {
		if ( PRICING_PLANS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const settings = getContainerSettings( container );
		const plans = getDesiredPricingPlans( normalizeRepeaterItems( getSettingValue( settings, 'plans', [] ) ) );
		const plan = plans[ planIndex ] || null;
		const planId = plan ? String( plan.plan_id || '0' ) : '0';

		if ( '0' === planId ) {
			return;
		}

		const remainingAttempts = Number.isInteger( attemptsLeft ) ? attemptsLeft : 8;
		const planContainer = getChildContainerAtIndex( container, planIndex );

		if ( ! planContainer ) {
			if ( remainingAttempts > 0 ) {
				window.setTimeout( function() {
					syncPricingPlanChildPreviewSettingsForIndex( container, planIndex, remainingAttempts - 1 );
				}, 40 );
			}

			return;
		}

		let matchedField = false;

		walkDescendantContainers( planContainer, function( childContainer ) {
			const widgetType = getContainerType( childContainer );

			if ( ! isPricingPlanFieldWidget( widgetType ) ) {
				return;
			}

			const childSettings = getContainerSettings( childContainer );

			if ( ! childSettings ) {
				return;
			}

			matchedField = true;

			if ( String( getSettingValue( childSettings, 'preview_plan_id', '' ) || '' ) !== planId ) {
				if (
					window.$e &&
					'function' === typeof window.$e.run
				) {
					window.$e.run( 'document/elements/settings', {
						container: childContainer,
						settings: {
							preview_plan_id: planId,
						},
					} );
					return;
				}

				if ( 'function' !== typeof childSettings.setExternalChange ) {
					return;
				}

				childSettings.setExternalChange( 'preview_plan_id', planId );

				const childView = getContainerView( childContainer );

				if ( childView && 'function' === typeof childView.render ) {
					window.requestAnimationFrame( function() {
						childView.render();
					} );
				}
			}
		} );

		if ( ! matchedField && remainingAttempts > 0 ) {
			window.setTimeout( function() {
				syncPricingPlanChildPreviewSettingsForIndex( container, planIndex, remainingAttempts - 1 );
			}, 40 );
		}
	}

	function syncPricingPlanChildPreviewSettings( container ) {
		if ( PRICING_PLANS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const settings = getContainerSettings( container );
		const plans = getDesiredPricingPlans( normalizeRepeaterItems( getSettingValue( settings, 'plans', [] ) ) );

		plans.forEach( function( _plan, index ) {
			syncPricingPlanChildPreviewSettingsForIndex( container, index );
		} );
	}

	function seedPricingPlanDefaultsForContainer( container ) {
		if ( PRICING_PLANS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		syncPricingPlanContainers( container );

		const settings = getContainerSettings( container );
		const plans = getDesiredPricingPlans( normalizeRepeaterItems( getSettingValue( settings, 'plans', [] ) ) );

		plans.forEach( function( _plan, index ) {
			seedPricingPlanDefaultsWhenReady( container, index );
		} );

		syncPricingPlanChildPreviewSettings( container );
	}

	function seedAuthorProfileDefaultsWhenReady( container, attemptsLeft ) {
		if (
			AUTHOR_PROFILE_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return;
		}

		const remainingAttempts = Number.isInteger( attemptsLeft ) ? attemptsLeft : 8;

		if ( ! container.model ) {
			if ( remainingAttempts > 0 ) {
				window.setTimeout( function() {
					seedAuthorProfileDefaultsWhenReady( container, remainingAttempts - 1 );
				}, 40 );
			}

			return;
		}

		if ( unwrapLegacyAuthorProfileFieldsWrapper( container ) ) {
			return;
		}

		if ( hasChildElements( container ) ) {
			return;
		}

		const defaultElements = getAuthorProfileDefaultElements();

		if ( ! defaultElements.length ) {
			return;
		}

		defaultElements.forEach( function( element, index ) {
			window.$e.run( 'document/elements/create', {
				container: container,
				model: element,
				options: {
					edit: false,
					at: index,
				},
			} );
		} );
	}

	function seedAuthorProfileDefaultsForContainer( container ) {
		if (
			AUTHOR_PROFILE_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			'function' !== typeof window.$e.run
		) {
			return;
		}

		if ( unwrapLegacyAuthorProfileFieldsWrapper( container ) ) {
			return;
		}

		seedAuthorProfileDefaultsWhenReady( container );
	}

	function refreshAuthorProfileEditorState( container ) {
		if ( AUTHOR_PROFILE_WIDGET !== getContainerType( container ) ) {
			return;
		}

		seedAuthorProfileDefaultsForContainer( container );

		queuePreviewRequest(
			`author-profile:${ container.id || '' }`,
			() => requestAuthorProfilePreview( container ),
			120
		);
	}

	function syncPricingPlanEditorLayout( container ) {
		if ( PRICING_PLANS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );
		const root = view && view.$el
			? view.$el.find( '.directorist-elementor-pricing-plans' ).get( 0 )
			: null;
		const grid = root ? root.querySelector( '.directorist-elementor-pricing-plans__storage' ) : null;

		if ( ! grid ) {
			return;
		}

		const directChildren = Array.prototype.slice.call( grid.children || [] );
		const cards = directChildren.filter( function( element ) {
			return element.classList && element.classList.contains( 'directorist-elementor-pricing-plans__card' );
		} );
		const canvases = directChildren.filter( function( element ) {
			return element.classList && element.classList.contains( 'directorist-elementor-pricing-plans__card-canvas' );
		} );

		canvases.forEach( function( canvas, index ) {
			const card = cards[ index ] || null;
			const target = card ? card.querySelector( '.directorist-elementor-pricing-plans__card-inner' ) : null;

			if ( target && canvas.parentNode !== target ) {
				target.appendChild( canvas );
			}
		} );
	}

	function refreshPricingPlanEditorState( container ) {
		seedPricingPlanDefaultsForContainer( container );
		syncPricingPlanChildPreviewSettings( container );

		window.requestAnimationFrame( function() {
			syncPricingPlanEditorLayout( container );
		} );

		queuePreviewRequest(
			`pricing:${ container.id || '' }`,
			() => requestPricingPlansPreview( container ),
			120
		);
	}

	function syncCardTemplateBranches( container ) {
		if (
			CARD_TEMPLATE_WIDGET !== getContainerType( container ) ||
			! window.$e ||
			typeof window.$e.run !== 'function'
		) {
			return;
		}

		const settings = getContainerSettings( container );
		const branchesCollection =
			settings && typeof settings.get === 'function'
				? settings.get( 'branches' )
				: null;
		const desiredBranches = getDesiredCardBranches( container );
		const lockKey = container.id || ( container.model ? container.model.cid : '' );

		if (
			! lockKey ||
			branchSyncLocks.has( lockKey ) ||
			! desiredBranches.length ||
			! branchesCollection ||
			typeof branchesCollection.at !== 'function'
		) {
			return;
		}

		branchSyncLocks.add( lockKey );

		try {
			const desiredKeys = new Set( desiredBranches.map( ( branch ) => branch.branch_key ) );
			const preservedKeys = new Set();
			const insertedBranchKeys = new Set();
			let currentBranches = normalizeRepeaterItems( branchesCollection );

			for ( let index = currentBranches.length - 1; index >= 0; index-- ) {
				const branchKey = String( currentBranches[ index ]?.branch_key || '' );

				if ( ! desiredKeys.has( branchKey ) || preservedKeys.has( branchKey ) ) {
					window.$e.run( 'document/repeater/remove', {
						container: container,
						name: 'branches',
						index: index,
					} );

					continue;
				}

				preservedKeys.add( branchKey );
			}

			desiredBranches.forEach( ( desiredBranch, desiredIndex ) => {
				currentBranches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );

				let currentIndex = currentBranches.findIndex(
					( branch ) => String( branch.branch_key || '' ) === desiredBranch.branch_key
				);

				if ( -1 === currentIndex ) {
					window.$e.run( 'document/repeater/insert', {
						container: container,
						name: 'branches',
						model: desiredBranch,
						options: {
							at: desiredIndex,
						},
					} );

					insertedBranchKeys.add( desiredBranch.branch_key );
					currentIndex = desiredIndex;
				} else if ( currentIndex !== desiredIndex ) {
					window.$e.run( 'document/repeater/move', {
						container: container,
						name: 'branches',
						sourceIndex: currentIndex,
						targetIndex: desiredIndex,
					} );

					currentIndex = desiredIndex;
				}

				const branchModel = settings.get( 'branches' )?.at( currentIndex );

				if ( branchModel && typeof branchModel.set === 'function' ) {
					const patch = {};

					[ 'branch_key', 'directory_type_id', 'view_type', 'label' ].forEach( ( key ) => {
						if ( branchModel.get( key ) !== desiredBranch[ key ] ) {
							patch[ key ] = desiredBranch[ key ];
						}
					} );

					if ( Object.keys( patch ).length ) {
						branchModel.set( patch );
					}
				}
			} );

			if ( insertedBranchKeys.size ) {
				currentBranches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );

				insertedBranchKeys.forEach( function( branchKey ) {
					const branchIndex = currentBranches.findIndex(
						( branch ) => String( branch.branch_key || '' ) === branchKey
					);

					if ( -1 !== branchIndex ) {
						seedCardBranchDefaultsWhenReady( container, branchIndex );
					}
				} );
			}
		} finally {
			branchSyncLocks.delete( lockKey );
		}
	}

	function getActiveCardBranchContainer( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) ) {
			return null;
		}

		return getChildContainerAtIndex( container, resolveCardBranchIndex( container ) );
	}

	function getFirstChildContainer( container ) {
		if (
			! container ||
			! container.model ||
			typeof container.model.get !== 'function'
		) {
			return null;
		}

		const childElements = container.model.get( 'elements' );

		if ( ! childElements || ! childElements.length ) {
			return null;
		}

		return getChildContainerAtIndex( container, 0 );
	}

	function getRelatedListingsTemplateContainer( container ) {
		if ( RELATED_LISTINGS_WIDGET !== getContainerType( container ) ) {
			return null;
		}

		return getChildContainerAtIndex( container, 0 );
	}

	function getTaxonomyCompositionTemplateContainer( container ) {
		if ( ! isTaxonomyCompositionWidget( getContainerType( container ) ) ) {
			return null;
		}

		return getChildContainerAtIndex( container, 0 );
	}

	function getSingleMapTemplateContainer( container ) {
		if ( SINGLE_MAP_WIDGET !== getContainerType( container ) ) {
			return null;
		}

		return getChildContainerAtIndex( container, 0 );
	}

	function getAuthorProfileTemplateContainer( container ) {
		if ( AUTHOR_PROFILE_WIDGET !== getContainerType( container ) ) {
			return null;
		}

		return container;
	}

	function resolveCompositionTarget( container ) {
		if ( ! container ) {
			return null;
		}

		const cardTemplateAncestor = getClosestAncestorWidget( container, CARD_TEMPLATE_WIDGET );
		if ( cardTemplateAncestor ) {
			if ( CARD_TEMPLATE_WIDGET === getContainerType( cardTemplateAncestor ) ) {
				syncCardTemplateBranches( cardTemplateAncestor );
			}

			return (
				getActiveCardBranchContainer( cardTemplateAncestor ) ||
				getFirstChildContainer( cardTemplateAncestor ) ||
				null
			);
		}

		const relatedListingsAncestor = getClosestAncestorWidget( container, RELATED_LISTINGS_WIDGET );
		if ( relatedListingsAncestor ) {
			return (
				getRelatedListingsTemplateContainer( relatedListingsAncestor ) ||
				getFirstChildContainer( relatedListingsAncestor ) ||
				null
			);
		}

		const pricingPlansAncestor = getClosestAncestorWidget( container, PRICING_PLANS_WIDGET );
		if ( pricingPlansAncestor ) {
			seedPricingPlanDefaultsForContainer( pricingPlansAncestor );

			return getFirstChildContainer( pricingPlansAncestor ) || null;
		}

		const authorProfileAncestor = getClosestAncestorWidget( container, AUTHOR_PROFILE_WIDGET );
		if ( authorProfileAncestor ) {
			seedAuthorProfileDefaultsForContainer( authorProfileAncestor );

			return (
				getAuthorProfileTemplateContainer( authorProfileAncestor ) ||
				getFirstChildContainer( authorProfileAncestor ) ||
				null
			);
		}

		for ( let i = 0; i < TAXONOMY_COMPOSITION_WIDGETS.length; i++ ) {
			const taxonomyAncestor = getClosestAncestorWidget( container, TAXONOMY_COMPOSITION_WIDGETS[ i ] );
			if ( taxonomyAncestor ) {
				return (
					getTaxonomyCompositionTemplateContainer( taxonomyAncestor ) ||
					getFirstChildContainer( taxonomyAncestor ) ||
					null
				);
			}
		}

		const singleMapAncestor = getClosestAncestorWidget( container, SINGLE_MAP_WIDGET );
		if ( singleMapAncestor ) {
			return (
				getSingleMapTemplateContainer( singleMapAncestor ) ||
				getFirstChildContainer( singleMapAncestor ) ||
				null
			);
		}

		if ( CARD_TEMPLATE_WIDGET === getContainerType( container ) ) {
			syncCardTemplateBranches( container );

			return getActiveCardBranchContainer( container ) || getFirstChildContainer( container );
		}

		if ( RELATED_LISTINGS_WIDGET === getContainerType( container ) ) {
			return getRelatedListingsTemplateContainer( container ) || getFirstChildContainer( container );
		}

		if ( PRICING_PLANS_WIDGET === getContainerType( container ) ) {
			seedPricingPlanDefaultsForContainer( container );

			return getFirstChildContainer( container );
		}

		if ( AUTHOR_PROFILE_WIDGET === getContainerType( container ) ) {
			seedAuthorProfileDefaultsForContainer( container );

			return getAuthorProfileTemplateContainer( container ) || getFirstChildContainer( container );
		}

		if ( isTaxonomyCompositionWidget( getContainerType( container ) ) ) {
			return getTaxonomyCompositionTemplateContainer( container ) || getFirstChildContainer( container );
		}

		if ( SINGLE_MAP_WIDGET === getContainerType( container ) ) {
			return getSingleMapTemplateContainer( container ) || getFirstChildContainer( container );
		}

		return null;
	}

	function walkDescendantContainers( container, callback ) {
		if ( ! container || 'function' !== typeof callback ) {
			return;
		}

		const childModels =
			container.model && typeof container.model.get === 'function'
				? container.model.get( 'elements' )
				: null;

		if ( ! childModels || 'function' !== typeof childModels.forEach ) {
			return;
		}

		childModels.forEach( function( childModel ) {
			if (
				! childModel ||
				! window.elementor ||
				'function' !== typeof window.elementor.getContainer
			) {
				return;
			}

			const childContainer = window.elementor.getContainer( childModel.get( 'id' ) );

			if ( ! childContainer ) {
				return;
			}

			callback( childContainer );
			walkDescendantContainers( childContainer, callback );
		} );
	}

	function walkElementModels( model, callback, depth ) {
		if ( ! model || 'function' !== typeof callback ) {
			return;
		}

		const currentDepth = Number.isInteger( depth ) ? depth : 0;

		callback( model, currentDepth );

		if ( 'function' !== typeof model.get ) {
			return;
		}

		const childModels = model.get( 'elements' );

		if ( ! childModels || 'function' !== typeof childModels.forEach ) {
			return;
		}

		childModels.forEach( function( childModel ) {
			walkElementModels( childModel, callback, currentDepth + 1 );
		} );
	}

	function clearLoopDescendantBindings( view ) {
		if ( ! view || 'function' !== typeof view.stopListening ) {
			return;
		}

		const bindings = Array.isArray( view.__directoristLoopDescendantBindings )
			? view.__directoristLoopDescendantBindings
			: [];

		bindings.forEach( function( binding ) {
			if ( binding && binding.target && binding.event && binding.handler ) {
				view.stopListening( binding.target, binding.event, binding.handler );
			}
		} );

		view.__directoristLoopDescendantBindings = [];
	}

	function bindLoopDescendantBindings( view ) {
		if ( ! view || ! view.model || 'function' !== typeof view.listenTo ) {
			return;
		}

		clearLoopDescendantBindings( view );

		if ( HOME_SEARCH_LOOP_WIDGET !== ( view.model.get( 'widgetType' ) || view.model.get( 'elType' ) || '' ) ) {
			return;
		}

		const bindings = [];
		const registerBinding = function( target, eventName, handler ) {
			if ( ! target || ! eventName || 'function' !== typeof handler ) {
				return;
			}

			view.listenTo( target, eventName, handler );
			bindings.push( {
				target: target,
				event: eventName,
				handler: handler,
			} );
		};

		walkElementModels( view.model, function( elementModel, depth ) {
			if ( depth <= 0 || ! elementModel || 'function' !== typeof elementModel.get ) {
				return;
			}

			const settings = elementModel.get( 'settings' );
			const elements = elementModel.get( 'elements' );
			const elementType = elementModel.get( 'widgetType' ) || elementModel.get( 'elType' ) || '';

			if ( HOME_SEARCH_WIDGET === elementType && settings ) {
				registerBinding(
					settings,
					'change:directory_type_ids change:default_directory_type_id',
					view.onDirectoristLoopDescendantSettingsChange
				);
			}

			if ( elements ) {
				registerBinding(
					elements,
					'add remove sort reset update',
					view.onDirectoristLoopDescendantStructureChange
				);
			}
		} );

		view.__directoristLoopDescendantBindings = bindings;
	}

	function clearCardTemplateDescendantBindings( view ) {
		const bindings = Array.isArray( view.__directoristDescendantBindings )
			? view.__directoristDescendantBindings
			: [];

		bindings.forEach( function( binding ) {
			if ( binding && binding.target && binding.event && binding.handler ) {
				view.stopListening( binding.target, binding.event, binding.handler );
			}
		} );

		view.__directoristDescendantBindings = [];
	}

	function bindCardTemplateDescendantBindings( view ) {
		if ( ! view || ! view.model || 'function' !== typeof view.listenTo ) {
			return;
		}

		clearCardTemplateDescendantBindings( view );

		const bindings = [];
		const registerBinding = function( target, eventName, handler ) {
			if ( ! target || ! eventName || 'function' !== typeof handler ) {
				return;
			}

			view.listenTo( target, eventName, handler );
			bindings.push( {
				target: target,
				event: eventName,
				handler: handler,
			} );
		};

		walkElementModels( view.model, function( elementModel, depth ) {
			if ( depth <= 0 || ! elementModel || 'function' !== typeof elementModel.get ) {
				return;
			}

			const settings = elementModel.get( 'settings' );
			const elements = elementModel.get( 'elements' );

			if ( settings ) {
				registerBinding(
					settings,
					'change',
					view.onDirectoristCardTemplateDescendantSettingsChange
				);
			}

			if ( elements ) {
				registerBinding(
					elements,
					'add remove sort reset update',
					view.onDirectoristCardTemplateDescendantStructureChange
				);
			}
		} );

		view.__directoristDescendantBindings = bindings;
	}

	function bindPricingPlanDescendantBindings( view ) {
		if ( ! view || ! view.model || 'function' !== typeof view.listenTo ) {
			return;
		}

		clearCardTemplateDescendantBindings( view );

		const bindings = [];
		const registerBinding = function( target, eventName, handler ) {
			if ( ! target || ! eventName || 'function' !== typeof handler ) {
				return;
			}

			view.listenTo( target, eventName, handler );
			bindings.push( {
				target: target,
				event: eventName,
				handler: handler,
			} );
		};

		walkElementModels( view.model, function( elementModel, depth ) {
			if ( depth <= 0 || ! elementModel || 'function' !== typeof elementModel.get ) {
				return;
			}

			const settings = elementModel.get( 'settings' );
			const elements = elementModel.get( 'elements' );

			if ( settings ) {
				registerBinding(
					settings,
					'change',
					view.onDirectoristPricingPlansDescendantSettingsChange
				);
			}

			if ( elements ) {
				registerBinding(
					elements,
					'add remove sort reset update',
					view.onDirectoristPricingPlansDescendantStructureChange
				);
			}
		} );

		view.__directoristDescendantBindings = bindings;
	}

	function bindPricingPlansRepeaterBindings( view ) {
		if (
			! view ||
			! view.model ||
			'function' !== typeof view.listenTo ||
			'function' !== typeof view.stopListening
		) {
			return;
		}

		const settings = view.model.get( 'settings' );
		const plans = settings && 'function' === typeof settings.get
			? settings.get( 'plans' )
			: null;

		if ( view.__directoristPricingPlansRepeater === plans ) {
			return;
		}

		if ( view.__directoristPricingPlansRepeater ) {
			view.stopListening(
				view.__directoristPricingPlansRepeater,
				'add remove sort reset update change',
				view.onDirectoristPricingPlansStateChange
			);
		}

		view.__directoristPricingPlansRepeater = null;

		if ( plans && 'function' === typeof plans.on ) {
			view.listenTo(
				plans,
				'add remove sort reset update change',
				view.onDirectoristPricingPlansStateChange
			);
			view.__directoristPricingPlansRepeater = plans;
		}
	}

	function syncCardTemplateNavigatorState( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) || ! container.model ) {
			return;
		}

		trackCardTemplateContainer( container );

		const settings = getContainerSettings( container );
		const branches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );
		const activeBranchIndex = resolveCardBranchIndex( container );
		const activeBranch = branches[ activeBranchIndex ] || branches[ 0 ] || null;
		const activeScopeTitle = getActiveCardScopeTitle( container, activeBranch );

		updateModelEditorSettings(
			container.model,
			{
				title: getCardTemplateNavigatorTitle( activeScopeTitle ),
			}
		);

		branches.forEach( ( branch, index ) => {
			const childContainer = getChildContainerAtIndex( container, index );
			const branchTitle = index === activeBranchIndex
				? activeScopeTitle
				: getBranchDisplayTitle( branch );

			if ( childContainer && childContainer.model ) {
				updateModelEditorSettings(
					childContainer.model,
					{
						title: getBranchNavigatorTitle( branchTitle, index === activeBranchIndex ),
						is_hidden: index !== activeBranchIndex,
					}
				);
			}
		} );

		window.requestAnimationFrame( function() {
			syncCardTemplateNavigatorProjection( container, 0 );
		} );
	}

	function syncCardTemplateCanvasState( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );

		if ( ! view || ! view.$el ) {
			return;
		}

		const settings = getContainerSettings( container );
		const branches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );
		const activeBranchIndex = resolveCardBranchIndex( container );
		const activeBranch = branches[ activeBranchIndex ] || branches[ 0 ] || null;
		const activeScopeTitle = getActiveCardScopeTitle( container, activeBranch );
		const activeView = getLoopEditingState( container )
			? getLoopEditingState( container ).activeView
			: String( activeBranch?._view || activeBranch?.view_type || 'grid' );
		const $root = view.$el;

		$root
			.removeClass( cardTemplateViewClasses.join( ' ' ) )
			.addClass( `directorist-elementor-card-template--${ activeView }` )
			.attr( 'data-direl-view', activeView )
			.attr( 'data-direl-active-branch', String( activeBranchIndex ) )
			.attr( 'data-direl-active-branch-title', activeScopeTitle );

		$root
			.find( '.directorist-elementor-card-template__branch' )
			.each( function( index ) {
				const branch = branches[ index ] || null;
				const isActive = index === activeBranchIndex;
				const branchTitle = isActive
					? activeScopeTitle
					: getBranchDisplayTitle( branch );

				$( this )
					.toggleClass( 'is-active', isActive )
					.toggleClass( 'is-inactive', ! isActive )
					.attr( 'data-direl-branch-active', isActive ? 'true' : 'false' )
					.attr( 'data-direl-branch-title', branchTitle )
					.find( '.directorist-elementor-card-template__branch-meta' )
					.text( branchTitle );
			} );

		$root
			.find( '.directorist-elementor-card-template__active-view' )
			.text( getCardActiveViewLabel( activeView ) );
	}

	function syncCardTemplateEditorState( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) ) {
			return;
		}

		trackCardTemplateContainer( container );

		window.requestAnimationFrame( function() {
			syncCardTemplateBranches( container );
			if ( hydrateCardWrapperProxyFromActiveBranch( container ) ) {
				refreshCardTemplateControlPanel( container );
			}
			syncEditorDeviceModeForContainer( container );
			window.$e.run( 'document/repeater/select', {
				container: container,
				index: resolveCardBranchIndex( container ),
				options: {
					useHistory: false,
				},
			} );
			syncCardTemplateNavigatorState( container );
			syncCardTemplateCanvasState( container );
			syncCardTemplateNavigatorProjection( container, 0 );
		} );
	}

	function requestLoopPreview( container ) {
		if ( ! isLoopWidget( getContainerType( container ) ) ) {
			return;
		}

		const view = getContainerView( container );
		const loopPayload = buildLoopPayload( container );

		if ( ! view || ! view.$el || ! loopPayload ) {
			return;
		}

		sendPreviewRequest(
			`loop:${ container.id || '' }`,
			getPreviewConfig().actions.loop,
			{
				loop: loopPayload,
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			const html = response.data.html || '';

			if ( html ) {
				view.$el.find( '.directorist-elementor-loop__state' ).replaceWith( html );
			}

			syncLoopCanvasState( container );
		} );
	}

	function requestCardTemplatePreview( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );
		const loopEditingState = getLoopEditingState( container );
		const $previewSurface = view && view.$el
			? view.$el.find( '.directorist-elementor-card-template__preview-surface' ).first()
			: $();

		if ( ! view || ! view.$el || ! $previewSurface.length || ! container || ! container.model ) {
			return;
		}

		$previewSurface.attr( 'data-direl-preview-state', 'loading' );

		sendPreviewRequest(
			`card:${ container.id || '' }`,
			getPreviewConfig().actions.cardTemplate,
			{
				loop: loopEditingState ? buildLoopPayload( loopEditingState.container ) : null,
				card: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			$previewSurface
				.attr( 'data-direl-preview-state', 'ready' )
				.html( response.data.html || '' );
			syncEditorDeviceModeForContainer( container );
		} ).fail( function() {
			$previewSurface
				.attr( 'data-direl-preview-state', 'error' )
				.html(
					'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">Preview Unavailable</p><p>The active card preview could not be rendered for the current loop scope.</p></div>'
				);
		} );
	}

	function requestPricingPlansPreview( container ) {
		if ( PRICING_PLANS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );
		const $previewSurface = view && view.$el
			? view.$el.find( '.directorist-elementor-pricing-plans__preview-surface' ).first()
			: $();

		if ( ! view || ! view.$el || ! $previewSurface.length || ! container || ! container.model ) {
			return;
		}

		$previewSurface.attr( 'data-direl-preview-state', 'loading' );

		sendPreviewRequest(
			`pricing:${ container.id || '' }`,
			getPreviewConfig().actions.pricingPlans,
			{
				widget: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			$previewSurface
				.attr( 'data-direl-preview-state', 'ready' )
				.html( response.data.html || '' );
			syncEditorDeviceModeForContainer( container );
		} ).fail( function() {
			$previewSurface
				.attr( 'data-direl-preview-state', 'error' )
				.html(
					'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">Preview Unavailable</p><p>The pricing plans preview could not be rendered from the current widget settings.</p></div>'
				);
		} );
	}

	function requestAuthorProfilePreview( container ) {
		if ( AUTHOR_PROFILE_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );
		const $previewSurface = view && view.$el
			? view.$el.find( '.directorist-elementor-author-profile__preview-surface' ).first()
			: $();

		if ( ! view || ! view.$el || ! $previewSurface.length || ! container || ! container.model ) {
			return;
		}

		$previewSurface.attr( 'data-direl-preview-state', 'loading' );

		sendPreviewRequest(
			`author-profile:${ container.id || '' }`,
			getPreviewConfig().actions.authorProfile,
			{
				widget: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			$previewSurface
				.attr( 'data-direl-preview-state', 'ready' )
				.html( response.data.html || '' );
			syncEditorDeviceModeForContainer( container );
		} ).fail( function() {
			$previewSurface
				.attr( 'data-direl-preview-state', 'error' )
				.html(
					'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">Preview Unavailable</p><p>The author profile preview could not be rendered from the current element settings.</p></div>'
				);
		} );
	}

	function syncRelatedListingsEditorState( container ) {
		if ( RELATED_LISTINGS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		trackRelatedListingsContainer( container );

		window.requestAnimationFrame( function() {
			syncRelatedListingsNavigatorProjection( container, 0 );
		} );
	}

	function requestRelatedListingsPreview( container ) {
		if ( RELATED_LISTINGS_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );
		const $previewSurface = view && view.$el
			? view.$el.find( '.directorist-elementor-related-listings__preview-surface' ).first()
			: $();

		if ( ! view || ! view.$el || ! $previewSurface.length || ! container || ! container.model ) {
			return;
		}

		$previewSurface.attr( 'data-direl-preview-state', 'loading' );

		sendPreviewRequest(
			`related:${ container.id || '' }`,
			getPreviewConfig().actions.relatedListings,
			{
				widget: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			$previewSurface
				.attr( 'data-direl-preview-state', 'ready' )
				.html( response.data.html || '' );
		} ).fail( function() {
			$previewSurface
				.attr( 'data-direl-preview-state', 'error' )
				.html(
					'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">Preview Unavailable</p><p>The related listings preview could not be rendered for the current single listing context.</p></div>'
				);
		} );
	}

	function syncTaxonomyCompositionEditorState( container ) {
		if ( ! isTaxonomyCompositionWidget( getContainerType( container ) ) ) {
			return;
		}

		trackTaxonomyCompositionContainer( container );

		window.requestAnimationFrame( function() {
			syncTaxonomyCompositionNavigatorProjection( container, 0 );
		} );
	}

	function requestTaxonomyCompositionPreview( container ) {
		if ( ! isTaxonomyCompositionWidget( getContainerType( container ) ) ) {
			return;
		}

		const view = getContainerView( container );
		const $previewSurface = view && view.$el
			? view.$el.find( '.directorist-elementor-taxonomy-composition__preview-surface' ).first()
			: $();

		if ( ! view || ! view.$el || ! $previewSurface.length || ! container || ! container.model ) {
			return;
		}

		$previewSurface.attr( 'data-direl-preview-state', 'loading' );

		sendPreviewRequest(
			`taxonomy:${ container.id || '' }`,
			getPreviewConfig().actions.taxonomyArchive,
			{
				widget: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			$previewSurface
				.attr( 'data-direl-preview-state', 'ready' )
				.html( response.data.html || '' );

			if ( window.directoristElementorTaxonomySlider && 'function' === typeof window.directoristElementorTaxonomySlider.init ) {
				window.directoristElementorTaxonomySlider.init( $previewSurface.get( 0 ) );
			}
			if ( window.directoristElementorTaxonomySlider && 'function' === typeof window.directoristElementorTaxonomySlider.bindWidgets ) {
				window.directoristElementorTaxonomySlider.bindWidgets( $previewSurface.get( 0 ) );
			}
		} ).fail( function() {
			$previewSurface
				.attr( 'data-direl-preview-state', 'error' )
				.html(
					'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">Preview Unavailable</p><p>The category/location preview could not be rendered for the current widget settings.</p></div>'
				);
		} );
	}

	function syncSingleMapEditorState( container ) {
		if ( SINGLE_MAP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		trackSingleMapContainer( container );

		window.requestAnimationFrame( function() {
			syncSingleMapNavigatorProjection( container, 0 );
		} );
	}

	function requestSingleMapPreview( container ) {
		if ( SINGLE_MAP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );
		const $previewSurface = view && view.$el
			? view.$el.find( '.directorist-elementor-single-map__preview-surface' ).first()
			: $();

		if ( ! view || ! view.$el || ! $previewSurface.length || ! container || ! container.model ) {
			return;
		}

		$previewSurface.attr( 'data-direl-preview-state', 'loading' );

		sendPreviewRequest(
			`single-map:${ container.id || '' }`,
			getPreviewConfig().actions.singleMap,
			{
				widget: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			$previewSurface
				.attr( 'data-direl-preview-state', 'ready' )
				.html( response.data.html || '' );

			triggerSingleMapEditorInit( $previewSurface );
		} ).fail( function() {
			$previewSurface
				.attr( 'data-direl-preview-state', 'error' )
				.html(
					'<div class="directorist-elementor-placeholder"><p class="directorist-elementor-placeholder__title">Preview Unavailable</p><p>The single listing map preview could not be rendered for the current listing context.</p></div>'
				);
		} );
	}

	function triggerSingleMapEditorInit( $previewSurface ) {
		const $ = window.jQuery;

		if ( ! $ || 'function' !== typeof $.fn.triggerHandler ) {
			return;
		}

		function parseSingleMapData( mapElement ) {
			if ( ! mapElement || 'function' !== typeof mapElement.getAttribute ) {
				return null;
			}

			try {
				return JSON.parse( mapElement.getAttribute( 'data-map' ) || '{}' );
			} catch ( error ) {
				return null;
			}
		}

		function resolveSingleMapPosition( mapData ) {
			if ( ! mapData ) {
				return null;
			}

			const defaultLat = parseFloat( mapData.default_latitude );
			const defaultLng = parseFloat( mapData.default_longitude );
			const manualLat = parseFloat( mapData.manual_lat );
			const manualLng = parseFloat( mapData.manual_lng );
			const lat = Number.isFinite( manualLat ) ? manualLat : defaultLat;
			const lng = Number.isFinite( manualLng ) ? manualLng : defaultLng;

			if ( ! Number.isFinite( lat ) || ! Number.isFinite( lng ) ) {
				return null;
			}

			return {
				lat,
				lng,
				zoom: parseInt( mapData.map_zoom_level, 10 ) || 13,
				displayInfo: !! mapData.display_map_info,
				popupHtml: mapData.info_content || '',
				iconHtml: mapData.cat_icon || '<i class="directorist-icon-mask"></i>',
			};
		}

		function initLeafletSingleMap( mapElement ) {
			if ( ! window.L || ! mapElement || mapElement.__direlSingleMapInitialized ) {
				return false;
			}

			if ( mapElement.classList.contains( 'leaflet-container' ) ) {
				mapElement.__direlSingleMapInitialized = true;
				return true;
			}

			const mapData = parseSingleMapData( mapElement );
			const position = resolveSingleMapPosition( mapData );

			if ( ! mapData || ! position ) {
				return false;
			}

			const markerIcon = window.L.divIcon( {
				html: `<div class="atbd_map_shape">${ position.iconHtml }</div>`,
				iconSize: [ 20, 20 ],
				className: 'myDivIcon',
			} );
			const mapInstance = window.L.map( mapElement, {
				scrollWheelZoom: false,
			} ).setView( [ position.lat, position.lng ], position.zoom );
			const marker = window.L.marker( [ position.lat, position.lng ], {
				icon: markerIcon,
			} ).addTo( mapInstance );

			if ( position.displayInfo && position.popupHtml ) {
				marker.bindPopup( position.popupHtml, {
					maxWidth: 400,
				} );

				if ( 'yes' === mapElement.getAttribute( 'data-direl-editor-open-popup' ) ) {
					marker.openPopup();
				}
			}

			window.L.tileLayer( 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
			} ).addTo( mapInstance );

			mapElement.__direlSingleMapInitialized = {
				type: 'leaflet',
				map: mapInstance,
				marker,
			};

			[ 40, 180, 420 ].forEach( function( delay ) {
				window.setTimeout( function() {
					if ( mapInstance && 'function' === typeof mapInstance.invalidateSize ) {
						mapInstance.invalidateSize();
					}

					if ( marker && 'function' === typeof marker.openPopup && 'yes' === mapElement.getAttribute( 'data-direl-editor-open-popup' ) ) {
						marker.openPopup();
					}
				}, delay );
			} );

			return true;
		}

		function initGoogleSingleMap( mapElement ) {
			if (
				! window.google ||
				! window.google.maps ||
				! window.google.maps.Map ||
				! window.google.maps.InfoWindow ||
				! window.google.maps.marker ||
				! window.google.maps.marker.AdvancedMarkerElement ||
				! mapElement ||
				mapElement.__direlSingleMapInitialized
			) {
				return false;
			}

			if ( mapElement.querySelector( '.gm-style' ) ) {
				mapElement.__direlSingleMapInitialized = true;
				return true;
			}

			const mapData = parseSingleMapData( mapElement );
			const position = resolveSingleMapPosition( mapData );

			if ( ! mapData || ! position ) {
				return false;
			}

			const markerShape = document.createElement( 'div' );
			markerShape.className = 'atbd_map_shape';
			markerShape.innerHTML = position.iconHtml;

			const mapInstance = new window.google.maps.Map( mapElement, {
				zoom: position.zoom,
				center: {
					lat: position.lat,
					lng: position.lng,
				},
				mapId: 'single_listing_map',
			} );
			const marker = new window.google.maps.marker.AdvancedMarkerElement( {
				map: mapInstance,
				position: {
					lat: position.lat,
					lng: position.lng,
				},
				content: markerShape,
			} );
			let infoWindow = null;
			let isOpen = false;

			if ( position.displayInfo && position.popupHtml ) {
				infoWindow = new window.google.maps.InfoWindow( {
					content: position.popupHtml,
					maxWidth: 400,
				} );

				marker.addListener( 'click', function() {
					if ( isOpen ) {
						infoWindow.close();
						isOpen = false;
						return;
					}

					try {
						infoWindow.open( {
							anchor: marker,
							map: mapInstance,
						} );
					} catch ( error ) {
						infoWindow.open( mapInstance, marker );
					}

					isOpen = true;
				} );

				if ( 'yes' === mapElement.getAttribute( 'data-direl-editor-open-popup' ) ) {
					window.setTimeout( function() {
						try {
							infoWindow.open( {
								anchor: marker,
								map: mapInstance,
							} );
						} catch ( error ) {
							infoWindow.open( mapInstance, marker );
						}

						isOpen = true;
					}, 160 );
				}
			}

			mapElement.__direlSingleMapInitialized = {
				type: 'google',
				map: mapInstance,
				marker,
				infoWindow,
			};

			return true;
		}

		function ensureSingleMapPreviewInstances( $root ) {
			if ( ! $root || ! $root.length ) {
				return false;
			}

			let initialized = false;

			$root.find( '.directorist-single-map' ).each( function() {
				if ( this.classList.contains( 'leaflet-container' ) || this.querySelector( '.gm-style' ) ) {
					this.__direlSingleMapInitialized = true;
					initialized = true;
					return;
				}

				if ( initGoogleSingleMap( this ) || initLeafletSingleMap( this ) ) {
					initialized = true;
				}
			} );

			return initialized;
		}

		function activateSingleMapPopup( $root ) {
			if ( ! $root || ! $root.length ) {
				return false;
			}

			if ( $root.find( '.leaflet-popup, .gm-style .gm-style-iw-c' ).length ) {
				return true;
			}

			const markerElement =
				$root.find( '.leaflet-marker-icon' ).get( 0 ) ||
				$root.find( '.gm-style .atbd_map_shape' ).get( 0 ) ||
				$root.find( '.leaflet-marker-pane .atbd_map_shape' ).get( 0 ) ||
				null;

			if ( ! markerElement || 'function' !== typeof markerElement.dispatchEvent ) {
				return false;
			}

			markerElement.dispatchEvent(
				new window.MouseEvent( 'click', {
					bubbles: false,
					cancelable: true,
					view: window,
				} )
			);

			return true;
		}

		[ 40, 220, 620, 980, 1380 ].forEach( function( delay ) {
			window.setTimeout( function() {
				const $root = $previewSurface && $previewSurface.length
					? $previewSurface
					: $( '.directorist-elementor-single-map__preview-surface' );
				let needsInit = false;

				$root.find( '.directorist-single-map' ).each( function() {
					const hasLeafletMount = this.classList.contains( 'leaflet-container' );
					const hasGoogleMount = !! this.querySelector( '.gm-style' );

					if ( ! hasLeafletMount && ! hasGoogleMount ) {
						needsInit = true;
					}
				} );

				if ( ! needsInit ) {
					activateSingleMapPopup( $root );
					return;
				}

				if ( ensureSingleMapPreviewInstances( $root ) ) {
					window.setTimeout( function() {
						activateSingleMapPopup( $root );
					}, 120 );
					return;
				}

				if ( 'function' === typeof window.directoristLoadGoogleMap ) {
					window.directoristLoadGoogleMap();
				}

				$( 'body' ).triggerHandler( 'click' );
				window.setTimeout( function() {
					ensureSingleMapPreviewInstances( $root );
				}, 80 );
				window.setTimeout( function() {
					activateSingleMapPopup( $root );
				}, 160 );
			}, delay );
		} );
	}

	function requestLoopUtilityPreview( container, loopContainer ) {
		if ( ! isLoopUtilityWidget( getContainerType( container ) ) ) {
			return;
		}

		const view = getContainerView( container );
		const loopPayload = buildLoopPayload( loopContainer );

		if ( ! view || ! view.$el || ! container || ! container.model || ! loopPayload ) {
			return;
		}

		view.$el.addClass( 'elementor-loading' );

		sendPreviewRequest(
			`utility:${ container.id || container.model.get( 'id' ) || '' }`,
			getPreviewConfig().actions.loopUtility,
			{
				loop: loopPayload,
				widget: serializeElementModel( container.model ),
			}
		).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! view.$el ) {
				return;
			}

			if ( container.model && 'function' === typeof container.model.setHtmlCache ) {
				container.model.setHtmlCache( response.data.html || '' );
			}

			view.$el.removeClass( 'elementor-loading' );

			if ( 'function' === typeof view.render ) {
				view.render();
				return;
			}

			view.$el
				.find( '.elementor-widget-container' )
				.first()
				.html( response.data.html || '' );
		} ).fail( function() {
			view.$el.removeClass( 'elementor-loading' );
		} );
	}

	function syncLoopCanvasState( container ) {
		if ( ! isLoopWidget( getContainerType( container ) ) ) {
			return;
		}

		const view = getContainerView( container );

		if ( ! view || ! view.$el ) {
			return;
		}

		const settings = getContainerSettings( container );
		const activeDirectoryId = String( resolveLoopActiveDirectoryId( settings, container ) || '0' );
		const activeView = resolveLoopPreviewView( settings );
		const $root = view.$el;
		const directoryTabs = getLoopDirectoryTabs( settings, container );
		const $directoryTabs = $root.find( '.directorist-elementor-loop__directory-tabs' ).first();

		if ( $directoryTabs.length ) {
			const currentDirectoryIds = $directoryTabs
				.find( '[data-direl-loop-directory]' )
				.map( function() {
					return String( $( this ).attr( 'data-direl-loop-directory' ) || '' );
				} )
				.get();
			const nextDirectoryIds = directoryTabs.map( function( tab ) {
				return String( tab.id );
			} );

			if ( currentDirectoryIds.join( ',' ) !== nextDirectoryIds.join( ',' ) ) {
				$directoryTabs.empty();

				directoryTabs.forEach( function( tab ) {
					$( '<button />', {
						type: 'button',
						class: 'directorist-elementor-loop__scope-button directorist-elementor-loop__scope-button--directory',
						'data-direl-loop-directory': String( tab.id ),
						text: tab.label,
					} ).appendTo( $directoryTabs );
				} );
			}
		}

		$root
			.attr( 'data-direl-active-directory', activeDirectoryId )
			.attr( 'data-direl-active-view', activeView );

		$root
			.find( '[data-direl-loop-directory]' )
			.each( function() {
				const isActive = String( $( this ).attr( 'data-direl-loop-directory' ) || '' ) === activeDirectoryId;

				$( this ).toggleClass( 'is-active', isActive );
			} );

		$root
			.find( '[data-direl-loop-view]' )
			.each( function() {
				const isActive = String( $( this ).attr( 'data-direl-loop-view' ) || '' ) === activeView;

				$( this ).toggleClass( 'is-active', isActive );
			} );
	}

	function syncLoopDescendantCardTemplates( container ) {
		if ( ! isLoopWidget( getContainerType( container ) ) ) {
			return;
		}

		walkDescendantContainers( container, function( descendantContainer ) {
			if ( CARD_TEMPLATE_WIDGET === getContainerType( descendantContainer ) ) {
				syncCardTemplateEditorState( descendantContainer );
				queuePreviewRequest(
					`card:${ descendantContainer.id || '' }`,
					function() {
						requestCardTemplatePreview( descendantContainer );
					}
				);
			}
		} );
	}

	function syncLoopDescendantUtilityWidgets( container ) {
		if ( ! isLoopWidget( getContainerType( container ) ) ) {
			return;
		}

		walkDescendantContainers( container, function( descendantContainer ) {
			if ( isLoopUtilityWidget( getContainerType( descendantContainer ) ) ) {
				queuePreviewRequest(
					`utility:${ descendantContainer.id || ( descendantContainer.model ? descendantContainer.model.get( 'id' ) : '' ) || '' }`,
					function() {
						requestLoopUtilityPreview( descendantContainer, container );
					}
				);
			}
		} );
	}

	function syncLoopEditorState( container ) {
		if ( ! isLoopWidget( getContainerType( container ) ) ) {
			return;
		}

		window.requestAnimationFrame( function() {
			normalizeLoopScopeSettings( container );
			applyLoopEditorRootState( container );
			syncEditorDeviceModeForContainer( container );
			syncLoopCanvasState( container );
			syncLoopDefaultDirectoryControl( container );
			queuePreviewRequest(
				`loop:${ container.id || '' }`,
				function() {
					requestLoopPreview( container );
				}
			);
			syncLoopDescendantUtilityWidgets( container );
			syncLoopDescendantCardTemplates( container );
		} );
	}

	function getDefaultChildrenModels( container ) {
		if ( ! container || ! container.model ) {
			return [];
		}

		if ( typeof container.model.getDefaultChildren === 'function' ) {
			return container.model.getDefaultChildren();
		}

		return [];
	}

	function ensureCompositionTarget( container ) {
		const existingTarget = resolveCompositionTarget( container );

		if ( existingTarget ) {
			return existingTarget;
		}

		if (
			! container ||
			! container.model ||
			typeof container.model.get !== 'function' ||
			! window.$e ||
			typeof window.$e.run !== 'function'
		) {
			return null;
		}

		const widgetType = container.model.get( 'widgetType' ) || '';
		const childElements = container.model.get( 'elements' );

		if ( ! isDirectoristNestedWidget( widgetType ) || ( childElements && childElements.length ) ) {
			return null;
		}

		getDefaultChildrenModels( container ).forEach( ( childModel, index ) => {
			window.$e.run( 'document/elements/create', {
				container: container,
				model: childModel,
				options: {
					edit: false,
					at: index,
				},
			} );
		} );

		return resolveCompositionTarget( container );
	}

	function selectContainer( container ) {
		container = normalizeContainer( container );

		if (
			! container ||
			! window.$e ||
			typeof window.$e.run !== 'function'
		) {
			return;
		}

		window.$e.run( 'document/elements/select', {
			container: container,
		} );
	}

	function getChildElementIds( container ) {
		const childElements =
			container &&
			container.model &&
			'function' === typeof container.model.get
				? container.model.get( 'elements' )
				: null;

		if ( ! childElements || 'function' !== typeof childElements.map ) {
			return [];
		}

		return childElements
			.map( ( childModel ) => String( childModel && 'function' === typeof childModel.get ? childModel.get( 'id' ) || '' : '' ) )
			.filter( Boolean );
	}

	function resolveInsertedChildContainer( targetContainer, existingChildIds ) {
		const target = normalizeContainer( targetContainer );
		const childElements =
			target &&
			target.model &&
			'function' === typeof target.model.get
				? target.model.get( 'elements' )
				: null;

		if ( ! childElements || ! childElements.length ) {
			return null;
		}

		const existingIds = Array.isArray( existingChildIds ) ? existingChildIds : [];
		let insertedId = '';

		if ( 'function' === typeof childElements.forEach ) {
			childElements.forEach( ( childModel ) => {
				if ( insertedId || ! childModel || 'function' !== typeof childModel.get ) {
					return;
				}

				const childId = String( childModel.get( 'id' ) || '' );

				if ( childId && -1 === existingIds.indexOf( childId ) ) {
					insertedId = childId;
				}
			} );
		}

		if ( ! insertedId && 'function' === typeof childElements.at ) {
			const lastChildModel = childElements.at( childElements.length - 1 );

			if ( lastChildModel && 'function' === typeof lastChildModel.get ) {
				insertedId = String( lastChildModel.get( 'id' ) || '' );
			}
		}

		return insertedId ? getContainerByModelId( insertedId ) : null;
	}

	function selectInsertedChildWhenReady( targetContainer, existingChildIds, attemptsLeft ) {
		const remainingAttempts = Number.isInteger( attemptsLeft ) ? attemptsLeft : 12;
		const insertedContainer = resolveInsertedChildContainer( targetContainer, existingChildIds );

		if ( insertedContainer ) {
			selectContainer( insertedContainer );
			return;
		}

		if ( remainingAttempts <= 0 ) {
			selectContainer( targetContainer );
			return;
		}

		window.requestAnimationFrame( function() {
			selectInsertedChildWhenReady( targetContainer, existingChildIds, remainingAttempts - 1 );
		} );
	}

	function dispatchElementAddedEvent( modelData ) {
		const eventsManager = window.elementorCommon && window.elementorCommon.eventsManager;

		if ( ! eventsManager || typeof eventsManager.dispatchEvent !== 'function' || ! modelData ) {
			return;
		}

		const elType = modelData.elType || '';
		const widgetType = modelData.widgetType || '';
		const elementName = 'widget' === elType ? widgetType : elType;

		eventsManager.dispatchEvent( 'add_element', {
			location: 'editor_panel',
			element_name: elementName,
			element_type: elType,
			widget_type: widgetType,
		} );
	}

	function dropPanelElementIntoContainer( panelElementView, targetContainer ) {
		targetContainer = normalizeContainer( targetContainer );

		if (
			! panelElementView ||
			! panelElementView.model ||
			! targetContainer ||
			! window.$e ||
			typeof window.$e.run !== 'function'
		) {
			return false;
		}

		const widgetType =
			typeof panelElementView.model.get === 'function'
				? panelElementView.model.get( 'widgetType' )
				: '';

		if (
			window.elementor &&
			window.elementor.helpers &&
			typeof window.elementor.helpers.maybeDisableWidget === 'function' &&
			window.elementor.helpers.maybeDisableWidget( widgetType )
		) {
			return true;
		}

		const custom =
			typeof panelElementView.model.get === 'function'
				? panelElementView.model.get( 'custom' )
				: null;

		if (
			custom &&
			custom.isPreset &&
			custom.preset_settings &&
			typeof panelElementView.model.set === 'function'
		) {
			panelElementView.model.set( 'settings', custom.preset_settings );
		}

		const modelData =
			typeof panelElementView.model.toJSON === 'function'
				? panelElementView.model.toJSON()
				: panelElementView.model.attributes || {};
		const existingChildIds = getChildElementIds( targetContainer );

		window.$e.run( 'preview/drop', {
			container: targetContainer,
			options: {
				scrollIntoView: true,
			},
			model: modelData,
		} );

		dispatchElementAddedEvent( modelData );
		selectInsertedChildWhenReady( targetContainer, existingChildIds );

		return true;
	}

	function patchPanelElementAddToPage() {
		if ( panelPatchApplied ) {
			return true;
		}

		const ElementsView =
			window.elementor &&
			window.elementor.modules &&
			window.elementor.modules.layouts &&
			window.elementor.modules.layouts.panel &&
			window.elementor.modules.layouts.panel.pages &&
			window.elementor.modules.layouts.panel.pages.elements &&
			window.elementor.modules.layouts.panel.pages.elements.views
				? window.elementor.modules.layouts.panel.pages.elements.views.Elements
				: null;
		const ElementView =
			ElementsView &&
			ElementsView.prototype &&
			ElementsView.prototype.childView
				? ElementsView.prototype.childView
				: null;

		if (
			! ElementView ||
			! ElementView.prototype ||
			typeof ElementView.prototype.addToPage !== 'function'
		) {
			return false;
		}

		if ( ElementView.prototype.__directoristNestedPatched ) {
			panelPatchApplied = true;

			return true;
		}

		const originalAddToPage = ElementView.prototype.addToPage;

		ElementView.prototype.addToPage = function() {
			const selectedElements =
				typeof this.getSelectedElements === 'function' ? this.getSelectedElements() : [];

			if ( 1 === selectedElements.length ) {
				const selected = selectedElements[ 0 ];
				const selectedContainer =
					selected &&
					selected.view &&
					typeof selected.view.getContainer === 'function'
						? selected.view.getContainer()
						: null;
				const targetContainer = ensureCompositionTarget( selectedContainer );

				if ( targetContainer ) {
					return dropPanelElementIntoContainer( this, targetContainer );
				}
			}

			return originalAddToPage.apply( this, arguments );
		};

		ElementView.prototype.__directoristNestedPatched = true;
		panelPatchApplied = true;

		return true;
	}

	function getProxySelector( widgetType ) {
		if ( PRICING_PLANS_WIDGET === widgetType ) {
			return '.directorist-elementor-pricing-plans, .directorist-elementor-pricing-plans__preview-surface, .directorist-elementor-pricing-plans__tabs-wrap, .directorist-elementor-pricing-plans__grid, .directorist-elementor-pricing-plans__card, .directorist-elementor-pricing-plans__card-inner';
		}

		if ( AUTHOR_PROFILE_WIDGET === widgetType ) {
			return '.directorist-elementor-author-profile, .directorist-elementor-author-profile__preview-surface, .directorist-elementor-author-profile__card, .directorist-elementor-author-profile__header, .directorist-elementor-author-profile__body, .directorist-elementor-author-profile__inner';
		}

		if ( RELATED_LISTINGS_WIDGET === widgetType ) {
			return '.directorist-elementor-related-listings, .directorist-elementor-related-listings__state, .directorist-elementor-related-listings__preview-surface, .directorist-elementor-related-listings__preview-items, .directorist-elementor-related-listings__preview-item';
		}

		if ( isTaxonomyCompositionWidget( widgetType ) ) {
			return '.directorist-elementor-taxonomy-composition, .directorist-elementor-taxonomy-composition__preview-surface, .directorist-elementor-taxonomy-widget, .directorist-elementor-taxonomy-card';
		}

		if ( SINGLE_MAP_WIDGET === widgetType ) {
			return '.directorist-elementor-single-map, .directorist-elementor-single-map__state, .directorist-elementor-single-map__preview-surface, .directorist-elementor-single-map__surface, .directorist-elementor-single-map__popup-card';
		}

		return '.directorist-elementor-card-template, .directorist-elementor-card-template__state, .directorist-elementor-card-template__branches, .directorist-elementor-card-template__preview-cards, .directorist-elementor-card-template__preview-card';
	}

	function getContainerByModelId( modelId ) {
		if (
			! modelId ||
			! window.elementor ||
			'function' !== typeof window.elementor.getContainer
		) {
			return null;
		}

		return normalizeContainer( window.elementor.getContainer( modelId ) || null );
	}

	function resolvePreviewClickContainer( container, eventTarget ) {
		const widgetType = getContainerType( container );
		const view = getContainerView( container );
		let previewSelector = '.directorist-elementor-card-template__preview-surface';

		if ( RELATED_LISTINGS_WIDGET === widgetType ) {
			previewSelector = '.directorist-elementor-related-listings__preview-surface';
		} else if ( AUTHOR_PROFILE_WIDGET === widgetType ) {
			previewSelector = '.directorist-elementor-author-profile__preview-surface';
		} else if ( isTaxonomyCompositionWidget( widgetType ) ) {
			previewSelector = '.directorist-elementor-taxonomy-composition__preview-surface';
		} else if ( SINGLE_MAP_WIDGET === widgetType ) {
			previewSelector = '.directorist-elementor-single-map__preview-surface';
		}
		const previewSurface =
			view && view.$el
				? view.$el.find( previewSelector ).get( 0 )
				: null;

		if ( ! previewSurface || ! eventTarget || ! previewSurface.contains( eventTarget ) ) {
			return null;
		}

		let activeCompositionContainer = getActiveCardBranchContainer( container );

		if ( RELATED_LISTINGS_WIDGET === widgetType ) {
			activeCompositionContainer = getRelatedListingsTemplateContainer( container );
		} else if ( AUTHOR_PROFILE_WIDGET === widgetType ) {
			activeCompositionContainer = getAuthorProfileTemplateContainer( container );
		} else if ( isTaxonomyCompositionWidget( widgetType ) ) {
			activeCompositionContainer = getTaxonomyCompositionTemplateContainer( container );
		} else if ( SINGLE_MAP_WIDGET === widgetType ) {
			activeCompositionContainer = getSingleMapTemplateContainer( container );
		}
		const activeCompositionModelId =
			activeCompositionContainer &&
			activeCompositionContainer.model &&
			'function' === typeof activeCompositionContainer.model.get
				? String( activeCompositionContainer.model.get( 'id' ) || '' )
				: '';
		const previewElement = eventTarget.closest( '.elementor-element[data-id]' );

		if ( previewElement && previewSurface.contains( previewElement ) ) {
			const previewModelId = String( previewElement.getAttribute( 'data-id' ) || '' );

			if ( activeCompositionModelId && previewModelId === activeCompositionModelId ) {
				return container;
			}

			return getContainerByModelId( previewModelId );
		}

		return container;
	}

	function createLoopElementViewClass( BaseView, loopWidgetType ) {
		loopWidgetType = loopWidgetType || LOOP_WIDGET;

		if ( viewCache[ `loop:${ loopWidgetType }` ] ) {
			return viewCache[ `loop:${ loopWidgetType }` ];
		}

		viewCache[ `loop:${ loopWidgetType }` ] = BaseView.extend( {
			getTemplate: function() {
				return Marionette.TemplateCache.get( `#tmpl-elementor-${ loopWidgetType }-content` );
			},

			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				if (
					this.model &&
					'function' === typeof this.model.get &&
					this.model.get( 'editSettings' ) &&
					'function' === typeof this.model.get( 'editSettings' ).set
				) {
					this.model.get( 'editSettings' ).set( 'defaultEditRoute', 'content' );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change:active_directory_type_id change:active_view_type change:directory_type_ids change:default_directory_type_id change:view_type change:columns change:columns_tablet change:columns_mobile change:card_gap',
						this.onDirectoristLoopStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristLoopStateChange
					);
				}

				bindLoopDescendantBindings( this );
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					'click .directorist-elementor-loop__scope-button--directory': 'onDirectoristLoopDirectoryClick',
					'click .directorist-elementor-loop__scope-button--view': 'onDirectoristLoopViewClick',
				} );
			},

			getChildViewContainer: function() {
				const selector = this.isBoxedWidth()
					? '> .e-con-inner > .directorist-elementor-loop__inner'
					: '> .directorist-elementor-loop__inner';

				return this.$el.find( selector );
			},

			getCorrectContainerElement: function() {
				return this.getChildViewContainer();
			},

			getDroppableOptions: function() {
				const options =
					'function' === typeof BaseView.prototype.getDroppableOptions
						? BaseView.prototype.getDroppableOptions.apply( this, arguments )
						: {};

				options.items = '> .elementor-element, > .elementor-empty-view .elementor-first-add';

				return options;
			},

			droppableDestroy: function() {
				const $container = this.getCorrectContainerElement();

				if ( $container && $container.length ) {
					$container.html5Droppable( 'destroy' );
				}
			},

			droppableInitialize: function() {
				const $container = this.getCorrectContainerElement();

				if ( $container && $container.length ) {
					$container.html5Droppable( this.getDroppableOptions() );
				}
			},

			onDirectoristLoopStateChange: function() {
				bindLoopDescendantBindings( this );
				syncLoopEditorState( this.getContainer() );
			},

			onDirectoristLoopDescendantSettingsChange: function() {
				syncLoopEditorState( this.getContainer() );
			},

			onDirectoristLoopDescendantStructureChange: function() {
				bindLoopDescendantBindings( this );
				syncLoopEditorState( this.getContainer() );
			},

			onDirectoristLoopDirectoryClick: function( event ) {
				event.preventDefault();
				event.stopPropagation();

				setSettingValue(
					this.getContainer(),
					'active_directory_type_id',
					String( $( event.currentTarget ).attr( 'data-direl-loop-directory' ) || '0' )
				);
			},

			onDirectoristLoopViewClick: function( event ) {
				event.preventDefault();
				event.stopPropagation();

				const nextView = String( $( event.currentTarget ).attr( 'data-direl-loop-view' ) || 'grid' );

				setSettingValue(
					this.getContainer(),
					'active_view_type',
					nextView
				);
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				applyLoopEditorRootState( this.getContainer() );
				bindLoopDescendantBindings( this );
				ensureLoopContentTabActive( this );
				syncLoopEditorState( this.getContainer() );
			},

			renderOnChange: function() {
				if ( 'function' === typeof BaseView.prototype.renderOnChange ) {
					BaseView.prototype.renderOnChange.apply( this, arguments );
				}

				applyLoopEditorRootState( this.getContainer() );
				bindLoopDescendantBindings( this );
				ensureLoopContentTabActive( this );
				syncLoopEditorState( this.getContainer() );
			},

			onBeforeDestroy: function() {
				clearLoopDescendantBindings( this );

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );

		return viewCache[ `loop:${ loopWidgetType }` ];
	}

	function createNestedViewClass( BaseView ) {
		const selector = getProxySelector( CARD_TEMPLATE_WIDGET );

		return BaseView.extend( {
			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change',
						this.onDirectoristCardTemplateStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristCardTemplateStateChange
					);
				}

				bindCardTemplateDescendantBindings( this );
			},

			getTemplateType: function() {
				return 'js';
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					[ `click ${ selector }` ]: 'onDirectoristCompositionClick',
				} );
			},

			onDirectoristCompositionClick: function( event ) {
				const previewClickContainer = resolvePreviewClickContainer( this.getContainer(), event.target );

				if ( previewClickContainer ) {
					event.preventDefault();
					event.stopPropagation();
					selectContainer( previewClickContainer );
					return;
				}

				const targetContainer = ensureCompositionTarget( this.getContainer() );

				if ( ! targetContainer ) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();

				selectContainer( targetContainer );
			},

			onDirectoristCardTemplateStateChange: function() {
				const settings = getContainerSettings( this.getContainer() );
				const changedKeys = settings && settings.changed
					? Object.keys( settings.changed )
					: [];
				const hasWrapperChange = changedKeys.some( isCardWrapperProxyKey ) || hasCardWrapperGlobalChange( settings, changedKeys );

				if ( hasWrapperChange ) {
					persistActiveCardWrapperDesign( this.getContainer() );
				} else if (
					! changedKeys.length ||
					-1 !== changedKeys.indexOf( 'active_directory_type_id' ) ||
					-1 !== changedKeys.indexOf( 'active_view_type' ) ||
					-1 !== changedKeys.indexOf( 'branches' )
				) {
					if ( hydrateCardWrapperProxyFromActiveBranch( this.getContainer() ) ) {
						refreshCardTemplateControlPanel( this.getContainer() );
					}
				}

				bindCardTemplateDescendantBindings( this );
				syncCardTemplateEditorState( this.getContainer() );
				queuePreviewRequest(
					`card:${ this.getContainer().id || '' }`,
					() => requestCardTemplatePreview( this.getContainer() )
				);
			},

			onDirectoristCardTemplateDescendantSettingsChange: function() {
				queuePreviewRequest(
					`card:${ this.getContainer().id || '' }`,
					() => requestCardTemplatePreview( this.getContainer() ),
					60
				);
			},

			onDirectoristCardTemplateDescendantStructureChange: function() {
				bindCardTemplateDescendantBindings( this );
				queuePreviewRequest(
					`card:${ this.getContainer().id || '' }`,
					() => requestCardTemplatePreview( this.getContainer() ),
					40
				);
			},

			renderHTML: function() {
				const templateType = this.getTemplateType();
				const editModel = this.getEditModel();

				if ( 'js' === templateType ) {
					editModel.setHtmlCache();
					this.render();
					bindCardTemplateDescendantBindings( this );
					syncCardTemplateEditorState( this.getContainer() );
					queuePreviewRequest(
						`card:${ this.getContainer().id || '' }`,
						() => requestCardTemplatePreview( this.getContainer() )
					);
					return;
				}
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				bindCardTemplateDescendantBindings( this );
				syncCardTemplateEditorState( this.getContainer() );
				queuePreviewRequest(
					`card:${ this.getContainer().id || '' }`,
					() => requestCardTemplatePreview( this.getContainer() )
				);
			},

			onBeforeDestroy: function() {
				clearCardTemplateDescendantBindings( this );

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );
	}

	function createPricingPlansViewClass( BaseView ) {
		if ( viewCache[ `pricing:${ PRICING_PLANS_WIDGET }` ] ) {
			return viewCache[ `pricing:${ PRICING_PLANS_WIDGET }` ];
		}

		const selector = getProxySelector( PRICING_PLANS_WIDGET );

		viewCache[ `pricing:${ PRICING_PLANS_WIDGET }` ] = BaseView.extend( {
			getTemplate: function() {
				return Marionette.TemplateCache.get( `#tmpl-elementor-${ PRICING_PLANS_WIDGET }-content` );
			},

			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				if (
					this.model &&
					'function' === typeof this.model.get &&
					this.model.get( 'editSettings' ) &&
					'function' === typeof this.model.get( 'editSettings' ).set
				) {
					this.model.get( 'editSettings' ).set( 'defaultEditRoute', 'content' );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change:plans change:columns change:columns_tablet change:columns_mobile change:gap change:gap_tablet change:gap_mobile change:enable_duration_tabs change:tab_type change:default_duration_key change:default_package_type_key change:default_tab_key',
						this.onDirectoristPricingPlansStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristPricingPlansStateChange
					);
				}

				bindPricingPlansRepeaterBindings( this );
				bindPricingPlanDescendantBindings( this );
			},

			getChildViewContainer: function() {
				const selector = this.isBoxedWidth()
					? '> .e-con-inner > .directorist-elementor-pricing-plans > .directorist-elementor-pricing-plans__storage'
					: '> .directorist-elementor-pricing-plans > .directorist-elementor-pricing-plans__storage';

				const $container = this.$el.find( selector );

				return $container.length
					? $container
					: this.$el.find( '.directorist-elementor-pricing-plans__storage' ).first();
			},

			getCorrectContainerElement: function() {
				return this.getChildViewContainer();
			},

			getDroppableOptions: function() {
				const options =
					'function' === typeof BaseView.prototype.getDroppableOptions
						? BaseView.prototype.getDroppableOptions.apply( this, arguments )
						: {};

				options.items = '> .elementor-element, > .elementor-empty-view .elementor-first-add';

				return options;
			},

			droppableDestroy: function() {
				const $container = this.getCorrectContainerElement();

				if ( $container && $container.length ) {
					$container.html5Droppable( 'destroy' );
				}
			},

			droppableInitialize: function() {
				const $container = this.getCorrectContainerElement();

				if ( $container && $container.length ) {
					$container.html5Droppable( this.getDroppableOptions() );
				}
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					[ `click ${ selector }` ]: 'onDirectoristPricingPlansClick',
				} );
			},

			onDirectoristPricingPlansClick: function( event ) {
				const container = this.getContainer();
				const view = getContainerView( container );
				const root = view && view.$el
					? view.$el.find( '.directorist-elementor-pricing-plans' ).get( 0 )
					: null;
				const clickedElement = event.target && 'function' === typeof event.target.closest
					? event.target
					: null;
				const tabButton = clickedElement
					? clickedElement.closest( '.directorist-elementor-pricing-plans__duration-tab' )
					: null;
				const elementTarget = clickedElement
					? clickedElement.closest( '.elementor-element[data-id]' )
					: null;
				const card = clickedElement
					? clickedElement.closest( '.directorist-elementor-pricing-plans__card' )
					: null;
				const previewSurface = root
					? root.querySelector( '.directorist-elementor-pricing-plans__preview-surface' )
					: null;

				if ( tabButton ) {
					selectContainer( container );
					return;
				}

				if ( previewSurface && clickedElement && previewSurface.contains( clickedElement ) && elementTarget && previewSurface.contains( elementTarget ) ) {
					const targetContainer = getContainerByModelId( elementTarget.getAttribute( 'data-id' ) || '' );

					if ( targetContainer && targetContainer !== container ) {
						event.preventDefault();
						event.stopPropagation();
						selectContainer( targetContainer );
						return;
					}
				}

				if ( previewSurface && clickedElement && previewSurface.contains( clickedElement ) && card && previewSurface.contains( card ) ) {
					const rawIndex = Number.parseInt( card.getAttribute( 'data-direl-plan-index' ) || '-1', 10 );
					const childContainer = rawIndex >= 0 ? getChildContainerAtIndex( container, rawIndex ) : null;

					if ( childContainer ) {
						event.preventDefault();
						event.stopPropagation();
						selectContainer( childContainer );
						return;
					}
				}

				event.preventDefault();
				event.stopPropagation();
				selectContainer( container );
			},

			scheduleDirectoristPricingPlansRefresh: function() {
				if ( this.__directoristPricingPlansRefreshFrame ) {
					return;
				}

				this.__directoristPricingPlansRefreshFrame = window.requestAnimationFrame( () => {
					this.__directoristPricingPlansRefreshFrame = null;
					refreshPricingPlanEditorState( this.getContainer() );
				} );
			},

			onDirectoristPricingPlansStateChange: function() {
				bindPricingPlansRepeaterBindings( this );
				bindPricingPlanDescendantBindings( this );
				this.scheduleDirectoristPricingPlansRefresh();
			},

			onDirectoristPricingPlansDescendantSettingsChange: function() {
				queuePreviewRequest(
					`pricing:${ this.getContainer().id || '' }`,
					() => requestPricingPlansPreview( this.getContainer() ),
					60
				);
			},

			onDirectoristPricingPlansDescendantStructureChange: function() {
				bindPricingPlanDescendantBindings( this );
				this.scheduleDirectoristPricingPlansRefresh();
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				bindPricingPlanDescendantBindings( this );
				this.scheduleDirectoristPricingPlansRefresh();
			},

			renderOnChange: function() {
				if ( 'function' === typeof BaseView.prototype.renderOnChange ) {
					BaseView.prototype.renderOnChange.apply( this, arguments );
				}

				bindPricingPlanDescendantBindings( this );
				this.scheduleDirectoristPricingPlansRefresh();
			},

			onBeforeDestroy: function() {
				if ( this.__directoristPricingPlansRefreshFrame ) {
					window.cancelAnimationFrame( this.__directoristPricingPlansRefreshFrame );
					this.__directoristPricingPlansRefreshFrame = null;
				}

				clearCardTemplateDescendantBindings( this );
				this.__directoristPricingPlansRepeater = null;

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );

		return viewCache[ `pricing:${ PRICING_PLANS_WIDGET }` ];
	}

	function createAuthorProfileViewClass( BaseView ) {
		if ( viewCache[ `author:${ AUTHOR_PROFILE_WIDGET }` ] ) {
			return viewCache[ `author:${ AUTHOR_PROFILE_WIDGET }` ];
		}

		const selector = getProxySelector( AUTHOR_PROFILE_WIDGET );

		viewCache[ `author:${ AUTHOR_PROFILE_WIDGET }` ] = BaseView.extend( {
			getTemplate: function() {
				return Marionette.TemplateCache.get( `#tmpl-elementor-${ AUTHOR_PROFILE_WIDGET }-content` );
			},

			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				if (
					this.model &&
					'function' === typeof this.model.get &&
					this.model.get( 'editSettings' ) &&
					'function' === typeof this.model.get( 'editSettings' ).set
				) {
					this.model.get( 'editSettings' ).set( 'defaultEditRoute', 'content' );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change:preview_listing_id change:preview_author_id change:show_header change:section_title change:display_email',
						this.onDirectoristAuthorProfileStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristAuthorProfileStateChange
					);
				}

				bindCardTemplateDescendantBindings( this );
			},

			getChildViewContainer: function() {
				const selector = this.isBoxedWidth()
					? '> .e-con-inner > .directorist-elementor-author-profile > .directorist-elementor-author-profile__storage'
					: '> .directorist-elementor-author-profile > .directorist-elementor-author-profile__storage';

				const $container = this.$el.find( selector );

				return $container.length
					? $container
					: this.$el.find( '.directorist-elementor-author-profile__storage' ).first();
			},

			getCorrectContainerElement: function() {
				return this.getChildViewContainer();
			},

			getDroppableOptions: function() {
				const options =
					'function' === typeof BaseView.prototype.getDroppableOptions
						? BaseView.prototype.getDroppableOptions.apply( this, arguments )
						: {};

				options.items = '> .elementor-element, > .elementor-empty-view .elementor-first-add';

				return options;
			},

			droppableDestroy: function() {
				const $container = this.getCorrectContainerElement();

				if ( $container && $container.length ) {
					$container.html5Droppable( 'destroy' );
				}
			},

			droppableInitialize: function() {
				const $container = this.getCorrectContainerElement();

				if ( $container && $container.length ) {
					$container.html5Droppable( this.getDroppableOptions() );
				}
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					[ `click ${ selector }` ]: 'onDirectoristAuthorProfileClick',
				} );
			},

			onDirectoristAuthorProfileClick: function( event ) {
				const previewClickContainer = resolvePreviewClickContainer( this.getContainer(), event.target );

				if ( previewClickContainer ) {
					event.preventDefault();
					event.stopPropagation();
					selectContainer( previewClickContainer );
					return;
				}

				const targetContainer = ensureCompositionTarget( this.getContainer() );

				if ( targetContainer ) {
					event.preventDefault();
					event.stopPropagation();
					selectContainer( targetContainer );
					return;
				}

				event.preventDefault();
				event.stopPropagation();
				selectContainer( this.getContainer() );
			},

			scheduleDirectoristAuthorProfileRefresh: function() {
				if ( this.__directoristAuthorProfileRefreshFrame ) {
					return;
				}

				this.__directoristAuthorProfileRefreshFrame = window.requestAnimationFrame( () => {
					this.__directoristAuthorProfileRefreshFrame = null;
					refreshAuthorProfileEditorState( this.getContainer() );
				} );
			},

			onDirectoristAuthorProfileStateChange: function() {
				bindCardTemplateDescendantBindings( this );
				this.scheduleDirectoristAuthorProfileRefresh();
			},

			onDirectoristCardTemplateDescendantSettingsChange: function() {
				queuePreviewRequest(
					`author-profile:${ this.getContainer().id || '' }`,
					() => requestAuthorProfilePreview( this.getContainer() ),
					60
				);
			},

			onDirectoristCardTemplateDescendantStructureChange: function() {
				bindCardTemplateDescendantBindings( this );
				this.scheduleDirectoristAuthorProfileRefresh();
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				bindCardTemplateDescendantBindings( this );
				this.scheduleDirectoristAuthorProfileRefresh();
			},

			renderOnChange: function() {
				if ( 'function' === typeof BaseView.prototype.renderOnChange ) {
					BaseView.prototype.renderOnChange.apply( this, arguments );
				}

				bindCardTemplateDescendantBindings( this );
				this.scheduleDirectoristAuthorProfileRefresh();
			},

			onBeforeDestroy: function() {
				if ( this.__directoristAuthorProfileRefreshFrame ) {
					window.cancelAnimationFrame( this.__directoristAuthorProfileRefreshFrame );
					this.__directoristAuthorProfileRefreshFrame = null;
				}

				clearCardTemplateDescendantBindings( this );

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );

		return viewCache[ `author:${ AUTHOR_PROFILE_WIDGET }` ];
	}

	function createRelatedListingsViewClass( BaseView ) {
		const selector = getProxySelector( RELATED_LISTINGS_WIDGET );

		return BaseView.extend( {
			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change',
						this.onDirectoristRelatedListingsStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristRelatedListingsStateChange
					);
				}

				bindCardTemplateDescendantBindings( this );
			},

			getTemplateType: function() {
				return 'js';
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					[ `click ${ selector }` ]: 'onDirectoristCompositionClick',
				} );
			},

			onDirectoristCompositionClick: function( event ) {
				const previewClickContainer = resolvePreviewClickContainer( this.getContainer(), event.target );

				if ( previewClickContainer ) {
					event.preventDefault();
					event.stopPropagation();
					selectContainer( previewClickContainer );
					return;
				}

				const targetContainer = ensureCompositionTarget( this.getContainer() );

				if ( ! targetContainer ) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();

				selectContainer( targetContainer );
			},

			onDirectoristRelatedListingsStateChange: function() {
				bindCardTemplateDescendantBindings( this );
				syncRelatedListingsEditorState( this.getContainer() );
				queuePreviewRequest(
					`related:${ this.getContainer().id || '' }`,
					() => requestRelatedListingsPreview( this.getContainer() )
				);
			},

			onDirectoristCardTemplateDescendantSettingsChange: function() {
				queuePreviewRequest(
					`related:${ this.getContainer().id || '' }`,
					() => requestRelatedListingsPreview( this.getContainer() ),
					60
				);
			},

			onDirectoristCardTemplateDescendantStructureChange: function() {
				bindCardTemplateDescendantBindings( this );
				queuePreviewRequest(
					`related:${ this.getContainer().id || '' }`,
					() => requestRelatedListingsPreview( this.getContainer() ),
					40
				);
			},

			renderHTML: function() {
				const templateType = this.getTemplateType();
				const editModel = this.getEditModel();

				if ( 'js' === templateType ) {
					editModel.setHtmlCache();
					this.render();
					bindCardTemplateDescendantBindings( this );
					syncRelatedListingsEditorState( this.getContainer() );
					queuePreviewRequest(
						`related:${ this.getContainer().id || '' }`,
						() => requestRelatedListingsPreview( this.getContainer() )
					);
					return;
				}
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				bindCardTemplateDescendantBindings( this );
				syncRelatedListingsEditorState( this.getContainer() );
				queuePreviewRequest(
					`related:${ this.getContainer().id || '' }`,
					() => requestRelatedListingsPreview( this.getContainer() )
				);
			},

			onBeforeDestroy: function() {
				clearCardTemplateDescendantBindings( this );

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );
	}

	function createTaxonomyCompositionViewClass( BaseView, widgetType ) {
		const selector = getProxySelector( widgetType );

		return BaseView.extend( {
			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change',
						this.onDirectoristTaxonomyCompositionStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristTaxonomyCompositionStateChange
					);
				}

				bindCardTemplateDescendantBindings( this );
			},

			getTemplateType: function() {
				return 'js';
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					[ `click ${ selector }` ]: 'onDirectoristCompositionClick',
				} );
			},

			onDirectoristCompositionClick: function( event ) {
				const previewClickContainer = resolvePreviewClickContainer( this.getContainer(), event.target );

				if ( previewClickContainer ) {
					event.preventDefault();
					event.stopPropagation();
					selectContainer( previewClickContainer );
					return;
				}

				const targetContainer = ensureCompositionTarget( this.getContainer() );

				if ( ! targetContainer ) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();

				selectContainer( targetContainer );
			},

			onDirectoristTaxonomyCompositionStateChange: function() {
				bindCardTemplateDescendantBindings( this );
				syncTaxonomyCompositionEditorState( this.getContainer() );
				queuePreviewRequest(
					`taxonomy:${ this.getContainer().id || '' }`,
					() => requestTaxonomyCompositionPreview( this.getContainer() )
				);
			},

			onDirectoristCardTemplateDescendantSettingsChange: function() {
				queuePreviewRequest(
					`taxonomy:${ this.getContainer().id || '' }`,
					() => requestTaxonomyCompositionPreview( this.getContainer() ),
					60
				);
			},

			onDirectoristCardTemplateDescendantStructureChange: function() {
				bindCardTemplateDescendantBindings( this );
				queuePreviewRequest(
					`taxonomy:${ this.getContainer().id || '' }`,
					() => requestTaxonomyCompositionPreview( this.getContainer() ),
					40
				);
			},

			renderHTML: function() {
				const templateType = this.getTemplateType();
				const editModel = this.getEditModel();

				if ( 'js' === templateType ) {
					editModel.setHtmlCache();
					this.render();
					bindCardTemplateDescendantBindings( this );
					syncTaxonomyCompositionEditorState( this.getContainer() );
					queuePreviewRequest(
						`taxonomy:${ this.getContainer().id || '' }`,
						() => requestTaxonomyCompositionPreview( this.getContainer() )
					);
					return;
				}
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				bindCardTemplateDescendantBindings( this );
				syncTaxonomyCompositionEditorState( this.getContainer() );
				queuePreviewRequest(
					`taxonomy:${ this.getContainer().id || '' }`,
					() => requestTaxonomyCompositionPreview( this.getContainer() )
				);
			},

			onBeforeDestroy: function() {
				clearCardTemplateDescendantBindings( this );

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );
	}

	function createSingleMapViewClass( BaseView ) {
		const selector = getProxySelector( SINGLE_MAP_WIDGET );

		return BaseView.extend( {
			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change',
						this.onDirectoristSingleMapStateChange
					);
				}

				if ( elements ) {
					this.listenTo(
						elements,
						'add remove sort reset update',
						this.onDirectoristSingleMapStateChange
					);
				}

				bindCardTemplateDescendantBindings( this );
			},

			getTemplateType: function() {
				return 'js';
			},

			events: function() {
				const parentEvents =
					'function' === typeof BaseView.prototype.events
						? BaseView.prototype.events.apply( this, arguments )
						: ( BaseView.prototype.events || {} );

				return $.extend( {}, parentEvents, {
					[ `click ${ selector }` ]: 'onDirectoristCompositionClick',
				} );
			},

			onDirectoristCompositionClick: function( event ) {
				const previewClickContainer = resolvePreviewClickContainer( this.getContainer(), event.target );

				if ( previewClickContainer ) {
					event.preventDefault();
					event.stopPropagation();
					selectContainer( previewClickContainer );
					return;
				}

				const targetContainer = ensureCompositionTarget( this.getContainer() );

				if ( ! targetContainer ) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();

				selectContainer( targetContainer );
			},

			onDirectoristSingleMapStateChange: function() {
				bindCardTemplateDescendantBindings( this );
				syncSingleMapEditorState( this.getContainer() );
				queuePreviewRequest(
					`single-map:${ this.getContainer().id || '' }`,
					() => requestSingleMapPreview( this.getContainer() )
				);
			},

			onDirectoristCardTemplateDescendantSettingsChange: function() {
				queuePreviewRequest(
					`single-map:${ this.getContainer().id || '' }`,
					() => requestSingleMapPreview( this.getContainer() ),
					60
				);
			},

			onDirectoristCardTemplateDescendantStructureChange: function() {
				bindCardTemplateDescendantBindings( this );
				queuePreviewRequest(
					`single-map:${ this.getContainer().id || '' }`,
					() => requestSingleMapPreview( this.getContainer() ),
					40
				);
			},

			renderHTML: function() {
				const templateType = this.getTemplateType();
				const editModel = this.getEditModel();

				if ( 'js' === templateType ) {
					editModel.setHtmlCache();
					this.render();
					bindCardTemplateDescendantBindings( this );
					syncSingleMapEditorState( this.getContainer() );
					queuePreviewRequest(
						`single-map:${ this.getContainer().id || '' }`,
						() => requestSingleMapPreview( this.getContainer() )
					);
					return;
				}
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				bindCardTemplateDescendantBindings( this );
				syncSingleMapEditorState( this.getContainer() );
				queuePreviewRequest(
					`single-map:${ this.getContainer().id || '' }`,
					() => requestSingleMapPreview( this.getContainer() )
				);
			},

			onBeforeDestroy: function() {
				clearCardTemplateDescendantBindings( this );

				if ( 'function' === typeof BaseView.prototype.onBeforeDestroy ) {
					BaseView.prototype.onBeforeDestroy.apply( this, arguments );
				}
			},
		} );
	}

	function getContainerElementTypeBase() {
		if (
			! window.elementor ||
			! window.elementor.elementsManager ||
			'function' !== typeof window.elementor.elementsManager.getElementTypeClass
		) {
			return null;
		}

		const type = window.elementor.elementsManager.getElementTypeClass( 'container' ) || null;

		return isPromiseLike( type ) ? null : type;
	}

	function createLoopElementTypeClass( BaseTypeInstance, loopWidgetType ) {
		loopWidgetType = loopWidgetType || LOOP_WIDGET;

		if ( viewCache[ `type:${ loopWidgetType }` ] ) {
			return viewCache[ `type:${ loopWidgetType }` ];
		}

		const BaseConstructor = BaseTypeInstance.constructor;
		const BaseView = BaseTypeInstance.getView();
		const BaseModel = BaseTypeInstance.getModel();
		const LoopView = createLoopElementViewClass( BaseView, loopWidgetType );
		const LoopModel = BaseModel.extend( {
			defaults: function() {
				const parentDefaults =
					'function' === typeof BaseModel.prototype.defaults
						? BaseModel.prototype.defaults()
						: ( BaseModel.prototype.defaults || {} );

				return $.extend( true, {}, parentDefaults, {
					defaultEditSettings: $.extend(
						true,
						{},
						parentDefaults.defaultEditSettings || {},
						{
							defaultEditRoute: 'content',
						}
					),
				} );
			},

			initialize: function() {
				const elements = this.get( 'elements' ) || [];

				this.config = getElementTypeConfig( loopWidgetType );

				if ( 0 === elements.length && isElementCreateTrace() ) {
					this.onElementCreate();
				}

				if ( 'function' === typeof BaseModel.prototype.initialize ) {
					BaseModel.prototype.initialize.apply( this, arguments );
				}
			},

			getDefaultChildren: function() {
				const config = this.config || getElementTypeConfig( loopWidgetType );
				const defaultChildren =
					config.default_children ||
					( config.defaults && config.defaults.elements ) ||
					[];

				return cloneDefaultChildren( defaultChildren );
			},

			onElementCreate: function() {
				this.set(
					'elements',
					this.getDefaultChildren().map( ( element ) => this.buildElement( element ) )
				);
			},

			buildElement: function( element ) {
				const childElements = Array.isArray( element.elements )
					? element.elements.map( ( child ) => this.buildElement( child ) )
					: [];

				return {
					elType: element.elType,
					widgetType: element.widgetType,
					id: elementorCommon.helpers.getUniqueId(),
					settings: $.extend( true, {}, element.settings || {} ),
					elements: childElements,
					isInner: !! element.isInner,
					isLocked: !! element.isLocked,
					editor_settings: $.extend( true, {}, element.editor_settings || {} ),
				};
			},
		} );

		viewCache[ loopWidgetType ] = LoopView;
		viewCache[ `type:${ loopWidgetType }` ] = class DirectoristLoopElementType extends BaseConstructor {
			getType() {
				return loopWidgetType;
			}

			getView() {
				return LoopView;
			}

			getEmptyView() {
				return 'function' === typeof BaseTypeInstance.getEmptyView
					? BaseTypeInstance.getEmptyView()
					: LoopView;
			}

			getModel() {
				return LoopModel;
			}
		};

		return viewCache[ `type:${ loopWidgetType }` ];
	}

	function createPricingPlansElementTypeClass( BaseTypeInstance ) {
		if ( viewCache[ `type:${ PRICING_PLANS_WIDGET }` ] ) {
			return viewCache[ `type:${ PRICING_PLANS_WIDGET }` ];
		}

		const BaseConstructor = BaseTypeInstance.constructor;
		const BaseView = BaseTypeInstance.getView();
		const BaseModel = BaseTypeInstance.getModel();
		const PricingPlansView = createPricingPlansViewClass( BaseView );
		const PricingPlansModel = BaseModel.extend( {
			defaults: function() {
				const parentDefaults =
					'function' === typeof BaseModel.prototype.defaults
						? BaseModel.prototype.defaults()
						: ( BaseModel.prototype.defaults || {} );

				return $.extend( true, {}, parentDefaults, {
					defaultEditSettings: $.extend(
						true,
						{},
						parentDefaults.defaultEditSettings || {},
						{
							defaultEditRoute: 'content',
						}
					),
				} );
			},

			initialize: function() {
				const elements = this.get( 'elements' ) || [];

				this.config = getElementTypeConfig( PRICING_PLANS_WIDGET );
				this.set( 'supportRepeaterChildren', true );

				if ( 0 === elements.length && isElementCreateTrace() ) {
					this.onElementCreate();
				}

				if ( 'function' === typeof BaseModel.prototype.initialize ) {
					BaseModel.prototype.initialize.apply( this, arguments );
				}
			},

			getDefaultChildren: function() {
				const config = this.config || getElementTypeConfig( PRICING_PLANS_WIDGET );
				const defaultChildren =
					config.default_children ||
					( config.defaults && config.defaults.elements ) ||
					[];

				return cloneDefaultChildren( defaultChildren );
			},

			onElementCreate: function() {
				this.set(
					'elements',
					this.getDefaultChildren().map( ( element ) => this.buildElement( element ) )
				);
			},

			buildElement: function( element ) {
				const childElements = Array.isArray( element.elements )
					? element.elements.map( ( child ) => this.buildElement( child ) )
					: [];

				return {
					elType: element.elType,
					widgetType: element.widgetType,
					id: elementorCommon.helpers.getUniqueId(),
					settings: $.extend( true, {}, element.settings || {} ),
					elements: childElements,
					isInner: !! element.isInner,
					isLocked: !! element.isLocked,
					editor_settings: $.extend( true, {}, element.editor_settings || {} ),
				};
			},
		} );

		viewCache[ PRICING_PLANS_WIDGET ] = PricingPlansView;
		viewCache[ `type:${ PRICING_PLANS_WIDGET }` ] = class DirectoristPricingPlansElementType extends BaseConstructor {
			getType() {
				return PRICING_PLANS_WIDGET;
			}

			getView() {
				return PricingPlansView;
			}

			getEmptyView() {
				return 'function' === typeof BaseTypeInstance.getEmptyView
					? BaseTypeInstance.getEmptyView()
					: PricingPlansView;
			}

			getModel() {
				return PricingPlansModel;
			}
		};

		return viewCache[ `type:${ PRICING_PLANS_WIDGET }` ];
	}

	function createAuthorProfileElementTypeClass( BaseTypeInstance ) {
		if ( viewCache[ `type:${ AUTHOR_PROFILE_WIDGET }` ] ) {
			return viewCache[ `type:${ AUTHOR_PROFILE_WIDGET }` ];
		}

		const BaseConstructor = BaseTypeInstance.constructor;
		const BaseView = BaseTypeInstance.getView();
		const BaseModel = BaseTypeInstance.getModel();
		const AuthorProfileView = createAuthorProfileViewClass( BaseView );
		const AuthorProfileModel = BaseModel.extend( {
			defaults: function() {
				const parentDefaults =
					'function' === typeof BaseModel.prototype.defaults
						? BaseModel.prototype.defaults()
						: ( BaseModel.prototype.defaults || {} );

				return $.extend( true, {}, parentDefaults, {
					defaultEditSettings: $.extend(
						true,
						{},
						parentDefaults.defaultEditSettings || {},
						{
							defaultEditRoute: 'content',
						}
					),
				} );
			},

			initialize: function() {
				this.normalizeLegacyAuthorProfileElements();
				this.config = getElementTypeConfig( AUTHOR_PROFILE_WIDGET );
				this.set( 'supportRepeaterChildren', true );

				if ( 0 === this.getAuthorProfileElementsLength() && isElementCreateTrace() ) {
					this.onElementCreate();
				}

				if ( 'function' === typeof BaseModel.prototype.initialize ) {
					BaseModel.prototype.initialize.apply( this, arguments );
				}
			},

			getAuthorProfileElementsLength: function() {
				const elements = this.get( 'elements' );

				if ( Array.isArray( elements ) ) {
					return elements.length;
				}

				return elements && Number.isInteger( elements.length ) ? elements.length : 0;
			},

			normalizeLegacyAuthorProfileElements: function() {
				const elements = this.get( 'elements' );
				let first = null;

				if ( Array.isArray( elements ) ) {
					if ( 1 !== elements.length ) {
						return;
					}

					first = elements[ 0 ];
				} else if ( elements && 'function' === typeof elements.at ) {
					if ( 1 !== elements.length ) {
						return;
					}

					first = elements.at( 0 );
				}

				const getValue = function( source, key ) {
					if ( ! source ) {
						return undefined;
					}

					if ( 'function' === typeof source.get ) {
						return source.get( key );
					}

					return source[ key ];
				};
				const firstSettings = getValue( first, 'settings' ) || {};
				const firstTitle = 'function' === typeof firstSettings.get
					? firstSettings.get( '_title' )
					: firstSettings._title;

				if (
					'container' !== getValue( first, 'elType' ) ||
					'Author Profile Fields' !== String( firstTitle || '' )
				) {
					return;
				}

				const childElements = getValue( first, 'elements' );
				const normalizedChildren = Array.isArray( childElements )
					? childElements
					: ( childElements && 'function' === typeof childElements.toJSON ? childElements.toJSON() : [] );

				this.set( 'elements', normalizedChildren );
			},

			getDefaultChildren: function() {
				const config = this.config || getElementTypeConfig( AUTHOR_PROFILE_WIDGET );
				const defaultChildren =
					config.default_children ||
					( config.defaults && config.defaults.elements ) ||
					[];

				return cloneDefaultChildren( defaultChildren );
			},

			onElementCreate: function() {
				this.set(
					'elements',
					this.getDefaultChildren().map( ( element ) => this.buildElement( element ) )
				);
			},

			buildElement: function( element ) {
				const childElements = Array.isArray( element.elements )
					? element.elements.map( ( child ) => this.buildElement( child ) )
					: [];

				return {
					elType: element.elType,
					widgetType: element.widgetType,
					id: elementorCommon.helpers.getUniqueId(),
					settings: $.extend( true, {}, element.settings || {} ),
					elements: childElements,
					isInner: !! element.isInner,
					isLocked: !! element.isLocked,
					editor_settings: $.extend( true, {}, element.editor_settings || {} ),
				};
			},
		} );

		viewCache[ AUTHOR_PROFILE_WIDGET ] = AuthorProfileView;
		viewCache[ `type:${ AUTHOR_PROFILE_WIDGET }` ] = class DirectoristAuthorProfileElementType extends BaseConstructor {
			getType() {
				return AUTHOR_PROFILE_WIDGET;
			}

			getView() {
				return AuthorProfileView;
			}

			getEmptyView() {
				return 'function' === typeof BaseTypeInstance.getEmptyView
					? BaseTypeInstance.getEmptyView()
					: AuthorProfileView;
			}

			getModel() {
				return AuthorProfileModel;
			}
		};

		return viewCache[ `type:${ AUTHOR_PROFILE_WIDGET }` ];
	}

	function getNestedElementTypeBase() {
		if (
			! window.elementor ||
			! window.elementor.modules ||
			! window.elementor.modules.elements ||
			! window.elementor.modules.elements.types
		) {
			return null;
		}

		const baseType =
			window.elementor.modules.elements.types.NestedElementBase ||
			window.elementor.modules.elements.types.NestedElementTypesBase ||
			null;

		if ( isPromiseLike( baseType ) ) {
			return null;
		}

		if ( baseType && isConstructorLike( baseType.default ) ) {
			return baseType.default;
		}

		return isConstructorLike( baseType ) ? baseType : null;
	}

	function createNestedElementTypeClass( BaseType, nestedRepeater, widgetType ) {
		if ( viewCache[ `type:${ widgetType }` ] ) {
			return viewCache[ `type:${ widgetType }` ];
		}

		if (
			! isConstructorLike( BaseType ) ||
			! nestedRepeater ||
			! isConstructorLike( nestedRepeater.NestedModelBase ) ||
			! nestedRepeater.NestedViewBase
		) {
			return null;
		}

		const SafeModel = getSafeNestedModelClass( nestedRepeater, widgetType );
		let NestedView = createNestedViewClass( nestedRepeater.NestedViewBase );

		if ( RELATED_LISTINGS_WIDGET === widgetType ) {
			NestedView = createRelatedListingsViewClass( nestedRepeater.NestedViewBase );
		} else if ( isTaxonomyCompositionWidget( widgetType ) ) {
			NestedView = createTaxonomyCompositionViewClass( nestedRepeater.NestedViewBase, widgetType );
		} else if ( SINGLE_MAP_WIDGET === widgetType ) {
			NestedView = createSingleMapViewClass( nestedRepeater.NestedViewBase );
		}

		viewCache[ widgetType ] = NestedView;
		viewCache[ `type:${ widgetType }` ] = class DirectoristNestedElementType extends BaseType {
			getType() {
				return widgetType;
			}

			getView() {
				return NestedView;
			}

			getEmptyView() {
				if ( 'function' === typeof BaseType.prototype.getEmptyView ) {
					return BaseType.prototype.getEmptyView.call( this );
				}

				return this.getView();
			}

			getModel() {
				return SafeModel;
			}
		};

		return viewCache[ `type:${ widgetType }` ];
	}

	function registerLoopElementType( loopWidgetType ) {
		loopWidgetType = loopWidgetType || LOOP_WIDGET;

		if ( registeredElementTypes[ loopWidgetType ] ) {
			return true;
		}

		const BaseTypeInstance = getContainerElementTypeBase();

		if (
			! BaseTypeInstance ||
			! window.elementor ||
			! window.elementor.elementsManager ||
			typeof window.elementor.elementsManager.registerElementType !== 'function'
		) {
			return false;
		}

		const ElementTypeClass = createLoopElementTypeClass( BaseTypeInstance, loopWidgetType );

		window.elementor.elementsManager.registerElementType(
			new ElementTypeClass()
		);
		registeredElementTypes[ loopWidgetType ] = true;

		return true;
	}

	function registerPricingPlansElementType() {
		if ( registeredElementTypes[ PRICING_PLANS_WIDGET ] ) {
			return true;
		}

		const BaseTypeInstance = getContainerElementTypeBase();

		if (
			! BaseTypeInstance ||
			! window.elementor ||
			! window.elementor.elementsManager ||
			typeof window.elementor.elementsManager.registerElementType !== 'function'
		) {
			return false;
		}

		const ElementTypeClass = createPricingPlansElementTypeClass( BaseTypeInstance );

		window.elementor.elementsManager.registerElementType(
			new ElementTypeClass()
		);
		registeredElementTypes[ PRICING_PLANS_WIDGET ] = true;

		return true;
	}

	function registerAuthorProfileElementType() {
		if ( registeredElementTypes[ AUTHOR_PROFILE_WIDGET ] ) {
			return true;
		}

		const BaseTypeInstance = getContainerElementTypeBase();

		if (
			! BaseTypeInstance ||
			! window.elementor ||
			! window.elementor.elementsManager ||
			typeof window.elementor.elementsManager.registerElementType !== 'function'
		) {
			return false;
		}

		const ElementTypeClass = createAuthorProfileElementTypeClass( BaseTypeInstance );

		window.elementor.elementsManager.registerElementType(
			new ElementTypeClass()
		);
		registeredElementTypes[ AUTHOR_PROFILE_WIDGET ] = true;

		return true;
	}

	function registerNestedElementTypes() {
		const nestedRepeater = getNestedRepeaterExports();
		const BaseType = getNestedElementTypeBase();

		if (
			! nestedRepeater ||
			! BaseType ||
			! window.elementor ||
			! window.elementor.elementsManager ||
			typeof window.elementor.elementsManager.registerElementType !== 'function'
		) {
			return false;
		}

		DIRECTORIST_NESTED_WIDGETS.forEach( ( widgetType ) => {
			if ( registeredElementTypes[ widgetType ] ) {
				return;
			}

			const ElementTypeClass = createNestedElementTypeClass( BaseType, nestedRepeater, widgetType );

			if ( ! ElementTypeClass ) {
				return;
			}

			window.elementor.elementsManager.registerElementType(
				new ElementTypeClass()
			);
			registeredElementTypes[ widgetType ] = true;
		} );

		return DIRECTORIST_NESTED_WIDGETS.every(
			( widgetType ) => !! registeredElementTypes[ widgetType ]
		);
	}

	function ensureNestedCompositionSupport() {
		const loopTypeReady = LOOP_WIDGETS.every( registerLoopElementType );
		const pricingPlansTypeReady = registerPricingPlansElementType();
		const authorProfileTypeReady = registerAuthorProfileElementType();
		const nestedTypesReady = registerNestedElementTypes();
		const panelReady = patchPanelElementAddToPage();
		const navigatorReady = initNavigatorObserver();

		elementTypesRegistered = loopTypeReady && pricingPlansTypeReady && authorProfileTypeReady && nestedTypesReady;

		if ( elementTypesRegistered && panelReady && navigatorReady ) {
			return;
		}

		if ( retryTimer ) {
			return;
		}

		retryTimer = window.setTimeout( function() {
			retryTimer = 0;
			ensureNestedCompositionSupport();
		}, 250 );
	}

	function init() {
		bindResponsiveDeviceBridge();
		ensureNestedCompositionSupport();
		window.requestAnimationFrame( syncAllEditorDeviceModeClasses );

		if (
			! previewLoadedBridgeBound &&
			window.elementor &&
			typeof window.elementor.on === 'function'
		) {
			previewLoadedBridgeBound = true;
			window.elementor.on( 'preview:loaded', function() {
				ensureNestedCompositionSupport();
				window.requestAnimationFrame( syncAllEditorDeviceModeClasses );
			} );
		}
	}

	$( window ).on( 'elementor:init', init );

	if ( window.elementor ) {
		init();
	}
} )( jQuery, window );
