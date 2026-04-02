( function( $, window ) {
	const LOOP_WIDGET = 'directorist_listings_loop';
	const CARD_TEMPLATE_WIDGET = 'directorist_listing_card_template';
	const DIRECTORIST_NESTED_WIDGETS = [ LOOP_WIDGET, CARD_TEMPLATE_WIDGET ];

	let elementTypesRegistered = false;
	let panelPatchApplied = false;
	let retryTimer = 0;

	const registeredElementTypes = {};
	const viewCache = {};
	const modelCache = {};

	function isDirectoristNestedWidget( widgetType ) {
		return -1 !== DIRECTORIST_NESTED_WIDGETS.indexOf( widgetType );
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
					window.$e &&
					window.$e.commands &&
					Array.isArray( window.$e.commands.currentTrace ) &&
					window.$e.commands.currentTrace.includes( 'document/elements/create' ) &&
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

			return component && component.exports ? component.exports : null;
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

	function getContainerView( container ) {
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
		if ( container && Array.isArray( container.children ) && container.children[ index ] ) {
			return container.children[ index ];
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
						return childContainer;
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
				? childView.getContainer()
				: null;
		}

		const childViews = Object.values( view.children._views || {} );
		const childView = childViews[ index ] || null;

		return childView && typeof childView.getContainer === 'function'
			? childView.getContainer()
			: null;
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
		if ( ! settings || typeof settings.get !== 'function' ) {
			return fallback;
		}

		const value = settings.get( key );

		return undefined === value || null === value ? fallback : value;
	}

	function toInt( value ) {
		const parsed = parseInt( value, 10 );

		return Number.isNaN( parsed ) ? 0 : parsed;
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

	function getLoopSlotContainer( container ) {
		if ( LOOP_WIDGET !== getContainerType( container ) ) {
			return null;
		}

		return getChildContainerAtIndex( container, 0 );
	}

	function resolveCardBranchIndex( container ) {
		const settings = getContainerSettings( container );
		const branches = normalizeRepeaterItems( getSettingValue( settings, 'branches', [] ) );
		const activeView = String( getSettingValue( settings, 'active_view_type', 'grid' ) || 'grid' );
		const activeDirectoryId = toInt( getSettingValue( settings, 'active_directory_type_id', 0 ) );
		const matchers = [
			( branch ) =>
				toInt( branch.directory_type_id ) === activeDirectoryId &&
				String( branch.view_type || 'grid' ) === activeView,
			( branch ) =>
				0 === toInt( branch.directory_type_id ) &&
				String( branch.view_type || 'grid' ) === activeView,
			( branch ) => toInt( branch.directory_type_id ) === activeDirectoryId,
			( branch ) => 0 === toInt( branch.directory_type_id ),
		];

		if ( ! branches.length ) {
			return 0;
		}

		for ( let matcherIndex = 0; matcherIndex < matchers.length; matcherIndex++ ) {
			const matchIndex = branches.findIndex( matchers[ matcherIndex ] );

			if ( -1 !== matchIndex ) {
				return matchIndex;
			}
		}

		return 0;
	}

	function getActiveCardBranchContainer( container ) {
		if ( CARD_TEMPLATE_WIDGET !== getContainerType( container ) ) {
			return null;
		}

		return getChildContainerAtIndex( container, resolveCardBranchIndex( container ) );
	}

	function resolveCompositionTarget( container ) {
		if ( ! container ) {
			return null;
		}

		if ( LOOP_WIDGET === getContainerType( container ) ) {
			return getLoopSlotContainer( container );
		}

		if ( CARD_TEMPLATE_WIDGET === getContainerType( container ) ) {
			return getActiveCardBranchContainer( container );
		}

		return null;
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

		window.$e.run( 'preview/drop', {
			container: targetContainer,
			options: {
				scrollIntoView: true,
			},
			model: modelData,
		} );

		dispatchElementAddedEvent( modelData );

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
		if ( LOOP_WIDGET === widgetType ) {
			return '.directorist-elementor-loop, .directorist-elementor-loop__state, .directorist-elementor-loop__inner';
		}

		return '.directorist-elementor-card-template, .directorist-elementor-card-template__state, .directorist-elementor-card-template__branches';
	}

	function createNestedViewClass( BaseView, widgetType ) {
		const selector = getProxySelector( widgetType );

		return BaseView.extend( {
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
				const closestElement = event.target.closest( '.elementor-element' );

				if ( closestElement && closestElement !== this.el ) {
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

			renderHTML: function() {
				const templateType = this.getTemplateType();
				const editModel = this.getEditModel();

				if ( 'js' === templateType ) {
					editModel.setHtmlCache();
					this.render();
					return;
				}

				editModel.renderRemoteServer();
			},
		} );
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

		return (
			window.elementor.modules.elements.types.NestedElementBase ||
			window.elementor.modules.elements.types.NestedElementTypesBase ||
			null
		);
	}

	function createNestedElementTypeClass( BaseType, nestedRepeater, widgetType ) {
		if ( viewCache[ `type:${ widgetType }` ] ) {
			return viewCache[ `type:${ widgetType }` ];
		}

		const SafeModel = getSafeNestedModelClass( nestedRepeater, widgetType );
		const NestedView = createNestedViewClass( nestedRepeater.NestedViewBase, widgetType );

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

	function registerNestedElementTypes() {
		if ( elementTypesRegistered ) {
			return true;
		}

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

			window.elementor.elementsManager.registerElementType(
				new ElementTypeClass()
			);
			registeredElementTypes[ widgetType ] = true;
		} );

		elementTypesRegistered = DIRECTORIST_NESTED_WIDGETS.every(
			( widgetType ) => !! registeredElementTypes[ widgetType ]
		);

		return true;
	}

	function ensureNestedCompositionSupport() {
		const elementTypesReady = registerNestedElementTypes();
		const panelReady = patchPanelElementAddToPage();

		if ( elementTypesReady && panelReady ) {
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
		ensureNestedCompositionSupport();

		if ( window.elementor && typeof window.elementor.on === 'function' ) {
			window.elementor.on( 'preview:loaded', ensureNestedCompositionSupport );
		}
	}

	$( window ).on( 'elementor:init', init );

	if ( window.elementor ) {
		init();
	}
} )( jQuery, window );
