/**
 * Axle Page Template Usage in the Site Editor: a "Where it shows" panel for the
 * template part being edited. Before you change a header or footer, it says how
 * many pages and posts show it, links to those lists, and names the templates
 * that use it. Read only: it changes nothing.
 *
 * @param {Object} wp The WordPress script globals.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.data || ! wp.apiFetch ) {
		return;
	}

	const editorApi = wp.editor || {};
	const PluginDocumentSettingPanel = editorApi.PluginDocumentSettingPanel || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! PluginDocumentSettingPanel ) {
		return;
	}

	const el = wp.element.createElement;
	const { useState, useEffect } = wp.element;
	const { __, _n, sprintf } = wp.i18n;
	const { useSelect } = wp.data;
	const { Spinner } = wp.components;
	const { addQueryArgs } = wp.url;

	/**
	 * The panel body for one answer from the server.
	 *
	 * @param {Object} data Usage: total, items [ { text, url } ], templates [ { title } ], report.
	 * @return {Object} Element.
	 */
	function Usage( { data } ) {
		const children = [];

		if ( data.items.length ) {
			const links = [];
			data.items.forEach( ( item, index ) => {
				if ( index ) {
					links.push( ', ' );
				}
				links.push( el( 'a', { key: item.post_type, href: item.url }, item.text ) );
			} );
			children.push( el( 'p', { key: 'shown' }, __( 'Shown on', 'axle-page-template-usage' ) + ' ', ...links ) );
			children.push( el( 'p', { key: 'note', className: 'description' }, __( 'A change to this part shows on all of them.', 'axle-page-template-usage' ) ) );
		} else {
			children.push( el( 'p', { key: 'none' }, __( 'No page or post shows this part now.', 'axle-page-template-usage' ) ) );
			if ( data.templates.length ) {
				// Archives, search, the 404 page and the blog home are not pages or posts, so the templates still count.
				children.push( el( 'p', { key: 'views', className: 'description' }, __( 'Archive, search and 404 views may still show it.', 'axle-page-template-usage' ) ) );
			}
		}

		if ( data.templates.length ) {
			children.push(
				el(
					'p',
					{ key: 'templates' },
					sprintf(
						/* translators: 1: number of templates, 2: template names, separated by commas. */
						_n( 'In %1$s template: %2$s.', 'In %1$s templates: %2$s.', data.templates.length, 'axle-page-template-usage' ),
						data.templates.length.toLocaleString(),
						data.templates.map( ( template ) => template.title ).join( ', ' )
					)
				)
			);
		}

		children.push( el( 'p', { key: 'report' }, el( 'a', { href: data.report }, __( 'See every template part', 'axle-page-template-usage' ) ) ) );

		return el( 'div', { className: 'aptu-parts-panel__body' }, children );
	}

	function WhereItShows() {
		const { type, id } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				type: editor.getCurrentPostType(),
				id: editor.getCurrentPostId(),
			};
		}, [] );
		const [ state, setState ] = useState( { loading: true, data: null } );

		useEffect( () => {
			if ( 'wp_template_part' !== type || ! id ) {
				return undefined;
			}
			let live = true;
			setState( { loading: true, data: null } );
			wp.apiFetch( { path: addQueryArgs( '/axle-page-template-usage/v1/template-part-usage', { id: String( id ) } ) } )
				.then( ( data ) => live && setState( { loading: false, data } ) )
				.catch( () => live && setState( { loading: false, data: null } ) );
			return () => {
				live = false;
			};
		}, [ type, id ] );

		if ( 'wp_template_part' !== type ) {
			return null;
		}

		let body;
		if ( state.loading ) {
			body = el( Spinner );
		} else if ( ! state.data ) {
			body = el( 'p', null, __( 'Where this part shows could not be loaded.', 'axle-page-template-usage' ) );
		} else {
			body = el( Usage, { data: state.data } );
		}

		return el( PluginDocumentSettingPanel, { name: 'axle-page-template-usage-parts', title: __( 'Where it shows', 'axle-page-template-usage' ), className: 'aptu-parts-panel' }, body );
	}

	wp.plugins.registerPlugin( 'axle-page-template-usage-parts', { render: WhereItShows } );
} )( window.wp );
