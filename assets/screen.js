( function ( apiFetch, config ) {
	'use strict';
	const base = '/' + config.namespace;

	function reload() {
		window.location.reload();
	}

	function failed( error ) {
		// A native prompt is the plain, accessible choice for this one-line notice.
		// eslint-disable-next-line no-alert
		window.alert( ( error && error.message ) || config.failed );
	}

	function copyDiagnostics( button ) {
		const box = document.getElementById( 'perfvrt-diagnostics' );
		const status = document.getElementById( 'perfvrt-copy-status' );
		function fallback() {
			box.focus();
			box.select();
			status.textContent = button.getAttribute( 'data-select' );
		}
		if (
			window.navigator.clipboard &&
			window.navigator.clipboard.writeText
		) {
			window.navigator.clipboard
				.writeText( box.value )
				.then( function () {
					status.textContent = button.getAttribute( 'data-copied' );
				}, fallback );
		} else {
			fallback();
		}
	}

	function add() {
		const field = document.getElementById( 'perfvrt-url' );
		const message = document.getElementById( 'perfvrt-url-error' );
		message.textContent = '';
		apiFetch( {
			path: base + '/pages',
			method: 'POST',
			data: { url: field.value },
		} ).then( reload, function ( error ) {
			message.textContent = ( error && error.message ) || config.failed;
		} );
	}

	function element( tag, text ) {
		const node = document.createElement( tag );
		node.textContent = text;
		return node;
	}

	function addSuggestion( button, url, message ) {
		message.textContent = '';
		apiFetch( {
			path: base + '/pages',
			method: 'POST',
			data: { url },
		} ).then(
			function () {
				window.location.hash = 'perfvrt-suggestions';
				reload();
			},
			function ( error ) {
				message.textContent =
					( error && error.message ) || config.failed;
				button.focus();
			}
		);
	}

	function suggest() {
		const text = config.suggest;
		const status = document.getElementById( 'perfvrt-suggest-status' );
		const list = document.querySelector( '#perfvrt-suggestions ul' );
		list.textContent = '';
		status.textContent = '';
		apiFetch( { path: base + '/suggestions' } ).then(
			function ( answer ) {
				const items = answer.suggestions || [];
				if ( 0 === items.length ) {
					status.textContent = text.empty;
				} else if ( answer.at_cap ) {
					status.textContent = text.cap.replace( '%d', text.cap_n );
				}
				items.forEach( function ( item ) {
					const line = document.createElement( 'li' );
					const button = element( 'button', text.add );
					const message = element( 'span', '' );
					button.type = 'button';
					button.className = 'button';
					button.disabled = !! answer.at_cap;
					message.className = 'perfvrt-error';
					message.setAttribute( 'role', 'alert' );
					button.addEventListener( 'click', function () {
						addSuggestion( button, item.url, message );
					} );
					line.appendChild( element( 'strong', item.title ) );
					line.appendChild( document.createTextNode( ' ' ) );
					line.appendChild( element( 'code', item.url ) );
					line.appendChild( document.createTextNode( ' ' ) );
					line.appendChild( button );
					line.appendChild( message );
					list.appendChild( line );
				} );
			},
			function ( error ) {
				const retry = element( 'button', text.retry );
				retry.type = 'button';
				retry.className = 'button';
				retry.setAttribute( 'data-perfvrt-suggest', '' );
				status.textContent = text.error.replace(
					'%s',
					( error && error.message ) || config.failed
				);
				status.appendChild( document.createTextNode( ' ' ) );
				status.appendChild( retry );
			}
		);
	}

	function remove( button ) {
		const url = button.getAttribute( 'data-perfvrt-url' );
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( config.confirm.replace( '%s', url ) ) ) {
			return;
		}
		apiFetch( {
			path:
				base + '/pages/' + button.getAttribute( 'data-perfvrt-remove' ),
			method: 'DELETE',
		} ).then( reload, failed );
	}

	function ignores( button, method, key ) {
		apiFetch( {
			path:
				base +
				'/pages/' +
				button.getAttribute( 'data-perfvrt-for' ) +
				'/ignores',
			method,
			data: { key },
		} ).then( reload, failed );
	}

	function accept( button ) {
		const which = button.getAttribute( 'data-perfvrt-accept' );
		apiFetch( {
			path: base + '/results/accept',
			method: 'POST',
			data: {
				pages: 'all' === which ? 'all' : [ parseInt( which, 10 ) ],
			},
		} ).then( function ( answer ) {
			if ( answer.message ) {
				window.sessionStorage.setItem(
					'perfvrtNotice',
					answer.message
				);
			}
			reload();
		}, failed );
	}

	function showNotice() {
		const message = window.sessionStorage.getItem( 'perfvrtNotice' );
		const wrap = document.querySelector( '.wrap' );
		if ( ! message || ! wrap ) {
			return;
		}
		window.sessionStorage.removeItem( 'perfvrtNotice' );
		const notice = document.createElement( 'div' );
		const text = document.createElement( 'p' );
		notice.className = 'notice inline';
		text.textContent = message;
		notice.appendChild( text );
		const heading = wrap.querySelector( 'h1' );
		wrap.insertBefore(
			notice,
			heading ? heading.nextSibling : wrap.firstChild
		);
	}

	showNotice();

	function cancel() {
		apiFetch( { path: base + '/runs/cancel', method: 'POST' } ).then(
			reload,
			failed
		);
	}

	function saveSetting( box, data ) {
		const message = document.getElementById( 'perfvrt-foot-error' );
		const was = ! box.checked;
		message.textContent = '';
		apiFetch( {
			path: base + '/settings',
			method: 'POST',
			data,
		} ).then( reload, function ( error ) {
			box.checked = was;
			message.textContent = ( error && error.message ) || config.failed;
		} );
	}

	function saveWidths( fieldset, widths, box ) {
		const message = fieldset.querySelector( '.perfvrt-error' );
		message.textContent = '';
		apiFetch( {
			path:
				base +
				'/pages/' +
				fieldset.getAttribute( 'data-perfvrt-page-widths' ) +
				'/widths',
			method: 'POST',
			data: { widths },
		} ).then( reload, function ( error ) {
			if ( box ) {
				box.checked = ! box.checked;
			}
			message.textContent = ( error && error.message ) || config.failed;
		} );
	}

	document.addEventListener( 'change', function ( event ) {
		const box = event.target;
		if ( box.hasAttribute( 'data-perfvrt-page-width' ) ) {
			const fieldset = box.closest( '[data-perfvrt-page-widths]' );
			const widths = [];
			fieldset
				.querySelectorAll( '[data-perfvrt-page-width]' )
				.forEach( function ( input ) {
					if ( input.checked ) {
						widths.push(
							input.getAttribute( 'data-perfvrt-page-width' )
						);
					}
				} );
			saveWidths( fieldset, widths, box );
		} else if ( box.hasAttribute( 'data-perfvrt-keep' ) ) {
			saveSetting( box, { keep_data: box.checked } );
		} else if ( box.hasAttribute( 'data-perfvrt-width' ) ) {
			const widths = [];
			document
				.querySelectorAll( '[data-perfvrt-width]' )
				.forEach( function ( input ) {
					if ( input.checked ) {
						widths.push(
							input.getAttribute( 'data-perfvrt-width' )
						);
					}
				} );
			saveSetting( box, { widths } );
		}
	} );

	document.addEventListener( 'click', function ( event ) {
		const button = event.target.closest
			? event.target.closest( 'button' )
			: null;
		if ( ! button ) {
			return;
		}
		if ( button.hasAttribute( 'data-perfvrt-widths-toggle' ) ) {
			const open = 'true' !== button.getAttribute( 'aria-expanded' );
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			document.getElementById(
				button.getAttribute( 'aria-controls' )
			).hidden = ! open;
		} else if ( button.hasAttribute( 'data-perfvrt-widths-site' ) ) {
			saveWidths(
				button.closest( '[data-perfvrt-page-widths]' ),
				null,
				null
			);
		} else if ( button.hasAttribute( 'data-perfvrt-add' ) ) {
			add();
		} else if ( button.hasAttribute( 'data-perfvrt-suggest' ) ) {
			suggest();
		} else if ( button.hasAttribute( 'data-perfvrt-remove' ) ) {
			remove( button );
		} else if ( button.hasAttribute( 'data-perfvrt-ignore' ) ) {
			ignores(
				button,
				'POST',
				button.getAttribute( 'data-perfvrt-ignore' )
			);
		} else if ( button.hasAttribute( 'data-perfvrt-unignore' ) ) {
			ignores(
				button,
				'DELETE',
				button.getAttribute( 'data-perfvrt-unignore' )
			);
		} else if ( button.hasAttribute( 'data-perfvrt-accept' ) ) {
			accept( button );
		} else if ( button.hasAttribute( 'data-perfvrt-cancel' ) ) {
			cancel();
		} else if ( button.hasAttribute( 'data-perfvrt-copy' ) ) {
			copyDiagnostics( button );
		}
	} );

	// Without JavaScript the buttons stay hidden and the textarea still works.
	document
		.querySelectorAll( '[data-perfvrt-copy], [data-perfvrt-suggest]' )
		.forEach( function ( b ) {
			b.hidden = false;
		} );

	// After Add reloaded the tab, show the list again (only if the owner pressed the button first).
	if ( '#perfvrt-suggestions' === window.location.hash ) {
		const again = document.querySelector( '[data-perfvrt-suggest]' );
		if ( again ) {
			suggest();
		}
	}
} )( window.wp.apiFetch, window.perfvrtScreen );
