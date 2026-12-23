/**
 * Reads a framed page into a capture (SPEC §8 F3 "Collecting").
 *
 * `window.perfvrtCollect( frameWindow, limits )` returns the capture as a JSON string. It reads the page as
 * the owner's browser laid it out, makes no request, and never reads a form field's value.
 */
( function () {
	'use strict';

	const NEVER = [
		'script',
		'style',
		'link',
		'meta',
		'noscript',
		'template',
		'br',
		'wbr',
		'option',
	];
	const NOT_ENTERED = [ 'svg', 'iframe', 'frame' ];
	const DEFAULTS = { maxParts: 1500, maxBytes: 524288 };

	/**
	 * Cut a string to `max` characters (code points), keeping the start or, with `fromEnd`, the end.
	 * @param {*} text
	 * @param {*} max
	 * @param {*} fromEnd
	 */
	function cut( text, max, fromEnd ) {
		if ( text.length <= max ) {
			return text;
		}
		const chars = Array.from( text );
		if ( chars.length <= max ) {
			return text;
		}
		return (
			fromEnd ? chars.slice( chars.length - max ) : chars.slice( 0, max )
		).join( '' );
	}

	function charCount( text ) {
		return Array.from( text ).length;
	}

	/**
	 * One step of a key: tag, id without digits, up to two digit-free class names in alphabetical order.
	 * @param {*} el
	 */
	function stepOf( el ) {
		let step = el.localName.toLowerCase();
		const id = el.getAttribute( 'id' );
		if ( id && ! /\d/.test( id ) ) {
			step += '#' + id;
		}
		const classes = ( el.getAttribute( 'class' ) || '' )
			.split( /\s+/ )
			.filter( ( name ) => name !== '' && ! /\d/.test( name ) )
			.sort()
			.slice( 0, 2 );
		return step + classes.map( ( name ) => '.' + name ).join( '' );
	}

	/**
	 * The element's direct text nodes, white space made one space, trimmed. Never a form field's value.
	 * @param {*} el
	 */
	function ownText( el ) {
		if ( el.localName === 'textarea' ) {
			return '';
		}
		let text = '';
		for ( const node of el.childNodes ) {
			if ( node.nodeType === 3 ) {
				text += node.nodeValue;
			}
		}
		return text.replace( /\s+/g, ' ' ).trim();
	}

	function imagePath( img, doc ) {
		const source = img.currentSrc || '';
		try {
			const url = new URL( source, doc.baseURI );
			return cut( url.pathname + url.search, 200 );
		} catch {
			return cut( source, 200 );
		}
	}

	/**
	 * Build the part for a recorded element.
	 * @param {*} el
	 * @param {*} rect
	 * @param {*} style
	 * @param {*} win
	 * @param {*} parent
	 */
	function makePart( el, rect, style, win, parent ) {
		const family = style.fontFamily
			.split( ',' )[ 0 ]
			.replace( /["']/g, '' )
			.trim()
			.toLowerCase();
		const part = {
			k: '',
			p: parent,
			x: Math.round( rect.left + win.pageXOffset ),
			y: Math.round( rect.top + win.pageYOffset ),
			w: Math.round( rect.width ),
			h: Math.round( rect.height ),
			c: cut( style.color, 50 ),
			bg: cut( style.backgroundColor, 50 ),
			ff: cut( family, 100 ),
			fs: parseFloat( style.fontSize ) || 0,
			fw: cut( style.fontWeight, 10 ),
			op: parseFloat( style.opacity ),
		};
		const text = ownText( el );
		if ( text !== '' ) {
			part.tx = cut( text, 60 );
			part.tl = charCount( text );
		}
		if ( el.localName === 'img' ) {
			part.src = imagePath( el, el.ownerDocument );
			part.ok = el.naturalWidth > 0;
		}
		return part;
	}

	/**
	 * Is this element a part? Returns its box when it is, otherwise null.
	 * @param {*} el
	 * @param {*} style
	 */
	function recordedBox( el, style ) {
		if ( el.localName === 'img' ) {
			return el.getBoundingClientRect();
		}
		const rect = el.getBoundingClientRect();
		return rect.width > 0 &&
			rect.height > 0 &&
			style.visibility === 'visible'
			? rect
			: null;
	}

	/**
	 * Make a key unique in the capture: the cut first, then ~2, ~3 after it.
	 * @param {*} path
	 * @param {*} used
	 */
	function uniqueKey( path, used ) {
		const base = cut( path, 300, true );
		used[ base ] = ( used[ base ] || 0 ) + 1;
		return used[ base ] === 1 ? base : base + '~' + used[ base ];
	}

	/**
	 * Queue the children of an element, each with its path of steps.
	 * @param {*} el
	 * @param {*} path
	 * @param {*} parent
	 * @param {*} queue
	 */
	function enqueueChildren( el, path, parent, queue ) {
		const seen = Object.create( null );
		for ( const child of el.children ) {
			const step = stepOf( child );
			seen[ step ] = ( seen[ step ] || 0 ) + 1;
			queue.push( {
				el: child,
				path:
					path +
					( path ? '>' : '' ) +
					step +
					'[' +
					seen[ step ] +
					']',
				parent,
			} );
		}
	}

	/**
	 * The breadth-first walk. Returns the parts and whether it stopped at the limit.
	 * @param {*} win
	 * @param {*} maxParts
	 */
	function walk( win, maxParts ) {
		const doc = win.document;
		if ( ! doc.body ) {
			return { parts: [], truncated: false };
		}
		const parts = [];
		// Used on later passes of the loop; the early returns inside it are the size limits.
		// eslint-disable-next-line @wordpress/no-unused-vars-before-return
		const used = Object.create( null );
		const queue = [];
		enqueueChildren( doc.body, '', -1, queue );
		for ( let i = 0; i < queue.length; i++ ) {
			const { el, path, parent } = queue[ i ];
			if ( NEVER.includes( el.localName ) ) {
				continue;
			}
			const style = win.getComputedStyle( el );
			if ( style.display === 'none' ) {
				continue;
			}
			let own = parent;
			const rect = recordedBox( el, style );
			if ( rect ) {
				if ( parts.length >= maxParts ) {
					return { parts, truncated: true };
				}
				own = parts.length;
				const part = makePart( el, rect, style, win, parent );
				part.k = uniqueKey( path, used );
				parts.push( part );
			}
			if ( ! NOT_ENTERED.includes( el.localName ) ) {
				enqueueChildren( el, path, own, queue );
			}
		}
		return { parts, truncated: false };
	}

	/**
	 * The address without the capture parameter.
	 * @param {*} href
	 */
	function cleanUrl( href ) {
		try {
			const url = new URL( href );
			const kept = url.search
				.replace( /^\?/, '' )
				.split( '&' )
				.filter(
					( pair ) =>
						pair !== '' && ! /^perfvrt_capture(=|$)/.test( pair )
				);
			url.search = kept.join( '&' );
			return cut( url.href, 2000 );
		} catch {
			return cut( href, 2000 );
		}
	}

	function messages( list, max ) {
		return Array.isArray( list )
			? list.slice( 0, max ).map( ( item ) => cut( String( item ), 300 ) )
			: [];
	}

	function byteLength( text ) {
		return new TextEncoder().encode( text ).length;
	}

	/**
	 * Drop parts from the end until the JSON fits. A child always comes after its parent, so no `p` is left dangling.
	 * @param {*} capture
	 * @param {*} maxBytes
	 */
	function fit( capture, maxBytes ) {
		if ( byteLength( JSON.stringify( capture ) ) <= maxBytes ) {
			return capture;
		}
		const all = capture.els;
		let low = 0;
		let high = all.length;
		while ( low < high ) {
			const mid = Math.ceil( ( low + high ) / 2 );
			capture.els = all.slice( 0, mid );
			if ( byteLength( JSON.stringify( capture ) ) <= maxBytes ) {
				low = mid;
			} else {
				high = mid - 1;
			}
		}
		capture.els = all.slice( 0, low );
		capture.truncated = true;
		return capture;
	}

	window.perfvrtCollect = function ( frameWindow, limits ) {
		const max = Object.assign( {}, DEFAULTS, limits );
		const doc = frameWindow.document;
		const walked = walk( frameWindow, max.maxParts );
		const capture = {
			v: 1,
			url: cleanUrl( frameWindow.location.href ),
			title: cut( doc.title || '', 200 ),
			docW: doc.documentElement.scrollWidth,
			docH: doc.documentElement.scrollHeight,
			truncated: walked.truncated,
			errors: messages( frameWindow.perfvrtErrors, 20 ),
			failed: messages( frameWindow.perfvrtFailed, 50 ),
			els: walked.parts,
		};
		return JSON.stringify( fit( capture, max.maxBytes ) );
	};
} )();
