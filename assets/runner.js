/**
 * The run loop (SPEC §8 F3, and F4 with one pass): pre-check, frame, settling, collecting and saving.
 *
 * Everything happens in the owner's browser, on the site's own origin; nothing is sent anywhere else.
 */
( function ( apiFetch, config ) {
	'use strict';

	const { __, sprintf } = window.wp.i18n;
	const base = '/' + config.namespace;
	let busy = false;
	let panel = null;
	let stopped = false;

	const sleep = ( ms ) => new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );
	const post = ( path, data ) => apiFetch( { path: base + path, method: 'POST', data } );
	const statusOf = ( error ) => ( error && error.data && error.data.status ) || 0;
	const codeOf = ( error ) => ( error && error.code ) || '';
	const pathOf = ( url ) => {
		try {
			return new URL( url ).pathname;
		} catch ( e ) {
			return url;
		}
	};

	// ---- The panel ----

	function element( tag, text, attributes ) {
		const el = document.createElement( tag );
		if ( text ) {
			el.textContent = text;
		}
		Object.keys( attributes || {} ).forEach( ( name ) => el.setAttribute( name, attributes[ name ] ) );
		return el;
	}

	function openPanel() {
		panel = element( 'section', '', { class: 'perfvrt-panel', 'aria-labelledby': 'perfvrt-panel-title' } );
		panel.appendChild( element( 'h2', __( 'Checking…', 'performant-visual-regression-testing' ), { id: 'perfvrt-panel-title' } ) );
		panel.line = element( 'p', '', { class: 'perfvrt-progress', 'aria-live': 'polite' } );
		panel.frameBox = element( 'div', '', { style: 'overflow:hidden;border:1px solid #c3c4c7;background:#fff;max-width:100%' } );
		panel.note = element( 'p', __( 'Keep this tab in front, and use the same browser for the Before and the check.', 'performant-visual-regression-testing' ) );
		panel.buttons = element( 'p' );
		panel.append( panel.line );
		if ( window.innerWidth < 782 ) {
			panel.append( element( 'p', __( 'Run checks from a desktop browser', 'performant-visual-regression-testing' ) ) );
		}
		panel.append( panel.frameBox, panel.note, panel.buttons );
		document.querySelector( '.perfvrt-screen h1' ).insertAdjacentElement( 'afterend', panel );
	}

	/** Show a line and buttons: `[ [ label, callback ], … ]`; the callback may return a promise. */
	function say( text, buttons ) {
		panel.line.textContent = text;
		panel.buttons.textContent = '';
		( buttons || [] ).forEach( ( [ label, callback ] ) => {
			const button = element( 'button', label, { type: 'button', class: 'button' } );
			button.addEventListener( 'click', callback );
			panel.buttons.append( button, ' ' );
		} );
	}

	/** Show the line and the buttons, and wait for the press: resolves to the index of the button. */
	function ask( text, labels ) {
		return new Promise( ( resolve ) => say( text, labels.map( ( label, i ) => [ label, () => resolve( i ) ] ) ) );
	}

	function close( reload ) {
		busy = false;
		if ( panel ) {
			panel.remove();
			panel = null;
		}
		if ( reload ) {
			window.location.reload();
		}
	}

	const closeLabel = () => __( 'Close', 'performant-visual-regression-testing' );
	const nothingChanged = () => __( 'Nothing was changed.', 'performant-visual-regression-testing' );

	// ---- The pre-check (once per page) ----

	function blockedByHeaders( headers ) {
		if ( ( headers.get( 'X-Frame-Options' ) || '' ).trim().toLowerCase() === 'deny' ) {
			return true;
		}
		return ( headers.get( 'Content-Security-Policy' ) || '' )
			.split( ';' )
			.some( ( directive ) => /^\s*frame-ancestors\s+'none'\s*$/i.test( directive ) );
	}

	async function precheck( item ) {
		let origin = '';
		try {
			origin = new URL( item.url ).origin;
		} catch ( e ) {
			origin = '';
		}
		if ( origin !== config.origin ) {
			return { state: 'off_site' };
		}
		const controller = new AbortController();
		const timer = window.setTimeout( () => controller.abort(), config.timeouts.precheck * 1000 );
		try {
			const response = await fetch( item.url, { credentials: 'same-origin', redirect: 'manual', cache: 'no-store', signal: controller.signal } );
			if ( response.type === 'opaqueredirect' ) {
				return { state: 'redirected' };
			}
			if ( response.status >= 400 ) {
				return { state: 'http_error', status: response.status };
			}
			return blockedByHeaders( response.headers ) ? { state: 'blocked' } : { state: 'ok' };
		} catch ( e ) {
			return { state: controller.signal.aborted ? 'timeout' : 'unreachable' };
		} finally {
			window.clearTimeout( timer );
		}
	}

	// ---- The frame ----

	function makeFrame( px ) {
		const frame = element( 'iframe', '', { sandbox: 'allow-same-origin allow-scripts', title: '', width: String( px ), height: '800', 'aria-hidden': 'true', tabindex: '-1' } );
		const scale = Math.min( 1, ( panel.frameBox.clientWidth || px ) / px );
		frame.style.cssText = 'border:0;display:block;transform-origin:0 0;transform:scale(' + scale + ')';
		panel.frameBox.style.height = Math.ceil( 800 * scale ) + 'px';
		panel.frameBox.style.width = Math.ceil( px * scale ) + 'px';
		panel.frameBox.textContent = '';
		panel.frameBox.appendChild( frame );
		return frame;
	}

	function loadFrame( frame, url, seconds ) {
		return new Promise( ( resolve ) => {
			const timer = window.setTimeout( () => {
				frame.removeEventListener( 'load', onLoad );
				resolve( false );
			}, seconds * 1000 );
			function onLoad() {
				window.clearTimeout( timer );
				frame.removeEventListener( 'load', onLoad );
				resolve( true );
			}
			frame.addEventListener( 'load', onLoad );
			frame.src = url;
		} );
	}

	function frameWindow( frame ) {
		try {
			return frame.contentDocument ? frame.contentWindow : null;
		} catch ( e ) {
			return null;
		}
	}

	/** F3's settling: fonts, then images (made eager first), then two animation frames or a second. */
	async function settle( win, loadedAt ) {
		const doc = win.document;
		const images = Array.prototype.slice.call( doc.querySelectorAll( 'img' ) );
		images.forEach( ( img ) => {
			img.loading = 'eager';
		} );
		const deadline = loadedAt + config.timeouts.settle * 1000;
		await Promise.race( [ doc.fonts ? doc.fonts.ready : null, sleep( config.timeouts.settle * 1000 ) ] );
		while ( Date.now() < deadline && images.some( ( img ) => ! img.complete ) ) {
			await sleep( 50 );
		}
		await Promise.race( [
			new Promise( ( resolve ) => win.requestAnimationFrame( () => win.requestAnimationFrame( resolve ) ) ),
			sleep( 1000 ),
		] );
	}

	/** The state of one frame load, with the capture when it is `ok`. */
	async function capture( frame, item, runId ) {
		if ( ! ( await loadFrame( frame, item.url, config.timeouts.load ) ) ) {
			return { state: 'timeout' };
		}
		const loadedAt = Date.now();
		const win = frameWindow( frame );
		if ( ! win ) {
			return { state: 'blocked' };
		}
		// Must never 2: a document with the admin bar was not rendered as a visitor, whatever carried it there.
		if ( win.perfvrtCapture !== runId || win.document.getElementById( 'wpadminbar' ) ) {
			return { state: 'not_marked' };
		}
		await settle( win, loadedAt );
		return { state: 'ok', capture: window.perfvrtCollect( win ) };
	}

	// ---- Saving ----

	/** Post, and apply F3's table to the answer: resolves `true` to go on, `false` to stop the run. */
	async function submit( path, body, onRefused ) {
		for ( let attempt = 0; ; attempt++ ) {
			try {
				await post( path, body );
				return true;
			} catch ( error ) {
				const status = statusOf( error );
				if ( stopped ) {
					return false;
				}
				if ( status && status < 500 ) {
					return onRefused( error, status );
				}
				if ( attempt % 2 === 0 ) {
					await sleep( 2000 );
					continue;
				}
				const text = sprintf( __( 'The capture could not be saved: %s.', 'performant-visual-regression-testing' ), error && error.message ? error.message : '' );
				if ( ( await ask( text, [ __( 'Retry', 'performant-visual-regression-testing' ), __( 'Cancel', 'performant-visual-regression-testing' ) ] ) ) === 0 ) {
					continue;
				}
				await cancelRun( null );
				return false;
			}
		}
	}

	/** 404, 409 and the other refusals, for a save or a finish; a refused capture is saved again as `rejected`. */
	async function refused( error, status, retry ) {
		if ( status === 404 ) {
			await ask( __( 'That run was cancelled or timed out. Nothing was changed.', 'performant-visual-regression-testing' ), [ closeLabel() ] );
			close( false );
			stopped = true;
			return false;
		}
		if ( retry && [ 'perfvrt_bad_capture', 'perfvrt_too_large' ].indexOf( codeOf( error ) ) !== -1 ) {
			return retry( status );
		}
		await cancelRun( ( error && error.message ? error.message + ' ' : '' ) + nothingChanged() );
		return false;
	}

	function save( runId, item, pass, result ) {
		const body = { page: item.page, width: item.width, pass, state: result.state, status: result.status || null };
		if ( result.capture ) {
			body.capture = result.capture;
		}
		return submit( '/runs/' + runId + '/captures', body, ( error, status ) =>
			refused( error, status, result.capture ? ( code ) => save( runId, item, pass, { state: 'rejected', status: code } ) : null )
		);
	}

	/** Cancel on the server; with a message, show it, otherwise the plain "Cancelled." */
	async function cancelRun( message ) {
		stopped = true;
		try {
			await post( '/runs/cancel' );
		} catch ( e ) {
			// The run expires by itself in ten minutes; the message below still holds.
		}
		await ask( message || __( 'Cancelled. Nothing was changed.', 'performant-visual-regression-testing' ), [ closeLabel() ] );
		close( false );
	}

	// ---- The loop ----

	async function work( started ) {
		const runId = started.run.id;
		const items = started.items;
		const checked = {};
		const first = {};
		let frame = null;
		for ( let n = 0; n < items.length; n++ ) {
			const item = items[ n ];
			const line = sprintf( __( '%1$d of %2$d: %3$s (%4$s)', 'performant-visual-regression-testing' ), n + 1, items.length, pathOf( item.url ), item.width );
			panel.line.textContent = line;
			if ( ! checked[ item.page ] ) {
				checked[ item.page ] = await precheck( item );
			}
			const pre = checked[ item.page ];
			for ( let pass = 1; pass <= item.passes && ! stopped; pass++ ) {
				let result = pre;
				if ( pass > 1 && first[ n ] !== 'ok' ) {
					break;
				}
				if ( pre.state === 'ok' ) {
					frame = frame && frame.width === String( item.px ) ? frame : makeFrame( item.px );
					result = await capture( frame, item, runId );
					frame.src = 'about:blank';
				}
				if ( stopped ) {
					return;
				}
				if ( ! ( await save( runId, item, pass, result ) ) ) {
					return;
				}
				first[ n ] = pass === 1 ? result.state : first[ n ];
				if ( pre.state !== 'ok' ) {
					break;
				}
			}
			if ( stopped ) {
				return;
			}
		}
		await finish( runId );
	}

	async function finish( runId ) {
		if ( await submit( '/runs/' + runId + '/finish', undefined, ( error, status ) => refused( error, status, null ) ) ) {
			close( true );
		}
	}

	async function start( button ) {
		if ( busy ) {
			return;
		}
		busy = true;
		stopped = false;
		const data = { type: 'before' };
		if ( button.hasAttribute( 'data-perfvrt-page' ) ) {
			data.pages = [ parseInt( button.getAttribute( 'data-perfvrt-page' ), 10 ) ];
		}
		openPanel();
		say( __( 'Checking…', 'performant-visual-regression-testing' ), [] );
		let started;
		try {
			started = await post( '/runs', data );
		} catch ( error ) {
			const message = ( error && error.message ) || __( 'That did not work. Reload the screen and try again.', 'performant-visual-regression-testing' );
			const buttons = [ [ closeLabel(), () => close( false ) ] ];
			if ( statusOf( error ) === 409 && codeOf( error ) === 'perfvrt_busy' ) {
				buttons.unshift( [ __( 'Cancel that run', 'performant-visual-regression-testing' ), () => post( '/runs/cancel' ).then( () => close( true ), () => close( true ) ) ] );
			}
			say( message, buttons );
			return;
		}
		const cancel = element( 'button', __( 'Cancel', 'performant-visual-regression-testing' ), { type: 'button', class: 'button', 'data-perfvrt-stop': '' } );
		cancel.addEventListener( 'click', () => {
			if ( ! stopped ) {
				cancelRun( null );
			}
		} );
		panel.buttons.append( cancel );
		await work( started );
	}

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest ? event.target.closest( 'button[data-perfvrt-run]' ) : null;
		if ( button ) {
			start( button );
		}
	} );
}( window.wp.apiFetch, window.perfvrtRunner ) );
