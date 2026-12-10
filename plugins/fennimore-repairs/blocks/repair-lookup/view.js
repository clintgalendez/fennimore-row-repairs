/**
 * Repair lookup: validates, calls the REST endpoint, renders a claim ticket.
 * Plain JS, no build step. All server data goes through textContent.
 */
( function () {
	'use strict';

	var PHONE = '01632 960418';
	var CODE_RE = /^[0-9A-HJKMNP-TV-Z]{8}$/;

	function normalizeCode( raw ) {
		var s = raw.toUpperCase().replace( /[\s-]+/g, '' ).replace( /O/g, '0' ).replace( /[IL]/g, '1' );
		if ( s.length === 10 && s.indexOf( 'FR' ) === 0 ) {
			s = s.slice( 2 );
		}
		return CODE_RE.test( s ) ? 'FR-' + s.slice( 0, 4 ) + '-' + s.slice( 4 ) : '';
	}

	function h( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}

	function setFieldError( input, message ) {
		var error = document.getElementById( input.id + '-error' );
		error.textContent = message;
		error.hidden = ! message;
		if ( message ) {
			input.setAttribute( 'aria-invalid', 'true' );
		} else {
			input.removeAttribute( 'aria-invalid' );
		}
	}

	function notice( kind, title, lines ) {
		var box = h( 'div', 'frr-notice frr-notice--' + kind );
		box.setAttribute( 'role', 'alert' );
		box.appendChild( h( 'p', 'frr-notice__title', title ) );
		lines.forEach( function ( line ) {
			box.appendChild( h( 'p', 'frr-notice__text', line ) );
		} );
		return box;
	}

	function ticket( data, onReset ) {
		var art = h( 'article', 'frr-ticket' );
		art.setAttribute( 'data-status', data.status );
		art.setAttribute( 'aria-labelledby', 'frr-ticket-device' );

		var stub = h( 'div', 'frr-ticket__stub' );
		stub.appendChild( h( 'p', 'frr-ticket__shop', 'Fennimore Row Repairs · Claim ticket' ) );
		stub.appendChild( h( 'p', 'frr-ticket__code', data.code ) );
		art.appendChild( stub );

		var body = h( 'div', 'frr-ticket__body' );
		var device = h( 'h2', 'frr-ticket__device', data.device );
		device.id = 'frr-ticket-device';
		device.tabIndex = -1;
		body.appendChild( device );

		var status = h( 'p', 'frr-ticket__status' );
		status.appendChild( h( 'span', 'frr-ticket__status-label', 'Status ' ) );
		status.appendChild( h( 'strong', 'frr-ticket__status-value', data.label ) );
		body.appendChild( status );

		if ( data.status === 'ready' ) {
			body.appendChild( h( 'p', 'frr-ticket__stamp', 'Ready to collect' ) );
		}
		body.appendChild( h( 'p', 'frr-ticket__message', data.message ) );

		var holes = h( 'ol', 'frr-ticket__holes' );
		holes.setAttribute( 'aria-label', 'Progress' );
		data.stages.forEach( function ( label, i ) {
			var li = h( 'li', 'frr-ticket__hole' );
			if ( i < data.stage ) {
				li.classList.add( 'is-done' );
			}
			if ( i === data.stage ) {
				li.classList.add( 'is-current' );
				li.setAttribute( 'aria-current', 'step' );
			}
			li.appendChild( h( 'span', 'frr-ticket__punch' ) ).setAttribute( 'aria-hidden', 'true' );
			li.appendChild( h( 'span', 'frr-ticket__hole-label', label ) );
			if ( i < data.stage ) {
				li.appendChild( h( 'span', 'screen-reader-text', ' (done)' ) );
			}
			holes.appendChild( li );
		} );
		body.appendChild( holes );

		body.appendChild( h( 'h3', 'frr-ticket__history-title', 'History' ) );
		var history = h( 'ol', 'frr-ticket__history' );
		data.history.forEach( function ( entry ) {
			var li = h( 'li', 'frr-ticket__entry' );
			var time = h( 'time', 'frr-ticket__when', entry.display );
			time.setAttribute( 'datetime', entry.date );
			li.appendChild( time );
			li.appendChild( h( 'span', 'frr-ticket__what', entry.label ) );
			if ( entry.note ) {
				li.appendChild( h( 'span', 'frr-ticket__note', entry.note ) );
			}
			history.appendChild( li );
		} );
		body.appendChild( history );

		var actions = h( 'div', 'frr-ticket__actions' );
		var print = h( 'button', 'frr-ticket__print', 'Print this ticket' );
		print.type = 'button';
		print.addEventListener( 'click', function () {
			window.print();
		} );
		var again = h( 'button', 'frr-ticket__again', 'Check another ticket' );
		again.type = 'button';
		again.addEventListener( 'click', onReset );
		actions.appendChild( print );
		actions.appendChild( again );
		body.appendChild( actions );

		art.appendChild( body );
		return art;
	}

	function init( root ) {
		var form = root.querySelector( '.frr-lookup__form' );
		var code = root.querySelector( '#frr-code' );
		var last4 = root.querySelector( '#frr-last4' );
		var submit = root.querySelector( '.frr-lookup__submit' );
		var result = root.querySelector( '.frr-lookup__result' );
		var submitText = submit.textContent;
		var busy = false;

		form.hidden = false;
		root.querySelector( '.frr-lookup__nojs' ).hidden = true;

		function show( node ) {
			result.replaceChildren( node );
		}

		function reset() {
			result.replaceChildren();
			form.hidden = false;
			form.reset();
			code.focus();
		}

		function setBusy( on ) {
			busy = on;
			submit.disabled = on;
			submit.textContent = on ? 'Checking…' : submitText;
			root.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( busy ) {
				return;
			}
			var normalized = normalizeCode( code.value );
			var digits = last4.value.replace( /\s+/g, '' );
			var firstBad = null;

			setFieldError( code, normalized ? '' : 'That doesn’t look like a ticket number. It’s FR followed by eight letters and numbers, like FR-7K3Q-92MD.' );
			if ( ! normalized ) {
				firstBad = code;
			}
			var digitsOk = /^\d{4}$/.test( digits );
			setFieldError( last4, digitsOk ? '' : 'Enter exactly four numbers: the last four of your phone number.' );
			if ( ! digitsOk && ! firstBad ) {
				firstBad = last4;
			}
			if ( firstBad ) {
				result.replaceChildren();
				firstBad.focus();
				return;
			}

			code.value = normalized;
			setBusy( true );
			show( h( 'p', 'frr-lookup__loading', 'Looking up ' + normalized + '…' ) );

			fetch( root.dataset.endpoint, {
				method: 'POST',
				credentials: 'omit',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( { code: normalized, last4: digits, token: root.dataset.token } ),
			} )
				.then( function ( response ) {
					return response.json().then( function ( body ) {
						return { status: response.status, body: body };
					} );
				} )
				.then( function ( res ) {
					if ( res.status === 200 ) {
						form.hidden = true;
						show( ticket( res.body, reset ) );
						document.getElementById( 'frr-ticket-device' ).focus();
					} else if ( res.status === 429 ) {
						show( notice( 'limit', 'Too many tries', [ res.body.message ] ) );
					} else {
						show(
							notice( 'nomatch', 'No match', [
								'We couldn’t find a repair with that ticket number and those four digits.',
								'Check both against your stub. The digits are from the phone number you gave us at the counter. Still stuck? Call ' + PHONE + ', Monday to Saturday, 9 to 6.',
							] )
						);
					}
				} )
				.catch( function () {
					show( notice( 'error', 'Couldn’t check right now', [ 'Our system didn’t answer. Try again in a minute, or call ' + PHONE + '.' ] ) );
				} )
				.finally( function () {
					setBusy( false );
				} );
		} );
	}

	document.querySelectorAll( '.frr-lookup' ).forEach( init );
} )();
