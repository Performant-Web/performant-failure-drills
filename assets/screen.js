( function () {
	'use strict';
	var wp = window.wp;
	var form = document.getElementById( 'perfdrills-start' );

	function chosen( name ) {
		var el = document.querySelector( 'input[name="' + name + '"]:checked' );
		return el ? el.value : '';
	}

	function value( name ) {
		var el = document.querySelector( '[name="' + name + '"]' );
		return el ? el.value : '';
	}

	function syncFields() {
		var kind = chosen( 'kind' );
		document.querySelectorAll( '.perfdrills-fields' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-drill' ) !== kind;
		} );
		var scope = document.getElementById( 'perfdrills-scope' );
		var cron = document.getElementById( 'perfdrills-cron-warning' );
		if ( scope ) {
			scope.hidden = 'cron' === kind;
		}
		if ( cron ) {
			cron.hidden = 'cron' !== kind;
		}
	}

	function options( kind ) {
		if ( 'http' === kind ) {
			return { mode: value( 'http_mode' ), seconds: value( 'http_seconds' ), hosts: value( 'hosts' ) };
		}
		if ( 'mail' === kind ) {
			return { mode: value( 'mail_mode' ), seconds: value( 'mail_seconds' ) };
		}
		if ( 'cron' === kind ) {
			return { mode: value( 'cron_mode' ) };
		}
		if ( 'cache' === kind ) {
			return { mode: 'unavailable' };
		}
		return { ms: value( 'queries_ms' ) };
	}

	function showError( error ) {
		var box = document.getElementById( 'perfdrills-error' );
		box.innerHTML = '';
		var notice = document.createElement( 'div' );
		notice.className = 'notice notice-error inline';
		var p = document.createElement( 'p' );
		p.textContent = error && error.message ? error.message : '';
		notice.appendChild( p );
		box.appendChild( notice );
		document.querySelectorAll( '[aria-invalid]' ).forEach( function ( el ) {
			el.removeAttribute( 'aria-invalid' );
		} );
		var field = error && error.data && error.data.field;
		if ( field ) {
			var input = form.querySelector( '[name="' + field + '"]' ) || form.querySelector( '[name$="_' + field + '"]' );
			if ( input ) {
				input.setAttribute( 'aria-invalid', 'true' );
				input.focus();
			}
		}
	}

	function start( event ) {
		event.preventDefault();
		var kind = chosen( 'kind' );
		var data = {
			kind: kind,
			minutes: parseInt( value( 'minutes' ), 10 ),
			scope: 'cron' === kind ? 'everyone' : chosen( 'scope' ),
			options: options( kind ),
		};
		wp.apiFetch( { path: '/performant-drills/v1/start', method: 'POST', data: data } ).then(
			function () {
				window.location.reload();
			},
			showError
		);
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function countdown() {
		var el = document.getElementById( 'perfdrills-countdown' );
		if ( ! el ) {
			return;
		}
		var end = Date.now() + parseInt( el.getAttribute( 'data-seconds' ), 10 ) * 1000;
		var timer = setInterval( function () {
			var left = Math.max( 0, Math.round( ( end - Date.now() ) / 1000 ) );
			el.textContent = pad( Math.floor( left / 60 ) ) + ':' + pad( left % 60 );
			if ( 0 === left ) {
				clearInterval( timer );
				window.location.reload();
			}
		}, 1000 );
	}

	function copyDiagnostics() {
		var box = document.getElementById( 'perfdrills-diagnostics' );
		var button = document.getElementById( 'perfdrills-copy' );
		if ( ! box || ! button ) {
			return;
		}
		button.hidden = false;
		button.addEventListener( 'click', function () {
			function done() {
				wp.a11y.speak( wp.i18n.__( 'Diagnostics copied.', 'performant-failure-drills' ) );
			}
			function fallback() {
				box.focus();
				box.select();
				if ( document.execCommand( 'copy' ) ) {
					done();
				}
			}
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( box.value ).then( done, fallback );
			} else {
				fallback();
			}
		} );
	}

	wp.domReady( function () {
		copyDiagnostics();
		if ( form ) {
			form.addEventListener( 'submit', start );
			form.addEventListener( 'change', syncFields );
			syncFields();
		}
		countdown();
	} );
}() );
