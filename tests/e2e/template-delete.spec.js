const { test, expect, wp, wpEval } = require( './utils' );

const SLUG = 'aptu-delete-me';

const createPage = ( title, template ) => {
	const id = Number( wp( 'post', 'create', '--post_type=page', '--post_status=publish', `--post_title=${ title }`, '--porcelain' ) );
	wp( 'post', 'meta', 'update', String( id ), '_wp_page_template', template );
	return id;
};
const metaOf = ( id ) => wpEval( `echo get_post_meta( ${ id }, '_wp_page_template', true );` );
const cli = ( ...args ) => {
	try {
		return { code: 0, out: wp( 'axle-page-template-usage', ...args ) };
	} catch ( error ) {
		return { code: error.status, out: String( error.stdout || '' ) };
	}
};

// A custom template saved in the Site Editor, as the Site Editor stores it.
const createTemplate = () =>
	wpEval( `
		$id = wp_insert_post( array( 'post_type' => 'wp_template', 'post_name' => '${ SLUG }', 'post_title' => 'APTU Delete Me', 'post_status' => 'publish', 'post_content' => '<!-- wp:post-content /-->' ) );
		wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
		echo get_stylesheet();
	` );

test.describe( 'Deleting a template says what it breaks', () => {
	test.describe.configure( { mode: 'serial' } );

	const pages = [];
	let theme = '';

	test.beforeAll( () => {
		theme = createTemplate();
		pages.push( createPage( 'Delete Check Alpha', SLUG ), createPage( 'Delete Check Beta', SLUG ) );
	} );

	test( 'while the template exists nothing is broken', async ( { rest } ) => {
		const { status, body } = await rest( 'GET', `/axle-page-template-usage/v1/template-usage?template=${ SLUG }` );

		expect( status ).toBe( 200 );
		expect( body.total ).toBe( 0 );
	} );

	test( 'the delete response says how many pages used the template', async ( { rest } ) => {
		const { status, body } = await rest( 'DELETE', `/wp/v2/templates/${ theme }//${ SLUG }?force=true` );

		expect( status ).toBe( 200 );
		expect( body.deleted ).toBe( true );
		expect( body.axle_page_template_usage.total ).toBe( 2 );
		expect( body.axle_page_template_usage.items[ 0 ] ).toMatchObject( { post_type: 'page', count: 2 } );
		expect( JSON.stringify( body.axle_page_template_usage ) ).not.toContain( 'Delete Check' );
	} );

	test( 'WP-CLI lists the same pages and exits 1', () => {
		const result = cli( 'template-usage', SLUG, '--format=json' );

		expect( result.code ).toBe( 1 );
		expect( JSON.parse( result.out )[ 0 ] ).toMatchObject( { post_type: 'page', count: 2 } );
	} );

	test( 'the pages can be moved in one batch and put back with Undo', async ( { rest } ) => {
		const moved = await rest( 'POST', '/axle-page-template-usage/v1/template-move', { template: SLUG, post_type: 'page', to: 'default' } );

		expect( moved.status ).toBe( 200 );
		expect( moved.body.moved ).toBe( 2 );
		expect( moved.body.remaining ).toBe( 0 );
		expect( metaOf( pages[ 0 ] ) ).toBe( 'default' );

		const undone = await rest( 'POST', '/axle-page-template-usage/v1/template-undo', { batch: moved.body.batch } );

		expect( undone.status ).toBe( 200 );
		expect( undone.body.undone ).toBe( 2 );
		expect( metaOf( pages[ 0 ] ) ).toBe( SLUG );
	} );

	test( 'a template the theme still has cannot be used to move pages', async ( { rest } ) => {
		const { status } = await rest( 'POST', '/axle-page-template-usage/v1/template-move', { template: 'page-no-title', post_type: 'page', to: 'default' } );

		expect( status ).toBe( 400 );
	} );

	test( 'people without the right get no count', async ( { request } ) => {
		const response = await request.get( `/index.php?rest_route=${ encodeURIComponent( '/axle-page-template-usage/v1/template-usage' ) }&template=${ SLUG }`, { headers: { 'X-WP-Nonce': 'none' } } );

		expect( [ 401, 403 ] ).toContain( response.status() );
	} );
} );
