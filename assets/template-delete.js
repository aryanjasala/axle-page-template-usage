/**
 * Axle Page Template Usage in the Site Editor: after a template is deleted, a snackbar says how
 * many pages used it, and offers to move them to the default template. The move is one history
 * batch with an Undo button here and in the plugin's History tab.
 *
 * @param {Object} wp The WordPress script globals.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.apiFetch || ! wp.data || ! wp.i18n ) {
		return;
	}

	const apiFetch = wp.apiFetch;
	const { __, _n, sprintf } = wp.i18n;
	const NAMESPACE = '/axle-page-template-usage/v1';

	const notices = () => wp.data.dispatch( 'core/notices' );

	/**
	 * Shows a snackbar that stays until it is dismissed.
	 *
	 * @param {string} status  success, info or error.
	 * @param {string} message Text.
	 * @param {Array}  actions Buttons: { label, onClick } or { label, url }.
	 */
	function notify( status, message, actions ) {
		notices().createNotice( status, message, {
			type: 'snackbar',
			isDismissible: true,
			explicitDismiss: true,
			actions: actions || [],
		} );
	}

	/**
	 * Puts a move back.
	 *
	 * @param {string} batch Batch ID of the move.
	 */
	function undo( batch ) {
		apiFetch( { path: NAMESPACE + '/template-undo', method: 'POST', data: { batch } } )
			.then( ( result ) => {
				notify(
					'success',
					sprintf(
						/* translators: %s: number of pages. */
						_n( 'Put back %s page.', 'Put back %s pages.', result.undone, 'axle-page-template-usage' ),
						Number( result.undone ).toLocaleString()
					)
				);
			} )
			.catch( ( error ) => notify( 'error', error && error.message ? error.message : __( 'The move could not be undone.', 'axle-page-template-usage' ) ) );
	}

	/**
	 * Moves every item of one post type off the deleted template, asking again while some are left.
	 *
	 * @param {string} slug    Template that was deleted.
	 * @param {Object} item    Impact item: post_type, label, count.
	 * @param {string} batch   Batch of an earlier call.
	 * @param {number} moved   Items moved so far.
	 * @param {number} after   Where the last call stopped looking, 0 for the start.
	 * @param {number} skipped Items left alone so far because the person cannot edit them.
	 */
	function move( slug, item, batch, moved, after, skipped ) {
		apiFetch( {
			path: NAMESPACE + '/template-move',
			method: 'POST',
			data: { template: slug, post_type: item.post_type, to: 'default', batch, after },
		} )
			.then( ( result ) => {
				const total = moved + result.moved;
				const left = skipped + result.skipped;
				// A call can stop after looking at many items it may not edit, with none moved: carry on from where it stopped.
				// No place to carry on from means every item was looked at, and what is left is what the person may not edit.
				if ( result.remaining > 0 && result.next > 0 ) {
					move( slug, item, result.batch || batch, total, result.next, left );
					return;
				}

				let message = sprintf(
					/* translators: %s: number of items. */
					_n( 'Moved %s item to the default template.', 'Moved %s items to the default template.', total, 'axle-page-template-usage' ),
					Number( total ).toLocaleString()
				);
				if ( left > 0 ) {
					message +=
						' ' +
						sprintf(
							/* translators: %s: number of items. */
							_n( '%s item was left alone because you cannot edit it.', '%s items were left alone because you cannot edit them.', left, 'axle-page-template-usage' ),
							Number( left ).toLocaleString()
						);
				}
				notify(
					left > 0 || result.remaining > 0 ? 'warning' : 'success',
					message,
					result.batch ? [ { label: __( 'Undo', 'axle-page-template-usage' ), onClick: () => undo( result.batch ) } ] : []
				);
			} )
			.catch( ( error ) => notify( 'error', error && error.message ? error.message : __( 'The pages could not be moved.', 'axle-page-template-usage' ) ) );
	}

	/**
	 * Says what the delete left behind.
	 *
	 * @param {Object} impact From the delete response: slug, total, items, restore_url.
	 */
	function announce( impact ) {
		const actions = impact.items.map( ( item ) => ( {
			label: sprintf(
				/* translators: %s: how many items, such as "40 pages". */
				__( 'Move %s to Default', 'axle-page-template-usage' ),
				item.label
			),
			onClick: () => move( impact.slug, item, '', 0, 0, 0 ),
		} ) );

		if ( impact.restore_url ) {
			actions.push( { label: __( 'Restore the template', 'axle-page-template-usage' ), url: impact.restore_url } );
		}

		notify(
			'warning',
			sprintf(
				/* translators: 1: number of items, 2: template slug. */
				_n( '%1$s item still uses the deleted template "%2$s" and now shows the default layout.', '%1$s items still use the deleted template "%2$s" and now show the default layout.', impact.total, 'axle-page-template-usage' ),
				Number( impact.total ).toLocaleString(),
				impact.slug
			),
			actions
		);
	}

	// The Site Editor deletes a template with DELETE /wp/v2/templates/<theme>//<slug>. The server adds the count to the answer.
	apiFetch.use( ( options, next ) => {
		const method = String( options.method || 'GET' ).toUpperCase();
		const path = String( options.path || '' );

		if ( 'DELETE' !== method || ! /^\/wp\/v2\/templates\/[^?]+\/\/[^?]+/.test( path ) ) {
			return next( options );
		}

		return next( options ).then( ( response ) => {
			const impact = response && response.axle_page_template_usage;
			if ( impact && impact.total > 0 && Array.isArray( impact.items ) ) {
				announce( impact );
			}

			return response;
		} );
	} );
}( window.wp ) );
