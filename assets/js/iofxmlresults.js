( function () {
	document.addEventListener( 'click', function ( event ) {
		var cumButton = event.target.closest( '.iofxmlresults-toggle-cum' );
		if ( cumButton ) {
			var section = cumButton.closest( '.iofxmlresults-course-splits' );
			if ( ! section ) {
				return;
			}

			var isHidden = section.classList.toggle( 'iofxmlresults-hide-cum' );
			cumButton.setAttribute( 'aria-pressed', isHidden ? 'true' : 'false' );
			cumButton.textContent = isHidden
				? ( cumButton.getAttribute( 'data-show-label' ) || 'Show cumulative times' )
				: ( cumButton.getAttribute( 'data-hide-label' ) || 'Hide cumulative times' );
			return;
		}

		var splitsButton = event.target.closest( '.iofxmlresults-tap-splits' );
		if ( splitsButton ) {
			var paneId = splitsButton.getAttribute( 'aria-controls' );
			if ( ! paneId ) {
				return;
			}

			var pane = document.getElementById( paneId );
			if ( ! pane ) {
				return;
			}

			var willOpen = pane.hasAttribute( 'hidden' );
			if ( willOpen ) {
				pane.removeAttribute( 'hidden' );
			} else {
				pane.setAttribute( 'hidden', '' );
			}

			splitsButton.setAttribute( 'aria-expanded', willOpen ? 'true' : 'false' );
			splitsButton.textContent = willOpen
				? ( splitsButton.getAttribute( 'data-close-label' ) || 'Hide splits' )
				: ( splitsButton.getAttribute( 'data-open-label' ) || 'Tap here' );
		}
	} );
}() );

( function () {
	'use strict';
	var nextId = 0;

	function prepare( view ) {
		if ( view.dataset.iofReady ) {
			return;
		}
		view.dataset.iofReady = '1';
		var search = view.querySelector( 'input[type=search]' );
		var clear = view.querySelector( '.iof-clear' );
		var categories = Array.from( view.querySelectorAll( '.iof-category' ) ).map( function ( section ) {
			var rows = Array.from( section.querySelectorAll( '.iof-result' ) ).map( function ( row ) {
				var button = row.querySelector( '.iof-expand' );
				var detail = null;
				if ( button ) {
					detail = row.nextElementSibling;
					// Server-side previews may be inserted independently. Allocate IDs in the live document.
					var id;
					do { id = 'iof-splits-' + ++nextId; } while ( document.getElementById( id ) );
					detail.id = id;
					detail.hidden = true;
					button.setAttribute( 'aria-controls', detail.id );
					button.setAttribute( 'aria-expanded', 'false' );
					button.hidden = false;
					row.querySelector( '.iof-static-name' ).hidden = true;
				}
				var text = [ section.dataset.className, row.textContent, detail ? detail.textContent : '' ].join( ' ' );
				return { row: row, detail: detail, button: button, text: text.toLocaleLowerCase() };
			} );
			return { section: section, rows: rows, comparison: section.querySelector( '.iof-comparison' ) };
		} );

		// A shared course has one figure. Move it with the first visible class when filtering.
		var diagrams = new Map();
		categories.forEach( function ( category ) {
			var figure = category.section.querySelector( '.iof-course-diagram' );
			if ( figure ) { diagrams.set( category.section.dataset.diagramGroup, figure ); }
		} );

		function filter() {
			var visibleGroups = new Set();
			var term = search.value.trim().toLocaleLowerCase();
			var visible = 0;
			categories.forEach( function ( category ) {
				var matches = 0;
				category.rows.forEach( function ( item ) {
					var show = !term || item.text.includes( term );
					item.row.hidden = !show;
					if ( item.detail ) {
						item.detail.hidden = !show || item.button.getAttribute( 'aria-expanded' ) !== 'true';
					}
					if ( show ) { matches++; }
				} );
				category.section.hidden = Boolean( term && !matches );
				if ( category.comparison ) { category.comparison.hidden = Boolean( term ); }
				var group = category.section.dataset.diagramGroup;
				if ( !category.section.hidden && diagrams.has( group ) && !visibleGroups.has( group ) ) {
					visibleGroups.add( group );
					var figure = diagrams.get( group );
					if ( figure.parentNode !== category.section ) {
						category.section.insertBefore( figure, category.section.querySelector( '.iof-standings' ) );
					}
				}
				visible += matches;
			} );
			view.querySelector( '.iof-empty' ).hidden = !term || visible !== 0;
			clear.disabled = search.value === '';
		}

		view.addEventListener( 'click', function ( event ) {
			var row = event.target.closest( '.iof-result' );
			if ( !row || row.closest( '.iofxmlresults-modern' ) !== view ) { return; }
			var button = row.querySelector( '.iof-expand' );
			if ( !button ) { return; }
			var open = button.getAttribute( 'aria-expanded' ) === 'false';
			button.setAttribute( 'aria-expanded', String( open ) );
			row.nextElementSibling.hidden = !open;
		} );
		search.addEventListener( 'input', filter );
		clear.addEventListener( 'click', function () {
			search.value = '';
			filter();
			search.focus();
		} );
		view.querySelector( '.iof-filter' ).hidden = false;
		clear.disabled = true;
	}

	function scan( root ) {
		if ( root.nodeType !== 1 && root !== document ) { return; }
		if ( root.matches && root.matches( '.iofxmlresults-modern' ) ) { prepare( root ); }
		root.querySelectorAll( '.iofxmlresults-modern' ).forEach( prepare );
	}
	scan( document );
	// Gutenberg can replace a server-rendered block after the page has loaded.
	new MutationObserver( function ( changes ) {
		changes.forEach( function ( change ) { change.addedNodes.forEach( scan ); } );
	} ).observe( document.documentElement, { childList: true, subtree: true } );
}() );
