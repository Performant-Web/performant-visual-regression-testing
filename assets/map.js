/**
 * The layout map of one result (SPEC F6): Before and Now drawn on canvases from the two captures' boxes.
 * Draws from numbers only; the one request is the result's own REST route.
 */
( function ( wp, doc ) {
	'use strict';

	var __ = wp.i18n.__;
	var WIDTH = 480;
	var MAX_HEIGHT = 4000;
	var GREY = '#c3c4c7';
	var BLUE = '#2271b1';
	var FILL = { changed: 'rgba(219,166,23,0.4)', removed: 'rgba(214,54,56,0.4)', added: 'rgba(0,163,42,0.4)' };
	var NO_PART = { script_error: 1, file_failed: 1, moved: 1, page_size: 1 };

	function sideOf( kind ) {
		if ( kind === 'removed' ) {
			return { before: true, now: false };
		}
		if ( kind === 'added' ) {
			return { before: false, now: true };
		}
		return { before: true, now: true };
	}

	/** The numbered parts of each side: { n: key } for the differences that name a part. */
	function numbered( diff ) {
		var out = { before: {}, now: {} };
		diff.forEach( function ( line, i ) {
			if ( ! line.key || NO_PART[ line.kind ] ) {
				return;
			}
			var sides = sideOf( line.kind );
			[ 'before', 'now' ].forEach( function ( side ) {
				if ( sides[ side ] ) {
					out[ side ][ i + 1 ] = line.key;
				}
			} );
		} );
		return out;
	}

	function fillFor( kind ) {
		return FILL[ kind ] || FILL.changed;
	}

	function box( ctx, scale, part ) {
		return [ part.x * scale, part.y * scale, part.w * scale, part.h * scale ];
	}

	function firstOf( data, key ) {
		for ( var i = 0; i < data.els.length; i++ ) {
			if ( data.els[ i ].k === key ) {
				return data.els[ i ];
			}
		}
		return null;
	}

	function draw( canvas, data, scale, side, diff, chosen ) {
		var ratio = window.devicePixelRatio || 1;
		var height = Math.min( Math.max( data.docH * scale, 1 ), MAX_HEIGHT );
		var ctx = canvas.getContext( '2d' );
		canvas.width = Math.round( WIDTH * ratio );
		canvas.height = Math.round( height * ratio );
		canvas.style.width = WIDTH + 'px';
		canvas.style.height = height + 'px';
		ctx.setTransform( ratio, 0, 0, ratio, 0, 0 );
		ctx.clearRect( 0, 0, WIDTH, height );
		ctx.lineWidth = 1;
		ctx.strokeStyle = GREY;
		data.els.forEach( function ( part ) {
			var b = box( ctx, scale, part );
			ctx.strokeRect( b[ 0 ] + 0.5, b[ 1 ] + 0.5, b[ 2 ], b[ 3 ] );
		} );
		ctx.font = '11px sans-serif';
		ctx.textBaseline = 'top';
		diff.forEach( function ( line, i ) {
			var part = line.key && ! NO_PART[ line.kind ] && sideOf( line.kind )[ side ] ? firstOf( data, line.key ) : null;
			if ( ! part ) {
				return;
			}
			var b = box( ctx, scale, part );
			ctx.fillStyle = fillFor( line.kind );
			ctx.fillRect( b[ 0 ], b[ 1 ], b[ 2 ], b[ 3 ] );
			ctx.fillStyle = '#1d2327';
			ctx.fillText( String( i + 1 ), b[ 0 ] + 2, b[ 1 ] + 2 );
		} );
		var picked = chosen ? firstOf( data, chosen ) : null;
		if ( picked ) {
			var c = box( ctx, scale, picked );
			ctx.lineWidth = 2;
			ctx.strokeStyle = BLUE;
			ctx.strokeRect( c[ 0 ], c[ 1 ], c[ 2 ], c[ 3 ] );
		}
	}

	function cutNote( canvas, data, scale ) {
		if ( data.docH * scale > MAX_HEIGHT ) {
			var note = doc.createElement( 'p' );
			note.textContent = __( 'The rest of the page is not drawn.', 'performant-visual-regression-testing' );
			canvas.parentNode.appendChild( note );
		}
	}

	function failed( canvases ) {
		canvases.forEach( function ( canvas ) {
			var note = doc.createElement( 'p' );
			note.textContent = __( 'The drawing could not be loaded.', 'performant-visual-regression-testing' );
			canvas.parentNode.replaceChild( note, canvas );
		} );
	}

	function addButtons( diff, redraw ) {
		var items = doc.querySelectorAll( '.perfvrt-diff li' );
		diff.forEach( function ( line, i ) {
			if ( ! items[ i ] || ! line.key || NO_PART[ line.kind ] ) {
				return;
			}
			var button = doc.createElement( 'button' );
			button.type = 'button';
			button.className = 'button-link perfvrt-show';
			button.textContent = __( 'Show on the map', 'performant-visual-regression-testing' );
			button.addEventListener( 'click', function () {
				redraw( line.key );
			} );
			items[ i ].appendChild( doc.createTextNode( ' ' ) );
			items[ i ].appendChild( button );
		} );
	}

	function start() {
		var maps = doc.querySelector( '.perfvrt-maps' );
		var canvases = Array.prototype.slice.call( doc.querySelectorAll( 'canvas[data-perfvrt-map]' ) );
		if ( ! maps || ! canvases.length ) {
			return;
		}
		canvases.forEach( function ( canvas ) {
			canvas.setAttribute( 'role', 'img' );
			canvas.setAttribute( 'aria-label', __( 'Drawing of the page; the list of differences describes it', 'performant-visual-regression-testing' ) );
		} );
		var first = canvases[ 0 ];
		wp.apiFetch( { path: '/performant-vrt/v1/results/' + first.dataset.perfvrtPage + '/' + first.dataset.perfvrtWidth } ).then( function ( result ) {
			var diff = Array.isArray( result.diff ) ? result.diff : [];
			var wide = Math.max( ( result.before && result.before.docW ) || 0, ( result.now && result.now.docW ) || 0, 1 );
			var scale = WIDTH / wide;
			var redraw = function ( chosen ) {
				canvases.forEach( function ( canvas ) {
					var side = canvas.dataset.perfvrtMap;
					if ( result[ side ] ) {
						draw( canvas, result[ side ], scale, side, diff, chosen );
					}
				} );
				if ( chosen ) {
					maps.scrollIntoView( { block: 'center' } );
				}
			};
			redraw( null );
			canvases.forEach( function ( canvas ) {
				var side = canvas.dataset.perfvrtMap;
				if ( result[ side ] ) {
					cutNote( canvas, result[ side ], scale );
				}
			} );
			maps.setAttribute( 'data-perfvrt-drawn', JSON.stringify( numbered( diff ) ) );
			addButtons( diff, redraw );
		} ).catch( function () {
			failed( canvases );
			maps.setAttribute( 'data-perfvrt-drawn', '{}' );
		} );
	}

	doc.addEventListener( 'DOMContentLoaded', start );
}( window.wp, document ) );
