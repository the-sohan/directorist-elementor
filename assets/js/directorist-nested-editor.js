( function( $, window ) {
	const LOOP_WIDGET = 'directorist_listings_loop';
	const CARD_TEMPLATE_WIDGET = 'directorist_listing_card_template';
	const DIRECTORIST_NESTED_WIDGETS = [ CARD_TEMPLATE_WIDGET ];

	let elementTypesRegistered = false;
	let panelPatchApplied = false;
	let retryTimer = 0;
	let navigatorObserver = null;
	let navigatorSyncQueued = false;
	const branchSyncLocks = new Set();
	const trackedCardTemplateContainers = new Map();

	const registeredElementTypes = {};
	const viewCache = {};
	const modelCache = {};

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
				cardTemplateTitle: 'Listing Card Template',
				activeBranchPrefix: 'Editing',
			},
		};
	}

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

	function getClosestAncestorWidget( container, widgetType ) {
		let current = container;

		while ( current ) {
			if ( widgetType === getContainerType( current ) ) {
				return current;
			}

			current = current.parent || null;
		}

		return null;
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

	function setSettingValue( container, key, value ) {
		const settings = getContainerSettings( container );

		if ( ! settings || typeof settings.setExternalChange !== 'function' ) {
			return;
		}

		settings.setExternalChange( key, value );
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

	function getLoopDirectoryTabs( settings ) {
		const config = getEditorConfig();
		const directoryOptions = config.directoryOptions || {};
		const selectedDirectoryIds = Array.isArray( getSettingValue( settings, 'directory_type_ids', [] ) )
			? getSettingValue( settings, 'directory_type_ids', [] )
			: [];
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

		pushDirectoryTab( getSettingValue( settings, 'default_directory_type_id', 0 ) );
		pushDirectoryTab( getSettingValue( settings, 'active_directory_type_id', 0 ) );

		return tabs;
	}

	function resolveLoopActiveDirectoryId( settings ) {
		const tabs = getLoopDirectoryTabs( settings );
		const candidates = [
			toInt( getSettingValue( settings, 'active_directory_type_id', 0 ) ),
			toInt( getSettingValue( settings, 'default_directory_type_id', 0 ) ),
		];

		for ( let index = 0; index < candidates.length; index++ ) {
			if ( tabs.some( ( tab ) => tab.id === candidates[ index ] ) ) {
				return candidates[ index ];
			}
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
		const loopTabs = getLoopDirectoryTabs( loopSettings );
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
		const loopContainer = LOOP_WIDGET === getContainerType( container )
			? container
			: getClosestAncestorWidget( container ? container.parent : null, LOOP_WIDGET );
		const loopSettings = getContainerSettings( loopContainer );

		if ( ! loopContainer || ! loopSettings ) {
			return null;
		}

		return {
			container: loopContainer,
			activeView: String( getSettingValue( loopSettings, 'active_view_type', 'grid' ) || 'grid' ),
			activeDirectoryId: resolveLoopActiveDirectoryId( loopSettings ),
		};
	}

	function normalizeLoopScopeSettings( container ) {
		if ( LOOP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const settings = getContainerSettings( container );
		const activeDirectoryId = resolveLoopActiveDirectoryId( settings );
		const defaultDirectoryId = toInt( getSettingValue( settings, 'default_directory_type_id', 0 ) );

		if ( activeDirectoryId > 0 && activeDirectoryId !== toInt( getSettingValue( settings, 'active_directory_type_id', 0 ) ) ) {
			setSettingValue( container, 'active_directory_type_id', String( activeDirectoryId ) );
		}

		if ( activeDirectoryId > 0 && defaultDirectoryId !== activeDirectoryId ) {
			setSettingValue( container, 'default_directory_type_id', String( activeDirectoryId ) );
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
		let missingNavigatorItems = false;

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

	function initNavigatorObserver() {
		const navigatorRoot = document.getElementById( 'elementor-navigator' );

		if ( navigatorObserver || ! navigatorRoot || 'undefined' === typeof MutationObserver ) {
			return !! navigatorRoot;
		}

		navigatorObserver = new MutationObserver( function() {
			queueTrackedCardTemplateNavigatorSync();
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
			: String( getSettingValue( settings, 'active_view_type', 'grid' ) || 'grid' );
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

	function resolveCompositionTarget( container ) {
		if ( ! container ) {
			return null;
		}

		if ( CARD_TEMPLATE_WIDGET === getContainerType( container ) ) {
			syncCardTemplateBranches( container );

			return getActiveCardBranchContainer( container );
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

		$root.attr( 'data-dgbi-active-branch', String( activeBranchIndex ) );
		$root.attr( 'data-dgbi-active-branch-title', activeScopeTitle );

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
					.attr( 'data-dgbi-branch-active', isActive ? 'true' : 'false' )
					.attr( 'data-dgbi-branch-title', branchTitle )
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

	function syncLoopCanvasState( container ) {
		if ( LOOP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		const view = getContainerView( container );

		if ( ! view || ! view.$el ) {
			return;
		}

		const settings = getContainerSettings( container );
		const activeDirectoryId = String( resolveLoopActiveDirectoryId( settings ) || '0' );
		const activeView = String( getSettingValue( settings, 'active_view_type', 'grid' ) || 'grid' );
		const $root = view.$el;

		$root
			.attr( 'data-dgbi-active-directory', activeDirectoryId )
			.attr( 'data-dgbi-active-view', activeView );

		$root
			.find( '[data-dgbi-loop-directory]' )
			.each( function() {
				const isActive = String( $( this ).attr( 'data-dgbi-loop-directory' ) || '' ) === activeDirectoryId;

				$( this ).toggleClass( 'is-active', isActive );
			} );

		$root
			.find( '[data-dgbi-loop-view]' )
			.each( function() {
				const isActive = String( $( this ).attr( 'data-dgbi-loop-view' ) || '' ) === activeView;

				$( this ).toggleClass( 'is-active', isActive );
			} );
	}

	function syncLoopDescendantCardTemplates( container ) {
		if ( LOOP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		walkDescendantContainers( container, function( descendantContainer ) {
			if ( CARD_TEMPLATE_WIDGET === getContainerType( descendantContainer ) ) {
				syncCardTemplateEditorState( descendantContainer );
			}
		} );
	}

	function syncLoopEditorState( container ) {
		if ( LOOP_WIDGET !== getContainerType( container ) ) {
			return;
		}

		window.requestAnimationFrame( function() {
			normalizeLoopScopeSettings( container );
			syncLoopCanvasState( container );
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

	function getProxySelector() {
		return '.directorist-elementor-card-template, .directorist-elementor-card-template__state, .directorist-elementor-card-template__branches';
	}

	function createLoopElementViewClass( BaseView ) {
		if ( viewCache[ `loop:${ LOOP_WIDGET }` ] ) {
			return viewCache[ `loop:${ LOOP_WIDGET }` ];
		}

		viewCache[ `loop:${ LOOP_WIDGET }` ] = BaseView.extend( {
			getTemplate: function() {
				return Marionette.TemplateCache.get( `#tmpl-elementor-${ LOOP_WIDGET }-content` );
			},

			initialize: function() {
				if ( 'function' === typeof BaseView.prototype.initialize ) {
					BaseView.prototype.initialize.apply( this, arguments );
				}

				const settings = this.model.get( 'settings' );
				const elements = this.model.get( 'elements' );

				if ( settings ) {
					this.listenTo(
						settings,
						'change:active_directory_type_id change:active_view_type change:directory_type_ids change:default_directory_type_id',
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
				syncLoopEditorState( this.getContainer() );
			},

			onDirectoristLoopDirectoryClick: function( event ) {
				event.preventDefault();
				event.stopPropagation();

				setSettingValue(
					this.getContainer(),
					'active_directory_type_id',
					String( $( event.currentTarget ).attr( 'data-dgbi-loop-directory' ) || '0' )
				);
			},

			onDirectoristLoopViewClick: function( event ) {
				event.preventDefault();
				event.stopPropagation();

				setSettingValue(
					this.getContainer(),
					'active_view_type',
					String( $( event.currentTarget ).attr( 'data-dgbi-loop-view' ) || 'grid' )
				);
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				syncLoopEditorState( this.getContainer() );
			},

			renderOnChange: function() {
				if ( 'function' === typeof BaseView.prototype.renderOnChange ) {
					BaseView.prototype.renderOnChange.apply( this, arguments );
				}

				syncLoopEditorState( this.getContainer() );
			},
		} );

		return viewCache[ `loop:${ LOOP_WIDGET }` ];
	}

	function createNestedViewClass( BaseView ) {
		const selector = getProxySelector();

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
						'change:active_directory_type_id change:active_view_type change:branches',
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

			onDirectoristCardTemplateStateChange: function() {
				syncCardTemplateEditorState( this.getContainer() );
			},

			renderHTML: function() {
				const templateType = this.getTemplateType();
				const editModel = this.getEditModel();

				if ( 'js' === templateType ) {
					editModel.setHtmlCache();
					this.render();
					syncCardTemplateEditorState( this.getContainer() );
					return;
				}

				editModel.renderRemoteServer();
			},

			onRender: function() {
				if ( 'function' === typeof BaseView.prototype.onRender ) {
					BaseView.prototype.onRender.apply( this, arguments );
				}

				syncCardTemplateEditorState( this.getContainer() );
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

		return window.elementor.elementsManager.getElementTypeClass( 'container' ) || null;
	}

	function createLoopElementTypeClass( BaseTypeInstance ) {
		if ( viewCache[ `type:${ LOOP_WIDGET }` ] ) {
			return viewCache[ `type:${ LOOP_WIDGET }` ];
		}

		const BaseConstructor = BaseTypeInstance.constructor;
		const BaseView = BaseTypeInstance.getView();
		const LoopView = createLoopElementViewClass( BaseView );

		viewCache[ LOOP_WIDGET ] = LoopView;
		viewCache[ `type:${ LOOP_WIDGET }` ] = class DirectoristLoopElementType extends BaseConstructor {
			getType() {
				return LOOP_WIDGET;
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
				return BaseTypeInstance.getModel();
			}
		};

		return viewCache[ `type:${ LOOP_WIDGET }` ];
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
		const NestedView = createNestedViewClass( nestedRepeater.NestedViewBase );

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

	function registerLoopElementType() {
		if ( registeredElementTypes[ LOOP_WIDGET ] ) {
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

		const ElementTypeClass = createLoopElementTypeClass( BaseTypeInstance );

		window.elementor.elementsManager.registerElementType(
			new ElementTypeClass()
		);
		registeredElementTypes[ LOOP_WIDGET ] = true;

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
		const loopTypeReady = registerLoopElementType();
		const nestedTypesReady = registerNestedElementTypes();
		const panelReady = patchPanelElementAddToPage();
		const navigatorReady = initNavigatorObserver();

		elementTypesRegistered = loopTypeReady && nestedTypesReady;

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
