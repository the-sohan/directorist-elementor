( function( $, window, document ) {
	const config = window.directoristElementorV4Frontend || {};
	const LOOP_SELECTOR = '.directorist-elementor-loop[data-dgbi-loop-id]';
	const MOBILE_MEDIA_QUERY = '(max-width: 767px)';
	const pendingRequests = new Map();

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

	function setInfinitePaginationLoadingState( $loop, isLoading ) {
		const $pagination = $loop
			.find( '.directorist-elementor-listings-pagination[data-pagination-mode="infinite_scroll"]' )
			.first();

		if ( ! $pagination.length ) {
			return;
		}

		$pagination.toggleClass( 'is-loading', !! isLoading );

		const $button = $pagination
			.find( '.directorist-elementor-pagination__infinite-button' )
			.first();

		if ( $button.length ) {
			$button.prop( 'disabled', !! isLoading );
			$button.attr( 'aria-busy', isLoading ? 'true' : 'false' );
		}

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

	function buildState( $loop, overrides = {} ) {
		const requestVars = Object.assign( {}, collectLoopRequestVars( $loop ), overrides.requestVars || {} );
		const activeView = String(
			overrides.activeView || $loop.attr( 'data-dgbi-view' ) || 'grid'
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

		return {
			requestVars,
			activeDirectoryId: toInt(
				overrides.activeDirectoryId !== undefined ? overrides.activeDirectoryId : $loop.attr( 'data-dgbi-directory' ),
				0
			),
			activeView,
			appendMode: !! overrides.appendMode,
		};
	}

	function applyLoopAttributes( $currentLoop, $newLoop ) {
		[ 'class', 'style', 'data-atts', 'data-dgbi-view', 'data-dgbi-directory', 'data-pagination-type', 'data-listings-count', 'data-current-page', 'data-max-pages', 'data-dgbi-instance', 'data-dgbi-post-id' ].forEach( function( attributeName ) {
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

				return;
			}
		}

		$loop.replaceWith( $newLoop );
		window.dispatchEvent( new window.CustomEvent( 'directorist-instant-search-reloaded' ) );
		window.dispatchEvent( new window.CustomEvent( 'directorist-reload-listings-map-archive' ) );
		document.body.dispatchEvent( new window.CustomEvent( 'directorist-reload-select2-fields' ) );
	}

	function setLoopLoadingState( $loop, isLoading ) {
		$loop.toggleClass( 'directorist-elementor-loop--loading', !! isLoading );
	}

	function requestLoopRender( $loop, overrides = {} ) {
		if ( ! $loop.length || ! config.ajaxUrl || ! config.action || ! config.nonce ) {
			return;
		}

		const loopId = String( $loop.attr( 'data-dgbi-loop-id' ) || '' );
		const state = buildState( $loop, overrides );
		const payload = {
			postId: toInt( $loop.attr( 'data-dgbi-post-id' ) || config.currentPostId, 0 ),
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

		if ( formElement ) {
			formElement.reset();
		}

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
			.not( "[name='directory_type']" )
			.val( '' );

		$form
			.find( "input[type='checkbox'], input[type='radio']" )
			.prop( 'checked', false );
	}

	$( document ).on( 'submit', `${ LOOP_SELECTOR } form.directorist-search-form, ${ LOOP_SELECTOR } form.directorist-advanced-filter__form`, function( event ) {
		event.preventDefault();
		requestLoopRender( getLoopRoot( this ), {
			requestVars: {
				paged: 1,
			},
		} );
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
			return;
		}

		closeAllFloatingFilters();
	} );

	window.addEventListener( 'directorist-instant-search-reloaded', function() {
		closeAllFloatingFilters();
	} );
} )( jQuery, window, document );
