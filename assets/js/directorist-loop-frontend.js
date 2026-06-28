( function( $, window, document ) {
	const config = window.directoristElementorV4Frontend || {};
	const LOOP_SELECTOR = '.directorist-elementor-loop[data-direl-loop-id]';
	const HOME_SEARCH_SELECTOR = '.directorist-elementor-homepage-search';
	const HOME_SEARCH_LOOP_SELECTOR = '.directorist-elementor-homepage-search-loop';
	const HOME_SEARCH_FORM_SELECTOR = `${ HOME_SEARCH_SELECTOR } form.directorist-search-form, ${ HOME_SEARCH_SELECTOR } form.directorist-basic-search, ${ HOME_SEARCH_SELECTOR } form.directorist-advanced-search`;
	const MOBILE_MEDIA_QUERY = '(max-width: 991px)';
	const pendingRequests = new Map();
	const LOOP_FORM_SELECTOR = `${ LOOP_SELECTOR } form.directorist-search-form, ${ LOOP_SELECTOR } form.directorist-basic-search, ${ LOOP_SELECTOR } form.directorist-advanced-search, ${ LOOP_SELECTOR } form.directorist-advanced-filter__form`;
	let infiniteScrollCheckScheduled = false;

	function debounce( callback, delay ) {
		let timeoutId = 0;

		return function( ...args ) {
			const context = this;

			window.clearTimeout( timeoutId );
			timeoutId = window.setTimeout( function() {
				callback.apply( context, args );
			}, delay );
		};
	}

	function toInt( value, fallback = 0 ) {
		const parsed = parseInt( value, 10 );

		return Number.isFinite( parsed ) ? parsed : fallback;
	}

	function getLoopRoot( element ) {
		const $element = $( element );

		return $element.closest( LOOP_SELECTOR );
	}

	function isMobileViewport() {
		return window.matchMedia( MOBILE_MEDIA_QUERY ).matches;
	}

	function normalizeKey( key ) {
		return String( key || '' ).replace( /\[\]$/, '' );
	}

	function normalizeRequestScalarValue( value ) {
		if ( Array.isArray( value ) ) {
			value = value[ 0 ];
		}

		return String( value || '' ).trim();
	}

	function appendFieldValue( target, key, value ) {
		const normalizedKey = normalizeKey( key );

		if ( '' === normalizedKey ) {
			return;
		}

		if ( undefined === target[ normalizedKey ] ) {
			target[ normalizedKey ] = value;
			return;
		}

		if ( target[ normalizedKey ] === value ) {
			return;
		}

		if ( Array.isArray( target[ normalizedKey ] ) ) {
			if ( ! target[ normalizedKey ].includes( value ) ) {
				target[ normalizedKey ].push( value );
			}
			return;
		}

		target[ normalizedKey ] = [ target[ normalizedKey ], value ];
	}

	function collectLoopRequestVars( $loop ) {
		const requestVars = {};

		$loop.find( 'form.directorist-search-form, form.directorist-advanced-filter__form' ).each( function() {
			const formData = new window.FormData( this );

			formData.forEach( function( value, key ) {
				appendFieldValue( requestVars, key, value );
			} );
		} );

		return requestVars;
	}

	function collectFormRequestVars( form ) {
		const requestVars = {};

		if ( ! form ) {
			return requestVars;
		}

		const formData = new window.FormData( form );

		formData.forEach( function( value, key ) {
			appendFieldValue( requestVars, key, value );
		} );

		return requestVars;
	}

	function getHomepageSearchRoot( element ) {
		return $( element ).closest( HOME_SEARCH_SELECTOR );
	}

	function parseCsvIds( value ) {
		return String( value || '' )
			.split( ',' )
			.map( function( item ) {
				return toInt( item, 0 );
			} )
			.filter( function( item, index, values ) {
				return item > 0 && values.indexOf( item ) === index;
			} );
	}

	function resolveDirectoryIdFromRequest( requestVars, $search ) {
		const requestedId = toInt( requestVars.directory_type_id || requestVars.directory_type, 0 );

		if ( requestedId > 0 ) {
			return requestedId;
		}

		const activeTabId = toInt(
			$search.find( '.directorist-type-nav__list__current .directorist-type-nav__link, .directorist-type-nav__link.active' ).first().attr( 'data-listing_type_id' ),
			0
		);

		if ( activeTabId > 0 ) {
			return activeTabId;
		}

		return toInt( $search.attr( 'data-default-directory-type-id' ), 0 );
	}

	function appendHomepageSearchContext( requestVars, $search ) {
		const directoryIds = parseCsvIds( $search.attr( 'data-directory-type-ids' ) );
		const defaultDirectoryId = toInt( $search.attr( 'data-default-directory-type-id' ), 0 );

		requestVars.directorist_home_search = '1';

		if ( directoryIds.length ) {
			requestVars.directory_type_ids = directoryIds.join( ',' );
		}

		if ( defaultDirectoryId > 0 ) {
			requestVars.default_directory_type_id = String( defaultDirectoryId );
		}

		if ( ! requestVars.directory_type && ! requestVars.directory_type_id ) {
			const activeTabId = toInt(
				$search.find( '.directorist-type-nav__list__current .directorist-type-nav__link, .directorist-type-nav__link.active' ).first().attr( 'data-listing_type_id' ),
				0
			);

			if ( activeTabId > 0 ) {
				requestVars.directory_type_id = String( activeTabId );
			}
		}

		return requestVars;
	}

	function stopNativeEvent( event ) {
		event.preventDefault();
		event.stopPropagation();
		if ( 'function' === typeof event.stopImmediatePropagation ) {
			event.stopImmediatePropagation();
		}
	}

	function isHomepageSearchResultContext( $search ) {
		if ( '1' === String( $search.attr( 'data-home-search-result-context' ) || '' ) ) {
			return true;
		}

		try {
			return '0' !== String( new window.URL( window.location.href ).searchParams.get( 'directorist_home_search' ) || '0' );
		} catch ( error ) {
			return false;
		}
	}

	function findHomepageSearchLoop( element ) {
		const $currentLoop = $( element ).closest( `${ LOOP_SELECTOR }${ HOME_SEARCH_LOOP_SELECTOR }` );

		if ( $currentLoop.length ) {
			return $currentLoop;
		}

		return $( `${ LOOP_SELECTOR }${ HOME_SEARCH_LOOP_SELECTOR }` ).first();
	}

	function redirectHomepageSearch( form, $search ) {
		const searchElement = $search.get( 0 );
		if ( searchElement && '1' === searchElement.dataset.direlHomeSearchRouting ) {
			return;
		}

		if ( searchElement ) {
			searchElement.dataset.direlHomeSearchRouting = '1';
			window.setTimeout( function() {
				delete searchElement.dataset.direlHomeSearchRouting;
			}, 750 );
		}

		const targetUrl = String( $search.attr( 'data-home-search-result-url' ) || config.homeSearchResultUrl || '' );
		const requestVars = appendHomepageSearchContext( collectFormRequestVars( form ), $search );

		delete requestVars.paged;

		let url;

		try {
			url = new window.URL( targetUrl || window.location.href, window.location.origin );
		} catch ( error ) {
			url = new window.URL( window.location.href );
		}

		Object.keys( requestVars ).forEach( function( key ) {
			const value = requestVars[ key ];

			url.searchParams.delete( key );

			if ( Array.isArray( value ) ) {
				value.forEach( function( item ) {
					url.searchParams.append( key, item );
				} );
				return;
			}

			if ( undefined !== value && null !== value && '' !== String( value ) ) {
				url.searchParams.set( key, value );
			}
		} );

		const openedWindow = window.open( url.toString(), '_blank', 'noopener' );
		if ( openedWindow ) {
			try {
				openedWindow.opener = null;
			} catch ( error ) {}
		}
	}

	function replaceHomepageSearchMarkup( $target, markup ) {
		if ( ! $target.length || 'string' !== typeof markup || '' === markup.trim() ) {
			return;
		}

		$target.html( markup );
	}

	function refreshStandaloneHomepageSearchFields( $search, trigger ) {
		if ( ! $search.length || ! config.ajaxUrl || ! config.nonce ) {
			return;
		}

		const $link = $( trigger );
		const activeDirectoryId = toInt( $link.attr( 'data-listing_type_id' ), 0 );
		const directorySlug = String( $link.attr( 'data-listing_type' ) || '' );
		const directoryType = directorySlug || extractUrlQueryValue( $link.attr( 'href' ), 'directory_type' ) || 'all';
		const data = {
			action: config.homeSearchFormAction || 'directorist_elementor_v4_render_homepage_search_form',
			nonce: config.nonce,
			directory_type: directoryType,
			directory_type_ids: String( $search.attr( 'data-directory-type-ids' ) || '' ),
			default_directory_type_id: String( $search.attr( 'data-default-directory-type-id' ) || '' ),
		};

		if ( activeDirectoryId > 0 ) {
			data.directory_type_id = activeDirectoryId;
		}

		$search.addClass( 'atbdp-form-fade' );

		$.ajax( {
			url: config.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data,
		} ).done( function( response ) {
			if ( ! response || ! response.success || ! response.data ) {
				return;
			}

			replaceHomepageSearchMarkup(
				$search.find( '.directorist-elementor-listings-search__nav, .directorist-elementor-listings-search-nav' ).first(),
				response.data.nav
			);
			replaceHomepageSearchMarkup(
				$search.find( '.directorist-elementor-listings-search__form, .directorist-elementor-listings-archive-search-form' ).first(),
				response.data.form
			);

			$search.find( "input[name='directory_type']" ).val( directoryType );
			window.dispatchEvent( new window.CustomEvent( 'directorist-search-form-nav-tab-reloaded' ) );
			window.dispatchEvent( new window.CustomEvent( 'directorist-instant-search-reloaded' ) );
			document.body.dispatchEvent( new window.CustomEvent( 'directorist-reload-select2-fields' ) );
		} ).always( function() {
			$search.removeClass( 'atbdp-form-fade' );
		} );
	}

	function activateHomepageSearchDirectory( trigger ) {
		const $link = $( trigger );
		const $search = getHomepageSearchRoot( trigger );

		if ( ! $search.length ) {
			return;
		}

		const activeDirectoryId = toInt( $link.attr( 'data-listing_type_id' ), 0 );
		const directorySlug = String( $link.attr( 'data-listing_type' ) || '' );
		const directoryType = directorySlug || extractUrlQueryValue( $link.attr( 'href' ), 'directory_type' ) || 'all';

		$search
			.find( '.directorist-type-nav__list' )
			.removeClass( 'directorist-type-nav__list__current current' );
		$link
			.closest( '.directorist-type-nav__list' )
			.addClass( 'directorist-type-nav__list__current current' );
		$search.find( "input[name='directory_type']" ).val( directoryType );

		if ( ! isHomepageSearchResultContext( $search ) ) {
			refreshStandaloneHomepageSearchFields( $search, trigger );
			return;
		}

		const form = $search.find( 'form.directorist-search-form, form.directorist-basic-search, form.directorist-advanced-search' ).get( 0 );
		const $loop = findHomepageSearchLoop( trigger );

		if ( ! form || ! $loop.length ) {
			return;
		}

		resetHomepageSearchFormForDirectoryChange( $search, directoryType );

		const requestVars = appendHomepageSearchContext( collectFormRequestVars( form ), $search );
		requestVars.directory_type = directoryType;
		requestVars.paged = 1;

		requestLoopRender( $loop, {
			activeDirectoryId,
			requestVars,
		} );
	}

	function extractUrlQueryValue( url, key ) {
		if ( ! url ) {
			return '';
		}

		try {
			const parsedUrl = new window.URL( url, window.location.origin );

			return String( parsedUrl.searchParams.get( key ) || '' );
		} catch ( error ) {
			return '';
		}
	}

	function resolveCurrentSortValue( $loop ) {
		if ( ! $loop.length ) {
			return '';
		}

		const $activeSortLink = $loop
			.find( '.directorist-sortby-dropdown .directorist-dropdown__links__single-js.active' )
			.first();
		const activeSortValue = normalizeRequestScalarValue(
			extractUrlQueryValue( $activeSortLink.attr( 'data-link' ), 'sort' ) ||
			extractUrlQueryValue( $activeSortLink.attr( 'href' ), 'sort' )
		);

		if ( '' !== activeSortValue ) {
			return activeSortValue;
		}

		return normalizeRequestScalarValue(
			$loop.find( "input[name='sort']" ).first().val()
		);
	}

	function syncDirectoryTypeInputs( $loop, directoryType ) {
		if ( ! $loop.length ) {
			return;
		}

		const normalizedDirectoryType = String( directoryType || 'all' );

		$loop.find( "input[name='directory_type']" ).val( normalizedDirectoryType );
	}

	function resetLoopFormsForDirectoryChange( $loop, directoryType ) {
		if ( ! $loop.length ) {
			return;
		}

		$loop.find( 'form.directorist-search-form, form.directorist-advanced-filter__form' ).each( function() {
			resetLoopForm( $( this ) );
		} );

		syncDirectoryTypeInputs( $loop, directoryType );
	}

	function resetHomepageSearchFormForDirectoryChange( $search, directoryType ) {
		if ( ! $search.length ) {
			return;
		}

		$search.find( 'form.directorist-search-form, form.directorist-basic-search, form.directorist-advanced-search' ).each( function() {
			resetLoopForm( $( this ) );
		} );

		$search.find( "input[name='directory_type']" ).val( String( directoryType || 'all' ) );
	}

	function resolveFloatingFilterRoot( element ) {
		const $loop = getLoopRoot( element );

		if ( ! $loop.length ) {
			return null;
		}

		return $loop
			.find( '.directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating' )
			.get( 0 ) || null;
	}

	function openFloatingFilter( floatingRoot ) {
		if ( ! floatingRoot ) {
			return;
		}

		floatingRoot.classList.add( 'is-mobile-floating-open' );
	}

	function closeFloatingFilter( floatingRoot ) {
		if ( ! floatingRoot ) {
			return;
		}

		floatingRoot.classList.remove( 'is-mobile-floating-open' );
	}

	function closeAllFloatingFilters() {
		document.querySelectorAll(
			`${ LOOP_SELECTOR } .directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating.is-mobile-floating-open`
		).forEach( closeFloatingFilter );
	}

	function isFormResetting( element ) {
		const formElement = element instanceof window.Element ? element.closest( 'form' ) : null;

		return !! ( formElement && 'true' === formElement.dataset.direlResetting );
	}

	function requestLoopFirstPage( element ) {
		const $loop = getLoopRoot( element );

		if ( ! $loop.length ) {
			return;
		}

		requestLoopRender( $loop, {
			requestVars: {
				paged: 1,
			},
		} );
	}

	function setInfinitePaginationLoadingState( $loop, isLoading ) {
		const $pagination = $loop
			.find( '.directorist-elementor-listings-pagination[data-pagination-mode="infinite_scroll"]' )
			.first();

		if ( ! $pagination.length ) {
			return;
		}

		$pagination.toggleClass( 'is-loading', !! isLoading );

		const $loadingTemplate = $pagination
			.find( '.directorist-elementor-listings-pagination__loading-template' )
			.first();

		if ( ! $loadingTemplate.length ) {
			return;
		}

		if ( isLoading ) {
			$loadingTemplate.removeAttr( 'hidden' );
			return;
		}

		$loadingTemplate.attr( 'hidden', 'hidden' );
	}

	function getInfiniteAppendTarget( $loop ) {
		return $loop.find( '.directorist-elementor-loop__cards' ).first();
	}

	function shouldAutoLoadInfinitePage( $loop ) {
		if ( ! $loop.length || $loop.hasClass( 'directorist-elementor-loop--loading' ) ) {
			return false;
		}

		const $pagination = $loop
			.find( '.directorist-elementor-listings-pagination[data-pagination-mode="infinite_scroll"]' )
			.first();

		if ( ! $pagination.length || $pagination.hasClass( 'is-loading' ) ) {
			return false;
		}

		if ( ! getInfiniteAppendTarget( $loop ).length ) {
			return false;
		}

		return toInt( $loop.attr( 'data-current-page' ), 1 ) < toInt( $loop.attr( 'data-max-pages' ), 1 );
	}

	function handleInfiniteScroll() {
		const scrollBottom = window.scrollY + window.innerHeight;

		$( LOOP_SELECTOR ).each( function() {
			const $loop = $( this );

			if ( ! shouldAutoLoadInfinitePage( $loop ) ) {
				return;
			}

			const $appendTarget = getInfiniteAppendTarget( $loop );

			if ( ! $appendTarget.length ) {
				return;
			}

			const targetBottom = $appendTarget.offset().top + $appendTarget.outerHeight();

			if ( scrollBottom < targetBottom ) {
				return;
			}

			requestLoopRender( $loop, {
				appendMode: true,
				requestVars: {
					paged: Math.max( 1, toInt( $loop.attr( 'data-current-page' ), 1 ) + 1 ),
				},
			} );
		} );
	}

	function scheduleInfiniteScrollCheck() {
		if ( infiniteScrollCheckScheduled ) {
			return;
		}

		infiniteScrollCheckScheduled = true;
		( window.requestAnimationFrame || window.setTimeout )( function() {
			infiniteScrollCheckScheduled = false;
			handleInfiniteScroll();
		}, 16 );
	}

	function buildState( $loop, overrides = {} ) {
		const requestVars = Object.assign( {}, collectLoopRequestVars( $loop ), overrides.requestVars || {} );
		const activeView = String(
			overrides.activeView || $loop.attr( 'data-direl-view' ) || 'grid'
		);
		const currentSort = normalizeRequestScalarValue(
			overrides.sort || requestVars.sort || resolveCurrentSortValue( $loop )
		);

		if ( '' !== activeView ) {
			requestVars.view = activeView;
		}

		if ( '' !== currentSort ) {
			requestVars.sort = currentSort;
		} else {
			delete requestVars.sort;
		}

		const authorId = toInt( $loop.attr( 'data-direl-author' ), 0 );
		if ( authorId > 0 && ! requestVars.author_id ) {
			requestVars.author_id = authorId;
		}

		return {
			requestVars,
			activeDirectoryId: toInt(
				overrides.activeDirectoryId !== undefined ? overrides.activeDirectoryId : $loop.attr( 'data-direl-directory' ),
				0
			),
			activeView,
			appendMode: !! overrides.appendMode,
		};
	}

	function applyLoopAttributes( $currentLoop, $newLoop ) {
		[ 'class', 'style', 'data-atts', 'data-direl-view', 'data-direl-directory', 'data-direl-author', 'data-display-mode', 'data-pagination-type', 'data-listings-count', 'data-current-page', 'data-max-pages', 'data-direl-instance', 'data-direl-post-id', 'data-direl-request-post-id' ].forEach( function( attributeName ) {
			const attributeValue = $newLoop.attr( attributeName );

			if ( undefined === attributeValue ) {
				$currentLoop.removeAttr( attributeName );
				return;
			}

			$currentLoop.attr( attributeName, attributeValue );
		} );
	}

	function parseLoopMarkup( html ) {
		const $markup = $( $.parseHTML( html, document, true ) );

		return $markup.filter( LOOP_SELECTOR ).add( $markup.find( LOOP_SELECTOR ) ).first();
	}

	function applyRenderedLoop( $loop, html, appendMode ) {
		const $newLoop = parseLoopMarkup( html );

		if ( ! $newLoop.length ) {
			return;
		}

		if ( appendMode ) {
			const $currentCards = $loop.find( '.directorist-elementor-loop__cards' ).first();
			const $newCards = $newLoop.find( '.directorist-elementor-loop__cards' ).first();

			if ( $currentCards.length && $newCards.length ) {
				$currentCards.append( $newCards.children( '.directorist-elementor-loop__item' ) );
				applyLoopAttributes( $loop, $newLoop );

				const $currentPagination = $loop.find( '.directorist-elementor-listings-pagination' ).first();
				const $newPagination = $newLoop.find( '.directorist-elementor-listings-pagination' ).first();

				if ( $currentPagination.length && $newPagination.length ) {
					$currentPagination.replaceWith( $newPagination );
				} else if ( $currentPagination.length && ! $newPagination.length ) {
					$currentPagination.remove();
				}

				window.dispatchEvent( new window.CustomEvent( 'directorist-instant-search-reloaded' ) );
				window.dispatchEvent( new window.CustomEvent( 'directorist-reload-listings-map-archive' ) );
				document.body.dispatchEvent( new window.CustomEvent( 'directorist-reload-select2-fields' ) );
				scheduleInfiniteScrollCheck();

				return;
			}
		}

		$loop.replaceWith( $newLoop );
		window.dispatchEvent( new window.CustomEvent( 'directorist-instant-search-reloaded' ) );
		window.dispatchEvent( new window.CustomEvent( 'directorist-reload-listings-map-archive' ) );
		document.body.dispatchEvent( new window.CustomEvent( 'directorist-reload-select2-fields' ) );
		scheduleInfiniteScrollCheck();
	}

	function setLoopLoadingState( $loop, isLoading ) {
		$loop.toggleClass( 'directorist-elementor-loop--loading', !! isLoading );
	}

	function requestLoopRender( $loop, overrides = {} ) {
		if ( ! $loop.length || ! config.ajaxUrl || ! config.action || ! config.nonce ) {
			return;
		}

		const loopId = String( $loop.attr( 'data-direl-loop-id' ) || '' );
		const state = buildState( $loop, overrides );
		const payload = {
			postId: toInt( $loop.attr( 'data-direl-post-id' ) || config.currentDocumentId || config.currentPostId, 0 ),
			requestPostId: toInt( $loop.attr( 'data-direl-request-post-id' ) || config.currentRequestPostId || config.currentPostId, 0 ),
			loopId,
			state,
		};

		if ( pendingRequests.has( loopId ) ) {
			pendingRequests.get( loopId ).abort();
		}

		setLoopLoadingState( $loop, true );
		setInfinitePaginationLoadingState( $loop, !! state.appendMode );

		const xhr = $.ajax( {
			url: config.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: config.action,
				nonce: config.nonce,
				payload: JSON.stringify( payload ),
			},
		} ).done( function( response ) {
			if ( ! response || ! response.success || ! response.data || ! response.data.html ) {
				return;
			}

			applyRenderedLoop( $loop, response.data.html, !! state.appendMode );
		} ).always( function() {
			pendingRequests.delete( loopId );
			setLoopLoadingState( $loop, false );
			setInfinitePaginationLoadingState( $loop, false );
		} );

		pendingRequests.set( loopId, xhr );
	}

	function resetLoopForm( $form ) {
		const formElement = $form.get( 0 );

		if ( ! formElement ) {
			return;
		}

		formElement.dataset.direlResetting = 'true';
		formElement.reset();

		$form.find( 'select' ).each( function() {
			if ( $( this ).data( 'select2' ) ) {
				$( this ).val( null ).trigger( 'change' );
				return;
			}

			this.selectedIndex = 0;
		} );

		$form
			.find( "input[type='text'], input[type='search'], input[type='number'], input[type='url'], input[type='date'], input[type='time'], textarea" )
			.val( '' );

		$form
			.find( "input[type='hidden']" )
			.not( "[name='directory_type'], [name='radius-search-based-on']" )
			.val( '' );

		$form
			.find( "input[type='checkbox'], input[type='radio']" )
			.prop( 'checked', false );

		window.setTimeout( function() {
			delete formElement.dataset.direlResetting;
		}, 0 );
	}

	document.addEventListener( 'submit', function( event ) {
		const form = event.target instanceof window.Element
			? event.target.closest( HOME_SEARCH_FORM_SELECTOR )
			: null;

		if ( ! form ) {
			return;
		}

		const $search = getHomepageSearchRoot( form );

		if ( ! $search.length ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( 'function' === typeof event.stopImmediatePropagation ) {
			event.stopImmediatePropagation();
		}

		if ( ! isHomepageSearchResultContext( $search ) ) {
			redirectHomepageSearch( form, $search );
			return;
		}

		const $loop = findHomepageSearchLoop( form );

		if ( ! $loop.length ) {
			return;
		}

		const requestVars = appendHomepageSearchContext( collectFormRequestVars( form ), $search );
		requestVars.paged = 1;

		requestLoopRender( $loop, {
			activeDirectoryId: resolveDirectoryIdFromRequest( requestVars, $search ),
			requestVars,
		} );
	}, true );

	document.addEventListener( 'click', function( event ) {
		const submitTrigger = event.target instanceof window.Element
			? event.target.closest(
				`${ HOME_SEARCH_SELECTOR } button[type="submit"], ${ HOME_SEARCH_SELECTOR } input[type="submit"], ${ HOME_SEARCH_SELECTOR } .directorist-search-form-action__submit, ${ HOME_SEARCH_SELECTOR } .directorist-btn-search`
			)
			: null;

		if ( ! submitTrigger ) {
			return;
		}

		const form = submitTrigger.closest( HOME_SEARCH_FORM_SELECTOR );
		const $search = getHomepageSearchRoot( submitTrigger );

		if ( ! form || ! $search.length || isHomepageSearchResultContext( $search ) ) {
			return;
		}

		stopNativeEvent( event );
		redirectHomepageSearch( form, $search );
	}, true );

	$( document ).on( 'submit', LOOP_FORM_SELECTOR, function( event ) {
		event.preventDefault();
		requestLoopRender( getLoopRoot( this ), {
			requestVars: {
				paged: 1,
			},
		} );
	} );

	$( document ).on(
		'keyup',
		`${ LOOP_SELECTOR } .directorist-search-form input, ${ LOOP_SELECTOR } .directorist-basic-search input, ${ LOOP_SELECTOR } .directorist-advanced-search input, ${ LOOP_SELECTOR } .directorist-advanced-filter__form input`,
		debounce( function( event ) {
			if (
				isFormResetting( this ) ||
				$( event.target ).closest( '.directorist-custom-range-slider__value' ).length > 0 ||
				( 'Enter' === event.key && '' === String( event.target.value || '' ).trim() )
			) {
				return;
			}

			event.preventDefault();
			requestLoopFirstPage( this );
		}, 250 )
	);

	$( document ).on(
		'change',
		`${ LOOP_SELECTOR } .directorist-search-form input[type='checkbox'], ${ LOOP_SELECTOR } .directorist-search-form input[type='radio'], ${ LOOP_SELECTOR } .directorist-search-form input[type='time'], ${ LOOP_SELECTOR } .directorist-search-form input[type='date'], ${ LOOP_SELECTOR } .directorist-search-form .directorist-custom-range-slider__wrap .directorist-custom-range-slider__range, ${ LOOP_SELECTOR } .directorist-search-form .directorist-search-location .location-name, ${ LOOP_SELECTOR } .directorist-basic-search input[type='checkbox'], ${ LOOP_SELECTOR } .directorist-basic-search input[type='radio'], ${ LOOP_SELECTOR } .directorist-basic-search input[type='time'], ${ LOOP_SELECTOR } .directorist-basic-search input[type='date'], ${ LOOP_SELECTOR } .directorist-basic-search .directorist-custom-range-slider__wrap .directorist-custom-range-slider__range, ${ LOOP_SELECTOR } .directorist-basic-search .directorist-search-location .location-name, ${ LOOP_SELECTOR } .directorist-advanced-search input[type='checkbox'], ${ LOOP_SELECTOR } .directorist-advanced-search input[type='radio'], ${ LOOP_SELECTOR } .directorist-advanced-search input[type='time'], ${ LOOP_SELECTOR } .directorist-advanced-search input[type='date'], ${ LOOP_SELECTOR } .directorist-advanced-search .directorist-custom-range-slider__wrap .directorist-custom-range-slider__range, ${ LOOP_SELECTOR } .directorist-advanced-search .directorist-search-location .location-name, ${ LOOP_SELECTOR } .directorist-advanced-filter__form input[type='checkbox'], ${ LOOP_SELECTOR } .directorist-advanced-filter__form input[type='radio'], ${ LOOP_SELECTOR } .directorist-advanced-filter__form input[type='time'], ${ LOOP_SELECTOR } .directorist-advanced-filter__form input[type='date'], ${ LOOP_SELECTOR } .directorist-advanced-filter__form .directorist-custom-range-slider__wrap .directorist-custom-range-slider__range, ${ LOOP_SELECTOR } .directorist-advanced-filter__form .directorist-search-location .location-name`,
		debounce( function( event ) {
			if ( isFormResetting( this ) ) {
				return;
			}

			event.preventDefault();
			requestLoopFirstPage( this );
		}, 250 )
	);

	$( document ).on(
		'change',
		`${ LOOP_SELECTOR } .directorist-search-form .directorist-search-location, ${ LOOP_SELECTOR } .directorist-search-form .directorist-zipcode-search, ${ LOOP_SELECTOR } .directorist-basic-search .directorist-search-location, ${ LOOP_SELECTOR } .directorist-basic-search .directorist-zipcode-search, ${ LOOP_SELECTOR } .directorist-advanced-search .directorist-search-location, ${ LOOP_SELECTOR } .directorist-advanced-search .directorist-zipcode-search, ${ LOOP_SELECTOR } .directorist-advanced-filter__form .directorist-search-location, ${ LOOP_SELECTOR } .directorist-advanced-filter__form .directorist-zipcode-search`,
		debounce( function( event ) {
			if ( isFormResetting( this ) ) {
				return;
			}

			if ( $( this ).hasClass( 'directorist-search-location' ) ) {
				const $locationField = $( this ).find( "input[name='address']" );

				if ( ! String( $locationField.val() || '' ).trim() ) {
					return;
				}
			}

			event.preventDefault();
			requestLoopFirstPage( this );
		}, 250 )
	);

	$( document ).on(
		'change',
		`${ LOOP_SELECTOR } .directorist-search-form select, ${ LOOP_SELECTOR } .directorist-basic-search select, ${ LOOP_SELECTOR } .directorist-advanced-search select, ${ LOOP_SELECTOR } .directorist-advanced-filter__form select`,
		debounce( function( event ) {
			if ( isFormResetting( this ) ) {
				return;
			}

			event.preventDefault();
			requestLoopFirstPage( this );
		}, 250 )
	);

	window.addEventListener(
		'directorist-color-changed',
		debounce( function( event ) {
			const input = event && event.detail ? event.detail.input : null;

			if ( ! input || ! getLoopRoot( input ).length || isFormResetting( input ) ) {
				return;
			}

			requestLoopFirstPage( input );
		}, 250 )
	);

	$( document ).on(
		'click',
		`${ LOOP_SELECTOR } .directorist-search-form .directorist-filter-location-icon, ${ LOOP_SELECTOR } .directorist-basic-search .directorist-filter-location-icon, ${ LOOP_SELECTOR } .directorist-advanced-search .directorist-filter-location-icon, ${ LOOP_SELECTOR } .directorist-advanced-filter__form .directorist-filter-location-icon`,
		debounce( function( event ) {
			if ( isFormResetting( this ) ) {
				return;
			}

			event.preventDefault();
			requestLoopFirstPage( this );
		}, 1000 )
	);

	$( document ).on(
		'click',
		`${ LOOP_SELECTOR } .directorist-search-form .directorist-search-field__btn--clear, ${ LOOP_SELECTOR } .directorist-basic-search .directorist-search-field__btn--clear, ${ LOOP_SELECTOR } .directorist-advanced-search .directorist-search-field__btn--clear, ${ LOOP_SELECTOR } .directorist-advanced-filter__form .directorist-search-field__btn--clear`,
		function() {
			const trigger = this;

			if ( isFormResetting( trigger ) ) {
				return;
			}

			window.setTimeout( function() {
				requestLoopFirstPage( trigger );
			}, 100 );
		}
	);

	$( document ).on( 'click', `${ HOME_SEARCH_SELECTOR } .directorist-type-nav__link, ${ HOME_SEARCH_SELECTOR } .search_listing_types`, function( event ) {
		event.preventDefault();
		event.stopPropagation();

		if ( 'function' === typeof event.stopImmediatePropagation ) {
			event.stopImmediatePropagation();
		}

		activateHomepageSearchDirectory( this );
	} );

	$( document ).on( 'click', `${ LOOP_SELECTOR } .directorist-type-nav__link`, function( event ) {
		event.preventDefault();

		const $link = $( this );
		const $loop = getLoopRoot( this );
		const activeDirectoryId = toInt( $link.attr( 'data-listing_type_id' ), 0 );
		const directorySlug = String( $link.attr( 'data-listing_type' ) || '' );
		const directoryType = directorySlug || extractUrlQueryValue( $link.attr( 'href' ), 'directory_type' );

		resetLoopFormsForDirectoryChange( $loop, directoryType || 'all' );

		requestLoopRender( $loop, {
			activeDirectoryId,
			requestVars: {
				directory_type: directoryType || 'all',
				paged: 1,
			},
		} );
	} );

	$( document ).on( 'click', `${ LOOP_SELECTOR } .directorist-viewas__item`, function( event ) {
		event.preventDefault();

		const view = extractUrlQueryValue( $( this ).attr( 'href' ), 'view' ) || 'grid';

		requestLoopRender( getLoopRoot( this ), {
			activeView: view,
			requestVars: {
				view,
				paged: 1,
			},
		} );
	} );

	$( document ).on( 'click', `${ LOOP_SELECTOR } .directorist-dropdown__links__single-js`, function( event ) {
		event.preventDefault();

		const sort = extractUrlQueryValue( $( this ).attr( 'data-link' ), 'sort' );

		requestLoopRender( getLoopRoot( this ), {
			requestVars: {
				sort,
				paged: 1,
			},
		} );
	} );

	$( document ).on( 'click', `${ LOOP_SELECTOR } .directorist-pagination .page-numbers`, function( event ) {
		event.preventDefault();

		const $link = $( this );
		const currentPage = toInt( getLoopRoot( this ).attr( 'data-current-page' ), 1 );
		let paged = toInt( extractUrlQueryValue( $link.attr( 'href' ), 'paged' ), 0 );

		if ( paged <= 0 ) {
			const pageText = String( $link.text() || '' ).trim();
			if ( /^\d+$/.test( pageText ) ) {
				paged = toInt( pageText, 1 );
			} else if ( $link.hasClass( 'next' ) ) {
				paged = currentPage + 1;
			} else if ( $link.hasClass( 'prev' ) || $link.hasClass( 'previous' ) ) {
				paged = Math.max( 1, currentPage - 1 );
			}
		}

		requestLoopRender( getLoopRoot( this ), {
			requestVars: {
				paged: Math.max( 1, paged ),
			},
		} );
	} );

	$( document ).on( 'click', `${ LOOP_SELECTOR } .directorist-btn-reset-js`, function( event ) {
		event.preventDefault();

		const $form = $( this ).closest( 'form' );
		const $loop = getLoopRoot( this );

		if ( $form.length ) {
			resetLoopForm( $form );
		}

		requestLoopRender( $loop, {
			requestVars: {
				paged: 1,
			},
		} );
	} );

	$( document ).on( 'click', `${ LOOP_SELECTOR } .directorist-elementor-pagination__infinite-button`, function( event ) {
		event.preventDefault();

		const $button = $( this );
		const nextPage = Math.max( 1, toInt( $button.attr( 'data-next-page' ), 1 ) );

		requestLoopRender( getLoopRoot( this ), {
			appendMode: true,
			requestVars: {
				paged: nextPage,
			},
		} );
	} );

	document.addEventListener( 'click', function( event ) {
		const directoryTrigger = event.target.closest(
			`${ LOOP_SELECTOR } .directorist-type-nav__link, ${ LOOP_SELECTOR } .search_listing_types`
		);

		if ( directoryTrigger ) {
			if ( directoryTrigger.closest( HOME_SEARCH_SELECTOR ) ) {
				return;
			}

			const $link = $( directoryTrigger );
			const $loop = getLoopRoot( directoryTrigger );
			const activeDirectoryId = toInt( $link.attr( 'data-listing_type_id' ), 0 );
			const directorySlug = String( $link.attr( 'data-listing_type' ) || '' );
			const directoryType = directorySlug || extractUrlQueryValue( $link.attr( 'href' ), 'directory_type' );

			event.preventDefault();
			event.stopPropagation();

			if ( 'function' === typeof event.stopImmediatePropagation ) {
				event.stopImmediatePropagation();
			}

			resetLoopFormsForDirectoryChange( $loop, directoryType || 'all' );

			requestLoopRender( $loop, {
				activeDirectoryId,
				requestVars: {
					directory_type: directoryType || 'all',
					paged: 1,
				},
			} );

			return;
		}

		const openTrigger = event.target.closest(
			`${ LOOP_SELECTOR } .directorist-filter-btn, ${ LOOP_SELECTOR } .directorist-archive-sidebar-toggle`
		);

		if ( openTrigger ) {
			const floatingRoot = resolveFloatingFilterRoot( openTrigger );

			if ( floatingRoot && isMobileViewport() ) {
				event.preventDefault();
				event.stopPropagation();

				if ( 'function' === typeof event.stopImmediatePropagation ) {
					event.stopImmediatePropagation();
				}

				openFloatingFilter( floatingRoot );
			}

			return;
		}

		const closeTrigger = event.target.closest(
			`${ LOOP_SELECTOR } .directorist-advanced-filter__close, ${ LOOP_SELECTOR } .directorist-gbi-filters-mobile-overlay`
		);

		if ( ! closeTrigger ) {
			return;
		}

		const floatingRoot =
			closeTrigger.closest(
				'.directorist-elementor-listings-filters.directorist-gbi-filters-mobile-floating'
			) || resolveFloatingFilterRoot( closeTrigger );

		if ( ! floatingRoot ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( 'function' === typeof event.stopImmediatePropagation ) {
			event.stopImmediatePropagation();
		}

		closeFloatingFilter( floatingRoot );
	}, true );

	window.addEventListener( 'keydown', function( event ) {
		if ( 'Escape' !== event.key ) {
			return;
		}

		closeAllFloatingFilters();
	} );

	window.addEventListener( 'resize', function() {
		if ( isMobileViewport() ) {
			scheduleInfiniteScrollCheck();
			return;
		}

		closeAllFloatingFilters();
		scheduleInfiniteScrollCheck();
	} );

	window.addEventListener( 'scroll', scheduleInfiniteScrollCheck, { passive: true } );

	window.addEventListener( 'directorist-instant-search-reloaded', function() {
		closeAllFloatingFilters();
		scheduleInfiniteScrollCheck();
	} );

	window.setTimeout( scheduleInfiniteScrollCheck, 0 );
} )( jQuery, window, document );
