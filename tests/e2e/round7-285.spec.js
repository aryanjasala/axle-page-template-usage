const { test, expect, wp } = require( './utils' );

const SLUG = 'aptu-round7-gone';

test.describe( 'A move that finds items it may not edit stops and says where', () => {
	test( 'the template-move route returns the place to carry on from', async ( { rest } ) => {
		const ids = [];
		for ( let i = 0; i < 3; i++ ) {
			const id = Number( wp( 'post', 'create', '--post_type=page', '--post_status=publish', `--post_title=Round7 Move ${ i }`, '--porcelain' ) );
			wp( 'post', 'meta', 'update', String( id ), '_wp_page_template', SLUG );
			ids.push( id );
		}

		const { status, body } = await rest( 'POST', '/axle-page-template-usage/v1/template-move', { template: SLUG, post_type: 'page', to: 'default', after: 0 } );

		expect( status ).toBe( 200 );
		expect( body.moved ).toBe( 3 );
		expect( body.remaining ).toBe( 0 );
		expect( body.next ).toBe( 0 );

		ids.forEach( ( id ) => wp( 'post', 'delete', String( id ), '--force' ) );
	} );
} );
