( function( $, window, document ) {
	const HIDDEN_CLASS = 'directorist-elementor-panel-hidden';
	const LOOP_WIDGET = 'directorist_listings_loop';
	const CARD_TEMPLATE_WIDGET = 'directorist_listing_card_template';
	const RULES = {
		directorist_listing_card_template: {
			ancestor: LOOP_WIDGET,
			disallowAncestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listings_search: {
			ancestor: LOOP_WIDGET,
			disallowAncestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listings_header: {
			ancestor: LOOP_WIDGET,
			disallowAncestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listings_filters: {
			ancestor: LOOP_WIDGET,
			disallowAncestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listings_pagination: {
			ancestor: LOOP_WIDGET,
			disallowAncestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_thumbnail: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_title: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_location: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_social_fields: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
	};

	let observer = null;
	let rafId = null;

	function promoteDirectoristCategory() {
		document
			.querySelectorAll( '.elementor-panel-category-directorist-elementor' )
			.forEach( ( category ) => {
				const parent = category.parentElement;

				if ( ! parent || parent.firstElementChild === category ) {
					return;
				}

				parent.prepend( category );
			} );
	}

	function getSelectedContainer() {
		const elementor = window.elementor;
		const selection =
			elementor &&
			elementor.selection &&
			typeof elementor.selection.getElements === 'function'
				? elementor.selection.getElements()
				: [];
		const selected = selection || [];

		return selected[ 0 ] ? selected[ 0 ].view.getContainer() : null;
	}

	function getCurrentDocumentType() {
		if (
			! window.elementor ||
			! window.elementor.documents ||
			typeof window.elementor.documents.getCurrent !== 'function'
		) {
			return '';
		}

		const currentDocument = window.elementor.documents.getCurrent();

		return currentDocument && currentDocument.config ? currentDocument.config.type || '' : '';
	}

	function isDirectoristSingleListingDocument() {
		return 'directorist-single-listing' === getCurrentDocumentType();
	}

	function isDirectoristDirectorySingleListingDocument() {
		return 0 === getCurrentDocumentType().indexOf( 'directorist-single-listing-directory-' );
	}

	function getContainerType( container ) {
		if ( ! container || ! container.model || typeof container.model.get !== 'function' ) {
			return '';
		}

		return container.model.get( 'widgetType' ) || container.model.get( 'elType' ) || '';
	}

	function hasAncestorWidget( container, widgetType ) {
		let current = container;

		while ( current ) {
			if ( widgetType === getContainerType( current ) ) {
				return true;
			}

			current = current.parent || null;
		}

		return false;
	}

	function canUseWidget( widgetType, selectedContainer ) {
		const rule = RULES[ widgetType ];

		if ( ! rule ) {
			return true;
		}

		if ( ! selectedContainer ) {
			return false;
		}

		if ( rule.allowSingleDocument && isDirectoristSingleListingDocument() ) {
			return true;
		}

		if ( rule.disallowAncestor && hasAncestorWidget( selectedContainer, rule.disallowAncestor ) ) {
			return false;
		}

		if ( rule.ancestor === CARD_TEMPLATE_WIDGET && CARD_TEMPLATE_WIDGET === getContainerType( selectedContainer ) ) {
			return true;
		}

		return hasAncestorWidget( selectedContainer, rule.ancestor );
	}

	function updateCategoryVisibility() {
		document
			.querySelectorAll( '.elementor-panel-category-items' )
			.forEach( ( categoryItems ) => {
				const category = categoryItems.closest( '.elementor-panel-category' );

				if ( ! category ) {
					return;
				}

				const hasVisibleWidget = Array.from(
					categoryItems.querySelectorAll( '[data-library-element-type]' )
				).some( ( element ) => ! element.hidden );

				category.hidden = ! hasVisibleWidget;
			} );
	}

	function applyContextRules() {
		const selectedContainer = getSelectedContainer();

		Object.keys( RULES ).forEach( ( widgetType ) => {
			const visible = canUseWidget( widgetType, selectedContainer );

			document
				.querySelectorAll( `[data-library-element-type="${ widgetType }"]` )
				.forEach( ( element ) => {
					element.hidden = ! visible;
					element.classList.toggle( HIDDEN_CLASS, ! visible );
					element.setAttribute( 'aria-hidden', visible ? 'false' : 'true' );
				} );
		} );

		updateCategoryVisibility();
		promoteDirectoristCategory();
		suppressDirectorySingleConditionsUi();
	}

	function suppressDirectorySingleConditionsUi() {
		if ( ! isDirectoristDirectorySingleListingDocument() ) {
			return;
		}

		if (
			window.elementor &&
			window.elementor.config &&
			window.elementor.config.document &&
			window.elementor.config.document.theme_builder &&
			window.elementor.config.document.theme_builder.settings
		) {
			window.elementor.config.document.theme_builder.settings.location = '';
		}

		try {
			const panelView =
				window.elementor && typeof window.elementor.getPanelView === 'function'
					? window.elementor.getPanelView()
					: null;
			const footerView = panelView && panelView.footer ? panelView.footer.currentView : null;

			if ( footerView && typeof footerView.removeSubMenuItem === 'function' ) {
				footerView.removeSubMenuItem( 'saver-options', { name: 'conditions' } );
			}
		} catch ( error ) {
			void error;
		}

		try {
			const component =
				window.$e &&
				window.$e.components &&
				typeof window.$e.components.get === 'function'
					? window.$e.components.get( 'theme-builder-publish' )
					: null;

			if ( component && typeof component.removeTab === 'function' ) {
				component.removeTab( 'conditions' );
			}
		} catch ( error ) {
			void error;
		}
	}

	function scheduleApply() {
		if ( rafId ) {
			return;
		}

		rafId = window.requestAnimationFrame( () => {
			rafId = null;
			applyContextRules();
		} );
	}

	function initObserver() {
		if ( observer ) {
			return;
		}

		observer = new MutationObserver( scheduleApply );
		observer.observe( document.body, {
			childList: true,
			subtree: true,
			attributes: true,
			attributeFilter: [ 'class', 'hidden' ],
		} );
	}

	function init() {
		scheduleApply();
		initObserver();

		document.addEventListener( 'click', scheduleApply, true );
		document.addEventListener( 'keyup', scheduleApply, true );

		if ( window.elementor && typeof window.elementor.on === 'function' ) {
			window.elementor.on( 'preview:loaded', scheduleApply );
		}
	}

	$( window ).on( 'elementor:init', init );
} )( jQuery, window, document );
