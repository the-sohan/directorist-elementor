( function( $, window, document ) {
	const HIDDEN_CLASS = 'directorist-elementor-panel-hidden';
	const LOOP_WIDGET = 'directorist_listings_loop';
	const CARD_TEMPLATE_WIDGET = 'directorist_listing_card_template';
	const RELATED_LISTINGS_WIDGET = 'directorist_single_listing_related_listings';
	const DIRECTORIST_CATEGORIES = [
		'directorist-listings-archive',
		'directorist-others-fields',
		'directorist-listing-card-preset-fields',
		'directorist-listing-card-custom-fields',
	];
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
		directorist_listing_card_address: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_category: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_pricing: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_phone: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_phone_two: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_email: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_fax: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_website: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_zip_code: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_posted_date: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_view_count: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_rating: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_user_avatar: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_badge_featured: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_badge_favorite: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_badge_new: {
			ancestor: CARD_TEMPLATE_WIDGET,
			allowSingleDocument: true,
		},
		directorist_listing_card_badge_popular: {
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
		directorist_listing_card_custom_text: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_textarea: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_url: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_number: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_date: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_time: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_select: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_radio: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_checkbox: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_color: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_listing_card_custom_file: {
			ancestor: CARD_TEMPLATE_WIDGET,
		},
		directorist_single_listing_back: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_bookmark: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_share: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_report: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_author_info: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_review: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_booking: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_compare: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_claim_listing: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_digital_downloads: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_gallery: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_faq: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_live_chat: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_job_details: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_job_type: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_job_salary: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_job_open_position: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_job_deadline: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_job_application_form: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_contact_owner_form: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_custom_content: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_formgent_form: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
		directorist_single_listing_related_listings: {
			singleDocumentOnly: true,
			disallowAncestor: RELATED_LISTINGS_WIDGET,
		},
	};

	let rafId = null;

	function releasePanelLoadingState() {
		if (
			! document.body ||
			! document.body.classList.contains( 'elementor-panel-loading' ) ||
			! window.$e ||
			'function' !== typeof window.$e.internal ||
			! window.elementor ||
			'function' !== typeof window.elementor.getPanelView
		) {
			return;
		}

		const panelView = window.elementor.getPanelView();

		if ( ! panelView || ! panelView.$el || ! panelView.$el.length ) {
			return;
		}

		try {
			window.$e.internal( 'panel/state-ready' );
		} catch ( error ) {
			if ( window.console && 'function' === typeof window.console.warn ) {
				window.console.warn( 'Directorist panel/state-ready release failed', error );
			}
		}
	}

	function getSelectedContainer() {
		const elementor = window.elementor;
		const selection =
			elementor &&
			elementor.selection &&
			typeof elementor.selection.getElements === 'function'
				? elementor.selection.getElements()
				: [];
		const selected = Array.isArray( selection ) ? selection : [];
		const selectedItem = selected[ 0 ] || null;

		return selectedItem && selectedItem.view && 'function' === typeof selectedItem.view.getContainer
			? selectedItem.view.getContainer()
			: null;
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

	function isDirectoristAnySingleListingDocument() {
		return isDirectoristSingleListingDocument() || isDirectoristDirectorySingleListingDocument();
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

		if ( rule.singleDocumentOnly ) {
			if ( ! isDirectoristAnySingleListingDocument() ) {
				return false;
			}

			if ( selectedContainer && rule.disallowAncestor && hasAncestorWidget( selectedContainer, rule.disallowAncestor ) ) {
				return false;
			}

			return true;
		}

		if ( rule.allowSingleDocument && isDirectoristAnySingleListingDocument() ) {
			return true;
		}

		if ( ! selectedContainer ) {
			return false;
		}

		if ( rule.disallowAncestor && hasAncestorWidget( selectedContainer, rule.disallowAncestor ) ) {
			return false;
		}

		if ( rule.ancestor === CARD_TEMPLATE_WIDGET && CARD_TEMPLATE_WIDGET === getContainerType( selectedContainer ) ) {
			return true;
		}

		return hasAncestorWidget( selectedContainer, rule.ancestor );
	}

	function applyContextRules() {
		try {
			const selectedContainer = getSelectedContainer();

			Object.keys( RULES ).forEach( ( widgetType ) => {
				const visible = canUseWidget( widgetType, selectedContainer );

				document
					.querySelectorAll( `[data-library-element-type="${ widgetType }"]` )
					.forEach( ( element ) => {
						if ( element.hidden !== ! visible ) {
							element.hidden = ! visible;
						}

						if ( element.classList.contains( HIDDEN_CLASS ) !== ! visible ) {
							element.classList.toggle( HIDDEN_CLASS, ! visible );
						}

						if ( element.getAttribute( 'aria-hidden' ) !== ( visible ? 'false' : 'true' ) ) {
							element.setAttribute( 'aria-hidden', visible ? 'false' : 'true' );
						}
					} );
			} );
			suppressDirectorySingleConditionsUi();
		} catch ( error ) {
			if ( window.console && 'function' === typeof window.console.warn ) {
				window.console.warn( 'Directorist editor-context apply failed', error );
			}
		}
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
			releasePanelLoadingState();
		} );
	}

	function init() {
		scheduleApply();

		if ( window.elementor && typeof window.elementor.on === 'function' ) {
			window.elementor.on( 'preview:loaded', scheduleApply );
			window.elementor.on( 'panel:open_editor widget:editor:open', scheduleApply );
		}

		window.setTimeout( scheduleApply, 250 );
		window.setTimeout( scheduleApply, 1000 );
	}

	$( window ).on( 'elementor:init', init );
} )( jQuery, window, document );
