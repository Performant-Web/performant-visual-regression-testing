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

	function cancel() {
		apiFetch( { path: base + '/runs/cancel', method: 'POST' } ).then( reload, failed );
	}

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
		}
	} );
}( window.wp.apiFetch, window.perfvrtScreen ) );
