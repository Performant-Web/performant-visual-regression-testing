/**
 * The run loop (SPEC §8 F3, and F4 with one pass): the panel, saving, the answers table and the end.
 * The page work for each item is in `frame.js`.
 *
 * Everything happens in the owner's browser, on the site's own origin; nothing is sent anywhere else.
 * @param {*} apiFetch
 * @param {*} config
 */
( function ( apiFetch, config ) {
	'use strict';

	const { __, sprintf } = window.wp.i18n;
	const base = '/' + config.namespace;
	let busy = false;
	let panel = null;
	let stopped = false;

	const sleep = ( ms ) =>
		new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );
	const post = ( path, data ) =>
		apiFetch( { path: base + path, method: 'POST', data } );
	const statusOf = ( error ) =>
		( error && error.data && error.data.status ) || 0;
	const codeOf = ( error ) => ( error && error.code ) || '';
	const pathOf = ( url ) => {
		try {
			return new URL( url ).pathname;
		} catch {
			return url;
		}
	};

	// ---- The panel ----

	function element( tag, text, attributes ) {
		const el = document.createElement( tag );
		if ( text ) {
			el.textContent = text;
		}
		Object.keys( attributes || {} ).forEach( ( name ) =>
			el.setAttribute( name, attributes[ name ] )
		);
		return el;
	}

	function openPanel() {
		panel = element( 'section', '', {
			class: 'perfvrt-panel',
			'aria-labelledby': 'perfvrt-panel-title',
		} );
		panel.appendChild(
			element(
				'h2',
				__( 'Checking…', 'performant-visual-regression-testing' ),
				{ id: 'perfvrt-panel-title' }
			)
		);
		panel.line = element( 'p', '', {
			class: 'perfvrt-progress',
			'aria-live': 'polite',
		} );
		panel.frameBox = element( 'div', '', {
			style: 'overflow:hidden;border:1px solid #c3c4c7;background:#fff;max-width:100%',
		} );
		panel.note = element(
			'p',
			__(
				'Keep this tab in front, and use the same browser for the Before and the check.',
				'performant-visual-regression-testing'
			)
		);
		panel.buttons = element( 'p' );
		panel.append( panel.line );
		if ( window.innerWidth < 782 ) {
			panel.append(
				element(
					'p',
					__(
						'Run checks from a desktop browser',
						'performant-visual-regression-testing'
					)
				)
			);
		}
		// The buttons control the run, so they sit above the frame, which changes as the run goes.
		panel.append( panel.note, panel.buttons, panel.frameBox );
		document
			.querySelector( '.perfvrt-screen h1' )
			.insertAdjacentElement( 'afterend', panel );
	}

	/**
	 * Show a line and buttons: `[ [ label, callback ], … ]`; the callback may return a promise.
	 * @param {*} text
	 * @param {*} buttons
	 */
	function say( text, buttons ) {
		panel.line.textContent = text;
		panel.buttons.textContent = '';
		( buttons || [] ).forEach( ( [ label, callback ] ) => {
			const button = element( 'button', label, {
				type: 'button',
				class: 'button',
			} );
			button.addEventListener( 'click', callback );
			panel.buttons.append( button, ' ' );
		} );
	}

	/**
	 * Show the line and the buttons, and wait for the press: resolves to the index of the button.
	 * @param {*} text
	 * @param {*} labels
	 */
	function ask( text, labels ) {
		return new Promise( ( resolve ) =>
			say(
				text,
				labels.map( ( label, i ) => [ label, () => resolve( i ) ] )
			)
		);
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

	const closeLabel = () =>
		__( 'Close', 'performant-visual-regression-testing' );
	const nothingChanged = () =>
		__( 'Nothing was changed.', 'performant-visual-regression-testing' );

	// ---- Saving ----

	/**
	 * Post, and apply F3's table to the answer: resolves `true` to go on, `false` to stop the run.
	 * @param {*} path
	 * @param {*} body
	 * @param {*} onRefused
	 */
	async function submit( path, body, onRefused ) {
		// Retry (the button) starts this save afresh: one try plus the one automatic retry after 2 seconds, then the message again.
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
				const text = sprintf(
					/* translators: %s: the reason the capture could not be saved. */
					__(
						'The capture could not be saved: %s.',
						'performant-visual-regression-testing'
					),
					error && error.message ? error.message : ''
				);
				if (
					( await ask( text, [
						__( 'Retry', 'performant-visual-regression-testing' ),
						__( 'Cancel', 'performant-visual-regression-testing' ),
					] ) ) === 0
				) {
					continue;
				}
				await cancelRun( null );
				return false;
			}
		}
	}

	/**
	 * 404, 409 and the other refusals, for a save or a finish; a refused capture is saved again as `rejected`.
	 * @param {*} error
	 * @param {*} status
	 * @param {*} retry
	 */
	async function refused( error, status, retry ) {
		if ( status === 404 ) {
			await ask(
				__(
					'That run was cancelled or timed out. Nothing was changed.',
					'performant-visual-regression-testing'
				),
				[ closeLabel() ]
			);
			close( false );
			stopped = true;
			return false;
		}
		if (
			retry &&
			[ 'perfvrt_bad_capture', 'perfvrt_too_large' ].indexOf(
				codeOf( error )
			) !== -1
		) {
			return retry( status );
		}
		await cancelRun(
			( error && error.message ? error.message + ' ' : '' ) +
				nothingChanged()
		);
		return false;
	}

	function save( runId, item, pass, result ) {
		const body = {
			page: item.page,
			width: item.width,
			pass,
			state: result.state,
			status: result.status || null,
		};
		if ( result.capture ) {
			body.capture = result.capture;
		}
		return submit(
			'/runs/' + runId + '/captures',
			body,
			( error, status ) =>
				refused(
					error,
					status,
					result.capture
						? ( code ) =>
								save( runId, item, pass, {
									state: 'rejected',
									status: code,
								} )
						: null
				)
		);
	}

	/**
	 * Cancel on the server; with a message, show it, otherwise the plain "Cancelled."
	 * @param {*} message
	 */
	async function cancelRun( message ) {
		stopped = true;
		try {
			await post( '/runs/cancel' );
		} catch {
			// The run expires by itself in ten minutes; the message below still holds.
		}
		await ask(
			message ||
				__(
					'Cancelled. Nothing was changed.',
					'performant-visual-regression-testing'
				),
			[ closeLabel() ]
		);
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
			const line = sprintf(
				/* translators: 1: position, 2: total, 3: page path, 4: width in pixels. */
				__(
					'%1$d of %2$d: %3$s (%4$s)',
					'performant-visual-regression-testing'
				),
				n + 1,
				items.length,
				pathOf( item.url ),
				item.width
			);
			panel.line.textContent = line;
			if ( ! checked[ item.page ] ) {
				checked[ item.page ] = await window.perfvrtFrame.precheck(
					item,
					config
				);
			}
			const pre = checked[ item.page ];
			for ( let pass = 1; pass <= item.passes && ! stopped; pass++ ) {
				let result = pre;
				if ( pass > 1 && first[ n ] !== 'ok' ) {
					break;
				}
				if ( pre.state === 'ok' ) {
					frame =
						frame && frame.width === String( item.px )
							? frame
							: window.perfvrtFrame.makeFrame(
									panel.frameBox,
									item.px
								);
					result = await window.perfvrtFrame.capture(
						frame,
						item,
						runId,
						config
					);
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
		if (
			await submit(
				'/runs/' + runId + '/finish',
				undefined,
				( error, status ) => refused( error, status, null )
			)
		) {
			close( true );
		}
	}

	async function start( button ) {
		if ( busy ) {
			return;
		}
		busy = true;
		stopped = false;
		const type =
			button.getAttribute( 'data-perfvrt-run' ) === 'check'
				? 'check'
				: 'before';
		const data = { type };
		if ( type === 'before' && button.hasAttribute( 'data-perfvrt-page' ) ) {
			data.pages = [
				parseInt( button.getAttribute( 'data-perfvrt-page' ), 10 ),
			];
		}
		openPanel();
		say( __( 'Checking…', 'performant-visual-regression-testing' ), [] );
		let started;
		try {
			started = await post( '/runs', data );
		} catch ( error ) {
			const message =
				( error && error.message ) ||
				__(
					'That did not work. Reload the screen and try again.',
					'performant-visual-regression-testing'
				);
			const buttons = [ [ closeLabel(), () => close( false ) ] ];
			if (
				statusOf( error ) === 409 &&
				codeOf( error ) === 'perfvrt_busy'
			) {
				buttons.unshift( [
					__(
						'Cancel that run',
						'performant-visual-regression-testing'
					),
					() =>
						post( '/runs/cancel' ).then(
							() => close( true ),
							() => close( true )
						),
				] );
			}
			say( message, buttons );
			return;
		}
		const cancel = element(
			'button',
			__( 'Cancel', 'performant-visual-regression-testing' ),
			{ type: 'button', class: 'button', 'data-perfvrt-stop': '' }
		);
		cancel.addEventListener( 'click', () => {
			if ( ! stopped ) {
				cancelRun( null );
			}
		} );
		panel.buttons.append( cancel );
		await work( started );
	}

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest
			? event.target.closest( 'button[data-perfvrt-run]' )
			: null;
		if ( button ) {
			start( button );
		}
	} );
} )( window.wp.apiFetch, window.perfvrtRunner );
