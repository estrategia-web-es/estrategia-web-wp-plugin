/**
 * The browser side of the form, with the Interactivity API.
 *
 * It is an ES module that WordPress loads as is (viewScriptModule in
 * block.json): there is no build step. Without JavaScript the form works
 * the same —the <form> posts to the same endpoint and comes back with a
 * redirect—; this only avoids the reload.
 *
 * What it does:
 * - submit: sends the form with fetch, shows the message in the aria-live
 *   area and marks the fields the server reports as invalid. When it went
 *   well (2.3.0) context.sent hides the fields (.is-sent) and dresses the
 *   message (.is-success), and the focus goes to the message, scrolled to
 *   the middle of the screen: on a phone the button is often at the bottom
 *   and a line of text under it went unseen (David, 29-10-2026).
 * - 2.11.0: files travel in the same FormData (the form is multipart when it
 *   has a File field), and a dossier form that saved well answers with
 *   «redirect»: the page goes to the dossier's own link, where the server
 *   renders what was saved and what is missing.
 * - start (first focus): if the page comes from an old cache and its token
 *   is older than 12 hours, it asks for a new one. It does not always ask:
 *   the token carries the time the page was rendered, which is what measures
 *   the minimum filling time, and renewing it on first focus would punish
 *   whoever fills it in quickly with autocomplete.
 *
 * How to maintain: the texts this file shows come from the server (response
 * messages and context.networkError), never written here — that way they are
 * translated with the .po and with WPML like everything else.
 * The trap: the actions are generators (function*) so as not to lose the
 * context after each yield; with async/await, getContext() would fail after
 * the first await. And submit needs withSyncEvent because it calls
 * preventDefault() synchronously.
 */
import { store, getContext, getElement, withSyncEvent } from '@wordpress/interactivity';

const STALE_SECONDS = 12 * 60 * 60;

function clearErrors( form ) {
	form.querySelectorAll( '[data-af-error]' ).forEach( ( el ) => {
		el.textContent = '';
	} );
	form.querySelectorAll( '[aria-invalid="true"]' ).forEach( ( el ) => {
		el.removeAttribute( 'aria-invalid' );
	} );
}

function showErrors( form, errors ) {
	let first = null;
	Object.entries( errors ).forEach( ( [ name, message ] ) => {
		const holder = form.querySelector( `[data-af-error="${ CSS.escape( name ) }"]` );
		const found = form.elements.namedItem( `fields[${ name }]` ) || form.elements.namedItem( `files[${ name }][]` ) || form.elements.namedItem( `fields[${ name }][]` );
		// 2.22.0: a Checkboxes field is fields[name][], a RadioNodeList when it has several boxes.
		// Every box is marked (aria-invalid is not allowed on its fieldset) and the first takes the focus.
		const inputs = found && typeof found.setAttribute !== 'function' && found.length !== undefined ? Array.from( found ) : [ found ];
		if ( holder ) {
			holder.textContent = message;
		}
		inputs.forEach( ( input ) => {
			if ( input && input.setAttribute ) {
				input.setAttribute( 'aria-invalid', 'true' );
				first = first || input;
			}
		} );
	} );
	if ( first ) {
		first.focus();
	}
}

// After the class change has been painted: hidden fields shorten the page.
function showSent( form ) {
	const status = form.querySelector( '.estrategia-web-forms__status' );
	if ( ! status ) {
		return;
	}
	window.requestAnimationFrame( () => {
		const still = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		status.focus( { preventScroll: true } );
		status.scrollIntoView( { block: 'center', behavior: still ? 'auto' : 'smooth' } );
	} );
}

store( 'estrategia-web-forms', {
	actions: {
		*start() {
			const ctx = getContext();
			if ( ctx.started ) {
				return;
			}
			ctx.started = true;
			const form = getElement().ref;
			const tokenInput = form.querySelector( '[name="_af_token"]' );
			const issued = parseInt( ( tokenInput.value || '0' ).split( '.' )[ 0 ], 10 );
			if ( Date.now() / 1000 - issued < STALE_SECONDS ) {
				return;
			}
			try {
				const def = form.querySelector( '[name="_af_def"]' ).value;
				const url = new URL( ctx.tokenUrl, window.location.href );
				url.searchParams.set( 'def', def );
				const response = yield fetch( url, { credentials: 'omit' } );
				if ( response.ok ) {
					const data = yield response.json();
					if ( data.token ) {
						tokenInput.value = data.token;
					}
				}
			} catch ( e ) {
				// Without a new token it is sent with the old one and the server will say if it expired.
			}
		},

		submit: withSyncEvent( function* ( event ) {
			event.preventDefault();
			const ctx = getContext();
			const form = getElement().ref;
			if ( ctx.busy ) {
				return;
			}
			ctx.busy = true;
			ctx.message = '';
			ctx.isError = false;
			ctx.sent = false;
			clearErrors( form );

			const body = new FormData( form );
			body.append( '_af_js', '1' );
			try {
				const response = yield fetch( form.action, {
					method: 'POST',
					body,
					credentials: 'omit',
					headers: { Accept: 'application/json' },
				} );
				const data = yield response.json();
				// 2.11.0, a dossier: the server sends it to its own link (with the message waiting
				// there), the same page a submission without JavaScript lands on.
				if ( data.ok && data.redirect ) {
					window.location.assign( data.redirect );
					return;
				}
				ctx.isError = ! data.ok;
				ctx.message = data.message || '';
				if ( data.ok ) {
					form.reset();
					ctx.sent = true;
					showSent( form );
					// 1.1.0: signal for whoever measures conversions (modules/google-tags).
					// Only the form name, never what was typed. Without JS (submission
					// with redirect) the page that comes back fires it instead
					// (Blocks::announce(), with detail.returned).
					document.dispatchEvent( new CustomEvent( 'estrategia-web:form-sent', { detail: { form: form.getAttribute( 'id' ) || '' } } ) );
				} else {
					showErrors( form, data.errors || {} );
				}
			} catch ( e ) {
				ctx.isError = true;
				ctx.message = ctx.networkError;
			} finally {
				ctx.busy = false;
			}
		} ),
	},
} );
