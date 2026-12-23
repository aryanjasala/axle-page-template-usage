/**
 * Axle Page Template Usage in the editors, for synced patterns: a "Where it shows" panel for the
 * pattern being edited, and a snackbar after a pattern is deleted that says what now shows nothing
 * in its place. Read only: it changes nothing.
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

	/**
	 * Sentences that say where a pattern shows, from one answer of the server.
	 *
	 * @param {Object} data Usage: items [ { post_type, text, url } ], templates, parts, patterns [ { title } ], truncated.
	 * @return {Array} Lines: { key, text, url }.
	 */
	function lines( data ) {
		const out = [];
		( data.items || [] ).forEach( ( item ) => out.push( { key: 'item-' + item.post_type, text: item.text, url: item.url } ) );
		const named = ( key, list, label ) => {
			if ( list && list.length ) {
				out.push( { key, text: sprintf( label( list.length ), list.length.toLocaleString() ) + ': ' + list.map( ( entry ) => entry.title ).join( ', ' ) } );
			}
		};
		named(
			'templates',
			data.templates,
			/* translators: %s: number of templates. */
			( count ) => _n( '%s template', '%s templates', count, 'axle-page-template-usage' )
		);
		named(
			'parts',
			data.parts,
			/* translators: %s: number of template parts. */
			( count ) => _n( '%s template part', '%s template parts', count, 'axle-page-template-usage' )
		);
		named(
			'patterns',
			data.patterns,
			/* translators: %s: number of other patterns. */
			( count ) => _n( '%s other pattern', '%s other patterns', count, 'axle-page-template-usage' )
		);
		return out;
	}

	// The panel for the pattern being edited.
	const editorApi = wp.editor || {};
	const PluginDocumentSettingPanel = editorApi.PluginDocumentSettingPanel || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( PluginDocumentSettingPanel && wp.plugins && wp.element && wp.components && wp.url ) {
		const el = wp.element.createElement;
		const { useState, useEffect } = wp.element;
		const { useSelect } = wp.data;
		const { Spinner } = wp.components;
		const { addQueryArgs } = wp.url;

		const Body = ( { data } ) => {
			const list = lines( data );
			const children = [];
			if ( ! list.length ) {
				children.push( el( 'p', { key: 'none' }, __( 'No page, post, template or template part shows this pattern now.', 'axle-page-template-usage' ) ) );
			} else {
				children.push(
					el(
						'ul',
						{ key: 'list' },
						list.map( ( line ) => el( 'li', { key: line.key }, line.url ? el( 'a', { href: line.url }, line.text ) : line.text ) )
					)
				);
				children.push( el( 'p', { key: 'note', className: 'description' }, __( 'A change to this pattern shows in all of them.', 'axle-page-template-usage' ) ) );
			}
			if ( data.truncated ) {
				children.push( el( 'p', { key: 'cut', className: 'description' }, __( 'The list was cut short. There may be more.', 'axle-page-template-usage' ) ) );
			}
			return el( 'div', { className: 'aptu-parts-panel__body' }, children );
		};

		const WhereItShows = () => {
			const { type, id } = useSelect( ( select ) => {
				const editor = select( 'core/editor' );
				return { type: editor.getCurrentPostType(), id: editor.getCurrentPostId() };
			}, [] );
			const [ state, setState ] = useState( { loading: true, data: null } );

			useEffect( () => {
				if ( 'wp_block' !== type || ! id ) {
					return undefined;
				}
				let live = true;
				setState( { loading: true, data: null } );
				apiFetch( { path: addQueryArgs( '/axle-page-template-usage/v1/pattern-usage', { id } ) } )
					.then( ( data ) => live && setState( { loading: false, data } ) )
					.catch( () => live && setState( { loading: false, data: null } ) );
				return () => {
					live = false;
				};
			}, [ type, id ] );

			if ( 'wp_block' !== type ) {
				return null;
			}

			let body;
			if ( state.loading ) {
				body = el( Spinner );
			} else if ( ! state.data ) {
				body = el( 'p', null, __( 'Where this pattern shows could not be loaded.', 'axle-page-template-usage' ) );
			} else {
				body = el( Body, { data: state.data } );
			}

			return el( PluginDocumentSettingPanel, { name: 'axle-page-template-usage-pattern', title: __( 'Where it shows', 'axle-page-template-usage' ), className: 'aptu-parts-panel' }, body );
		};

		wp.plugins.registerPlugin( 'axle-page-template-usage-pattern', { render: WhereItShows } );
	}

	// The Site Editor deletes a pattern with DELETE /wp/v2/blocks/<id>. The server adds what showed it to the answer.
	apiFetch.use( ( options, next ) => {
		const method = String( options.method || 'GET' ).toUpperCase();
		if ( 'DELETE' !== method || ! /^\/wp\/v2\/blocks\/\d+/.test( String( options.path || '' ) ) ) {
			return next( options );
		}

		return next( options ).then( ( response ) => {
			const usage = response && response.axle_page_template_usage_pattern;
			if ( usage && wp.data.dispatch( 'core/notices' ) ) {
				const list = lines( usage );
				const actions = list.filter( ( line ) => line.url ).map( ( line ) => ( { label: line.text, url: line.url } ) );
				if ( usage.restore_url ) {
					actions.push( { label: __( 'Restore the pattern', 'axle-page-template-usage' ), url: usage.restore_url } );
				}
				wp.data.dispatch( 'core/notices' ).createNotice(
					'warning',
					sprintf(
						/* translators: %s: pattern name. */
						__( 'The pattern "%s" was deleted, and places that showed it now show nothing in its place.', 'axle-page-template-usage' ),
						usage.title
					) + ( list.length ? ' ' + list.map( ( line ) => line.text ).join( '; ' ) + '.' : '' ),
					{ type: 'snackbar', isDismissible: true, explicitDismiss: true, actions }
				);
			}

			return response;
		} );
	} );
}( window.wp ) );
