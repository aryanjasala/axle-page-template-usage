/*
 * Axle Page Template Usage admin script.
 *
 * 1. A form with data-aptu-confirm asks first, in place: a box under the form says what
 *    will change and whether it can be undone. {to} in the message becomes the chosen
 *    template. Without this script the form just sends.
 * 2. Notices with class aptu-live are read out by screen readers.
 * 3. Closing a notice that can be dismissed for good (the missing templates notice and
 *    the theme switch notice) remembers it, as its Dismiss link or button would. The
 *    request carries the same nonce, and the server checks it and the capability.
 */
( function () {
	let counter = 0;

	function closeConfirm( form, focusForm ) {
		const box = form.nextElementSibling;
		if ( box && box.classList.contains( 'axle-confirm' ) ) {
			box.parentNode.removeChild( box );
		}
		if ( focusForm ) {
			const first = form.querySelector( 'button[type="submit"]' );
			if ( first ) {
				first.focus();
			}
		}
	}

	function openConfirm( form ) {
		let message = form.getAttribute( 'data-aptu-confirm' );
		const select = form.querySelector( 'select[name="to"]' );
		if ( select && select.selectedOptions && select.selectedOptions[ 0 ] ) {
			message = message.replace( '{to}', select.selectedOptions[ 0 ].textContent );
		}

		const id = 'aptu-confirm-' + ( ++counter );
		const box = document.createElement( 'div' );
		// Moves and undos can be undone again from the history: the warning box, not the danger one.
		box.className = 'axle-confirm aptu-confirm';
		box.setAttribute( 'role', 'group' );
		box.setAttribute( 'aria-labelledby', id );

		const text = document.createElement( 'p' );
		text.id = id;
		text.textContent = message;

		const actions = document.createElement( 'div' );
		actions.className = 'axle-actions';

		const go = document.createElement( 'button' );
		go.type = 'button';
		go.className = 'button button-primary';
		go.textContent = form.getAttribute( 'data-aptu-confirm-label' ) || 'Continue';

		const cancel = document.createElement( 'button' );
		cancel.type = 'button';
		cancel.className = 'button';
		cancel.textContent = form.getAttribute( 'data-aptu-cancel-label' ) || 'Cancel';

		actions.appendChild( go );
		actions.appendChild( cancel );
		box.appendChild( text );
		box.appendChild( actions );
		form.parentNode.insertBefore( box, form.nextSibling );

		go.addEventListener( 'click', function () {
			form.setAttribute( 'data-aptu-confirmed', '1' );
			form.submit();
		} );
		cancel.addEventListener( 'click', function () {
			closeConfirm( form, true );
		} );
		box.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				closeConfirm( form, true );
			}
		} );

		go.focus();
		if ( window.wp && window.wp.a11y ) {
			window.wp.a11y.speak( message, 'assertive' );
		}
	}

	document.addEventListener( 'submit', function ( event ) {
		const form = event.target;

		if ( ! form || ! form.getAttribute || ! form.getAttribute( 'data-aptu-confirm' ) || form.getAttribute( 'data-aptu-confirmed' ) ) {
			return;
		}

		event.preventDefault();
		closeConfirm( form, false );
		openConfirm( form );
	} );

	document.addEventListener( 'click', function ( event ) {
		const button = event.target && event.target.closest ? event.target.closest( '.notice-dismiss' ) : null;
		const notice = button ? button.closest( '.notice' ) : null;
		if ( ! notice || ! window.fetch ) {
			return;
		}

		const url = notice.getAttribute( 'data-aptu-dismiss' );
		const form = notice.querySelector( 'form.aptu-dismiss-form' );
		if ( url ) {
			window.fetch( url, { credentials: 'same-origin', redirect: 'manual' } );
		} else if ( form ) {
			window.fetch( form.action, { method: 'POST', body: new window.FormData( form ), credentials: 'same-origin', redirect: 'manual' } );
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		const notice = document.querySelector( '.aptu-live' );
		if ( notice && window.wp && window.wp.a11y ) {
			window.wp.a11y.speak( notice.textContent.replace( /\s+/g, ' ' ).trim(), 'polite' );
		}
	} );
}() );
