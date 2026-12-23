const { test, expect, wp } = require( './utils' );

test.describe( 'Where a synced pattern is used', () => {
	test.describe.configure( { mode: 'serial' } );

	let pattern = 0;
	const pages = [];

	test.beforeAll( () => {
		pattern = Number( wp( 'post', 'create', '--post_type=wp_block', '--post_status=publish', '--post_title=Round7 CTA', '--post_content=<!-- wp:paragraph --><p>Call us</p><!-- /wp:paragraph -->', '--porcelain' ) );
		const block = `<!-- wp:block {"ref":${ pattern }} /-->`;
		pages.push( Number( wp( 'post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Round7 Uses CTA', `--post_content=${ block }`, '--porcelain' ) ) );
		pages.push( Number( wp( 'post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Round7 No CTA', '--post_content=Plain', '--porcelain' ) ) );
	} );

	test.afterAll( () => {
		[ ...pages, pattern ].forEach( ( id ) => {
			try {
				wp( 'post', 'delete', String( id ), '--force' );
			} catch ( error ) {
				// The pattern is already gone after the delete test.
			}
		} );
	} );

	test( 'the route lists the pages that show the pattern', async ( { rest } ) => {
		const { status, body } = await rest( 'GET', `/axle-page-template-usage/v1/pattern-usage?id=${ pattern }` );

		expect( status ).toBe( 200 );
		expect( body.total ).toBe( 1 );
		expect( body.items[ 0 ] ).toMatchObject( { post_type: 'page', count: 1 } );
		expect( JSON.stringify( body ) ).not.toContain( 'Round7 No CTA' );
	} );

	test( 'the route refuses an ID that is not a pattern', async ( { rest } ) => {
		const { status } = await rest( 'GET', `/axle-page-template-usage/v1/pattern-usage?id=${ pages[ 0 ] }` );

		expect( status ).toBe( 404 );
	} );

	test( 'WP-CLI lists the same places and can fail a deploy', () => {
		const rows = JSON.parse( wp( 'axle-page-template-usage', 'pattern-usage', String( pattern ), '--format=json' ) );

		expect( rows ).toEqual( [ { kind: 'page', count: 1, ids: String( pages[ 0 ] ) } ] );
		expect( () => wp( 'axle-page-template-usage', 'pattern-usage', String( pattern ), '--fail-if-used' ) ).toThrow();
	} );

	test( 'the pages list narrows to the pages that show the pattern', async ( { page } ) => {
		await page.goto( `/wp-admin/edit.php?post_type=page&axle_ptu_pattern=${ pattern }` );

		await expect( page.locator( '#the-list' ) ).toContainText( 'Round7 Uses CTA' );
		await expect( page.locator( '#the-list' ) ).not.toContainText( 'Round7 No CTA' );
		await expect( page.locator( '.subsubsub a.current' ) ).toContainText( 'Round7 CTA' );
	} );

	test( 'deleting the pattern over REST says what it left behind', async ( { rest } ) => {
		const { status, body } = await rest( 'DELETE', `/wp/v2/blocks/${ pattern }?force=true` );

		expect( status ).toBe( 200 );
		expect( body.deleted ).toBe( true );
		expect( body.axle_page_template_usage_pattern.total ).toBe( 1 );
	} );
} );
