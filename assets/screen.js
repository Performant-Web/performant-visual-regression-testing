( function ( apiFetch, config ) {
	'use strict';
	var base = '/' + config.namespace;

	function reload() {
		window.location.reload();
	}

	function failed( error ) {
		window.alert( ( error && error.message ) || config.failed );
	}

	function add() {
		var field = document.getElementById( 'perfvrt-url' );
		var message = document.getElementById( 'perfvrt-url-error' );
		message.textContent = '';
		apiFetch( { path: base + '/pages', method: 'POST', data: { url: field.value } } ).then( reload, function ( error ) {
			message.textContent = ( error && error.message ) || config.failed;
		} );
	}

	function remove( button ) {
		var url = button.getAttribute( 'data-perfvrt-url' );
		if ( ! window.confirm( config.confirm.replace( '%s', url ) ) ) {
			return;
		}
		apiFetch( { path: base + '/pages/' + button.getAttribute( 'data-perfvrt-remove' ), method: 'DELETE' } ).then( reload, failed );
	}

	function ignores( button, method, key ) {
		apiFetch( {
			path: base + '/pages/' + button.getAttribute( 'data-perfvrt-for' ) + '/ignores',
			method: method,
			data: { key: key }
		} ).then( reload, failed );
	}

	function accept( button ) {
		var which = button.getAttribute( 'data-perfvrt-accept' );
		apiFetch( { path: base + '/results/accept', method: 'POST', data: { pages: 'all' === which ? 'all' : [ parseInt( which, 10 ) ] } } ).then( function ( answer ) {
			if ( answer.message ) {
				window.sessionStorage.setItem( 'perfvrtNotice', answer.message );
			}
			reload();
		}, failed );
	}

	function showNotice() {
		var message = window.sessionStorage.getItem( 'perfvrtNotice' );
		var wrap = document.querySelector( '.wrap' );
		if ( ! message || ! wrap ) {
			return;
		}
		window.sessionStorage.removeItem( 'perfvrtNotice' );
		var notice = document.createElement( 'div' );
		var text = document.createElement( 'p' );
		notice.className = 'notice inline';
		text.textContent = message;
		notice.appendChild( text );
		var heading = wrap.querySelector( 'h1' );
		wrap.insertBefore( notice, heading ? heading.nextSibling : wrap.firstChild );
	}

	showNotice();

	// The button starts hidden in the markup, so it appears only where this script runs.
	var copyButton = document.querySelector( '[data-perfvrt-copy]' );
	if ( copyButton ) {
		copyButton.hidden = false;
	}

	// Copies the text without sending anything anywhere; if the clipboard is unavailable, selects it instead.
	function copy() {
		var field = document.getElementById( 'perfvrt-diagnostics' );
		var message = document.getElementById( 'perfvrt-copy-status' );
		function select() {
			field.focus();
			field.select();
			message.textContent = config.select;
		}
		if ( ! navigator.clipboard || ! navigator.clipboard.writeText ) {
			select();
			return;
		}
		navigator.clipboard.writeText( field.value ).then( function () {
			message.textContent = config.copied;
		}, select );
	}

	function cancel() {
		apiFetch( { path: base + '/runs/cancel', method: 'POST' } ).then( reload, failed );
	}

	function saveSetting( box, data ) {
		var message = document.getElementById( 'perfvrt-foot-error' );
		var was = ! box.checked;
		message.textContent = '';
		apiFetch( { path: base + '/settings', method: 'POST', data: data } ).then( reload, function ( error ) {
			box.checked = was;
			message.textContent = ( error && error.message ) || config.failed;
		} );
	}

	document.addEventListener( 'change', function ( event ) {
		var box = event.target;
		if ( box.hasAttribute( 'data-perfvrt-keep' ) ) {
			saveSetting( box, { keep_data: box.checked } );
		} else if ( box.hasAttribute( 'data-perfvrt-width' ) ) {
			var widths = [];
			document.querySelectorAll( '[data-perfvrt-width]' ).forEach( function ( input ) {
				if ( input.checked ) {
					widths.push( input.getAttribute( 'data-perfvrt-width' ) );
				}
			} );
			saveSetting( box, { widths: widths } );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( 'button' ) : null;
		if ( ! button ) {
			return;
		}
		if ( button.hasAttribute( 'data-perfvrt-add' ) ) {
			add();
		} else if ( button.hasAttribute( 'data-perfvrt-remove' ) ) {
			remove( button );
		} else if ( button.hasAttribute( 'data-perfvrt-ignore' ) ) {
			ignores( button, 'POST', button.getAttribute( 'data-perfvrt-ignore' ) );
		} else if ( button.hasAttribute( 'data-perfvrt-unignore' ) ) {
			ignores( button, 'DELETE', button.getAttribute( 'data-perfvrt-unignore' ) );
		} else if ( button.hasAttribute( 'data-perfvrt-accept' ) ) {
			accept( button );
		} else if ( button.hasAttribute( 'data-perfvrt-cancel' ) ) {
			cancel();
		} else if ( button.hasAttribute( 'data-perfvrt-copy' ) ) {
			copy();
		}
	} );
}( window.wp.apiFetch, window.perfvrtScreen ) );
