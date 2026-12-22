/**
 * Tag and campus filters for server-rendered event lists, and theme color
 * detection for classic themes without a theme.json palette.
 */
( function () {
	'use strict';

	function applyFilters( root ) {
		var tag = root.getAttribute( 'data-blipev-active-tag' ) || '';
		var campus = root.getAttribute( 'data-blipev-active-campus' ) || '';
		var items = root.querySelectorAll( '.blipev-item' );
		var shown = 0;
		items.forEach( function ( item ) {
			var tags = ( item.getAttribute( 'data-blipev-tags' ) || '' ).split( ' ' );
			var ok = ( ! tag || tags.indexOf( tag ) !== -1 ) && ( ! campus || tags.indexOf( campus ) !== -1 );
			item.hidden = ! ok;
			if ( ok ) {
				shown++;
			}
		} );
		var empty = root.querySelector( '.blipev-filter-empty' );
		if ( empty ) {
			empty.hidden = shown !== 0;
		}
	}

	function initList( root ) {
		root.querySelectorAll( '[data-blipev-tag]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				root.querySelectorAll( '[data-blipev-tag]' ).forEach( function ( b ) {
					b.setAttribute( 'aria-pressed', b === btn ? 'true' : 'false' );
				} );
				root.setAttribute( 'data-blipev-active-tag', btn.getAttribute( 'data-blipev-tag' ) );
				applyFilters( root );
			} );
		} );
		var campus = root.querySelector( '[data-blipev-campus]' );
		if ( campus ) {
			campus.addEventListener( 'change', function () {
				root.setAttribute( 'data-blipev-active-campus', campus.value );
				applyFilters( root );
			} );
		}
	}

	// Classic themes: borrow the theme's link color when no palette was found.
	function detectAccent() {
		var probe = document.querySelector( '.blipev' );
		if ( ! probe ) {
			return;
		}
		var flag = getComputedStyle( probe ).getPropertyValue( '--blipev-detect' ).trim();
		if ( flag !== '1' ) {
			return;
		}
		// Prefer a link in the page content over header or menu links.
		var link = null;
		var places = [ '.entry-content a', '.post-content a', 'article a', 'main a', '#content a', 'footer a', 'body a' ];
		for ( var i = 0; i < places.length && ! link; i++ ) {
			var found = document.querySelectorAll( places[ i ] );
			for ( var j = 0; j < found.length; j++ ) {
				if ( ! found[ j ].closest( '.blipev' ) && ! found[ j ].closest( 'nav' ) ) {
					link = found[ j ];
					break;
				}
			}
		}
		if ( ! link ) {
			return;
		}
		var color = getComputedStyle( link ).color;
		var m = color.match( /\d+(\.\d+)?/g );
		if ( ! m || m.length < 3 ) {
			return;
		}
		var r = +m[ 0 ], g = +m[ 1 ], b = +m[ 2 ];
		var lum = function ( c ) {
			c /= 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		};
		var l = 0.2126 * lum( r ) + 0.7152 * lum( g ) + 0.0722 * lum( b );
		// Ignore near-white or near-black link colors; they make poor buttons.
		if ( l > 0.6 || ( r === g && g === b && l < 0.02 ) ) {
			return;
		}
		var on = 1.05 / ( l + 0.05 ) >= ( l + 0.05 ) / 0.0556 ? '#ffffff' : '#111111';
		document.querySelectorAll( '.blipev' ).forEach( function ( el ) {
			el.style.setProperty( '--blipev-accent', color );
			el.style.setProperty( '--blipev-on-accent', on );
		} );
	}

	function init() {
		document.querySelectorAll( '[data-blipev-events]' ).forEach( initList );
		detectAccent();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
