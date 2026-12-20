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
		} else if ( button.hasAttribute( 'data-perfvrt-cancel' ) ) {
			cancel();
		}
	} );
}( window.wp.apiFetch, window.perfvrtScreen ) );
