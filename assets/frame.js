/**
 * The page work for one item (SPEC §8 F3): pre-check, frame load, settling, and handing the document to the collector.
 *
 * No panel and no saving here; `runner.js` calls `window.perfvrtFrame`. Everything runs in the owner's browser, on the
 * site's own origin; nothing is sent anywhere else.
 */
( function () {
	'use strict';

	const sleep = ( ms ) =>
		new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );

	function blockedByHeaders( headers ) {
		if (
			( headers.get( 'X-Frame-Options' ) || '' ).trim().toLowerCase() ===
			'deny'
		) {
			return true;
		}
		return ( headers.get( 'Content-Security-Policy' ) || '' )
			.split( ';' )
			.some( ( directive ) =>
				/^\s*frame-ancestors\s+'none'\s*$/i.test( directive )
			);
	}

	async function precheck( item, config ) {
		let origin = '';
		try {
			origin = new URL( item.url ).origin;
		} catch {
			origin = '';
		}
		if ( origin !== config.origin ) {
			return { state: 'off_site' };
		}
		const controller = new AbortController();
		// The timer is cleared in `finally`; the returns in `try` are the point of it.
		// eslint-disable-next-line @wordpress/no-unused-vars-before-return
		const timer = window.setTimeout(
			() => controller.abort(),
			config.timeouts.precheck * 1000
		);
		try {
			const response = await fetch( item.url, {
				credentials: 'same-origin',
				redirect: 'manual',
				cache: 'no-store',
				signal: controller.signal,
			} );
			if ( response.type === 'opaqueredirect' ) {
				return { state: 'redirected' };
			}
			if ( response.status >= 400 ) {
				return { state: 'http_error', status: response.status };
			}
			return blockedByHeaders( response.headers )
				? { state: 'blocked' }
				: { state: 'ok' };
		} catch {
			return {
				state: controller.signal.aborted ? 'timeout' : 'unreachable',
			};
		} finally {
			window.clearTimeout( timer );
		}
	}

	function makeFrame( frameBox, px ) {
		const frame = document.createElement( 'iframe' );
		Object.entries( {
			sandbox: 'allow-same-origin allow-scripts',
			title: '',
			width: String( px ),
			height: '800',
			'aria-hidden': 'true',
			tabindex: '-1',
		} ).forEach( ( [ name, value ] ) => frame.setAttribute( name, value ) );
		const scale = Math.min( 1, ( frameBox.clientWidth || px ) / px );
		frame.style.cssText =
			'border:0;display:block;transform-origin:0 0;transform:scale(' +
			scale +
			')';
		frameBox.style.height = Math.ceil( 800 * scale ) + 'px';
		frameBox.style.width = Math.ceil( px * scale ) + 'px';
		frameBox.textContent = '';
		frameBox.appendChild( frame );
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
		} catch {
			return null;
		}
	}

	/**
	 * F3's settling: fonts, then images (made eager first), then two animation frames or a second.
	 * @param {*} win
	 * @param {*} loadedAt
	 * @param {*} config
	 */
	async function settle( win, loadedAt, config ) {
		const doc = win.document;
		const images = Array.prototype.slice.call(
			doc.querySelectorAll( 'img' )
		);
		images.forEach( ( img ) => {
			img.loading = 'eager';
		} );
		const deadline = loadedAt + config.timeouts.settle * 1000;
		await Promise.race( [
			doc.fonts ? doc.fonts.ready : null,
			sleep( config.timeouts.settle * 1000 ),
		] );
		while (
			Date.now() < deadline &&
			images.some( ( img ) => ! img.complete )
		) {
			await sleep( 50 );
		}
		await Promise.race( [
			new Promise( ( resolve ) =>
				win.requestAnimationFrame( () =>
					win.requestAnimationFrame( resolve )
				)
			),
			sleep( 1000 ),
		] );
	}

	/**
	 * The state of one frame load, with the capture when it is `ok`.
	 * @param {*} frame
	 * @param {*} item
	 * @param {*} runId
	 * @param {*} config
	 */
	async function capture( frame, item, runId, config ) {
		if ( ! ( await loadFrame( frame, item.url, config.timeouts.load ) ) ) {
			return { state: 'timeout' };
		}
		// Taken as soon as the frame loaded: the settle time is counted from here.
		// eslint-disable-next-line @wordpress/no-unused-vars-before-return
		const loadedAt = Date.now();
		const win = frameWindow( frame );
		if ( ! win ) {
			return { state: 'blocked' };
		}
		// Must never 2: a document with the admin bar was not rendered as a visitor, whatever carried it there.
		if (
			win.perfvrtCapture !== runId ||
			win.document.getElementById( 'wpadminbar' )
		) {
			return { state: 'not_marked' };
		}
		await settle( win, loadedAt, config );
		return { state: 'ok', capture: window.perfvrtCollect( win ) };
	}

	window.perfvrtFrame = { precheck, makeFrame, capture };
} )();
