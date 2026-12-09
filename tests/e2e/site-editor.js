// Opens a template part in the Site Editor with the "Where it shows" panel expanded.

/**
 * Opens the part, closes the welcome guides, shows the settings sidebar and expands the panel.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                           id   Part ID, theme//slug.
 * @return {Promise<boolean>} False when this WordPress has no plugin panels in the Site Editor.
 */
async function openPartPanel( page, id ) {
	await page.goto( `/wp-admin/site-editor.php?postType=wp_template_part&postId=${ encodeURIComponent( id ) }&canvas=edit` );
	await page.waitForFunction( () => window.wp && window.wp.data && window.wp.data.select( 'core/editor' ) && window.wp.data.select( 'core/editor' ).getCurrentPostId() );
	if ( ! ( await page.evaluate( () => !! ( window.wp.editor && window.wp.editor.PluginDocumentSettingPanel ) ) ) ) {
		return false;
	}

	await page.evaluate( () => {
		const prefs = window.wp.data.dispatch( 'core/preferences' );
		[ 'welcomeGuide', 'welcomeGuideStyles', 'welcomeGuidePage', 'welcomeGuideTemplate' ].forEach( ( name ) => prefs.set( 'core/edit-site', name, false ) );
		prefs.set( 'core', 'welcomeGuide', false );
	} );
	const guide = page.getByRole( 'dialog', { name: /welcome/i } );
	if ( await guide.isVisible().catch( () => false ) ) {
		await page.keyboard.press( 'Escape' );
	}

	const toggle = page.getByRole( 'button', { name: 'Where it shows' } );
	if ( ! ( await toggle.isVisible().catch( () => false ) ) ) {
		await page.getByRole( 'button', { name: 'Settings', exact: true } ).first().click();
	}
	if ( 'true' !== ( await toggle.getAttribute( 'aria-expanded' ) ) ) {
		await toggle.click();
	}

	return true;
}

module.exports = { openPartPanel };
