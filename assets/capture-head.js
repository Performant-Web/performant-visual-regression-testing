/**
 * Runs first on a capture request (SPEC §8 F2). Printed inline by CaptureMode after
 * `window.perfvrtCapture` is set; keep it small: the inline script and style together may not pass 2,048 bytes.
 */
( function ( w ) {
	'use strict';
	const errors = ( w.perfvrtErrors = [] );
	const failed = ( w.perfvrtFailed = [] );
	const add = ( list, max, text ) => {
		if ( list.length < max ) {
			list.push( String( text ).slice( 0, 300 ) );
		}
	};
	w.addEventListener(
		'error',
		( e ) => {
			const t = e.target;
			if ( t && t !== w && t.tagName ) {
				const url = 'SCRIPT' === t.tagName ? t.src : 'LINK' === t.tagName ? t.href : '';
				if ( url ) {
					add( failed, 50, url );
				}
			} else {
				add( errors, 20, e.message );
			}
		},
		true
	);
	w.addEventListener( 'unhandledrejection', ( e ) => {
		const r = e.reason;
		add( errors, 20, r && r.message ? r.message : r );
	} );
} )( window );
