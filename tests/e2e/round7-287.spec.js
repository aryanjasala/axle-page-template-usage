const { test, expect, wp, wpEval } = require( './utils' );

const GONE = 'templates/aptu-import-gone.php';
const TAB = '/wp-admin/themes.php?page=axle-page-template-usage&tab=theme';
const FILE = '/tmp/aptu-import-check.xml';

const exportXml = () =>
	`<?xml version="1.0" encoding="UTF-8" ?><rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><title>Old site</title>` +
	[ [ 'page', 'publish', GONE ], [ 'page', 'publish', GONE ], [ 'page', 'draft', GONE ], [ 'page', 'publish', 'default' ] ]
		.map(
			( item, i ) =>
				`<item><title>Item ${ i }</title><content:encoded><![CDATA[Hello]]></content:encoded><wp:post_id>${ i + 1 }</wp:post_id><wp:status><![CDATA[${ item[ 1 ] }]]></wp:status><wp:post_type><![CDATA[${ item[ 0 ] }]]></wp:post_type><wp:postmeta><wp:meta_key><![CDATA[_wp_page_template]]></wp:meta_key><wp:meta_value><![CDATA[${ item[ 2 ] }]]></wp:meta_value></wp:postmeta></item>`
		)
		.join( '' ) +
	'</channel></rss>';

test.describe( 'Check an import before it runs', () => {
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( () => {
		wpEval( `file_put_contents( '${ FILE }', ${ JSON.stringify( exportXml() ) } );` );
	} );

	test.afterAll( () => {
		wp( 'axle-page-template-usage', 'import-plan', '--clear' );
		wpEval( `@unlink( '${ FILE }' );` );
	} );

	test( 'WP-CLI lists the templates the file expects and exits 1 for an unplanned one', () => {
		let code = 0;
		let out = '';
		try {
			out = wp( 'axle-page-template-usage', 'import-check', FILE, '--format=json' );
		} catch ( error ) {
			code = error.status;
			out = String( error.stdout || '' );
		}

		expect( code ).toBe( 1 );
		const row = JSON.parse( out.slice( out.indexOf( '[' ), out.lastIndexOf( ']' ) + 1 ) ).find( ( r ) => r.template === GONE );
		expect( row ).toMatchObject( { post_type: 'page', count: 2, exists: 'no' } );
	} );

	test( 'a saved plan is applied by the importer, and the draft keeps its template', () => {
		wp( 'axle-page-template-usage', 'import-check', FILE, '--to-default', '--save' );

		const mapped = JSON.parse(
			wpEval( `
				do_action( 'import_start' );
				$meta  = array( array( 'key' => '_wp_page_template', 'value' => '${ GONE }' ) );
				$live  = apply_filters( 'wp_import_post_meta', $meta, 9001, array( 'post_type' => 'page', 'status' => 'publish' ) );
				$draft = apply_filters( 'wp_import_post_meta', $meta, 9002, array( 'post_type' => 'page', 'status' => 'draft' ) );
				do_action( 'import_end' );
				echo wp_json_encode( array( 'live' => $live[0]['value'], 'draft' => $draft[0]['value'], 'plan' => (bool) get_option( 'axle_page_template_usage_import_plan' ) ) );
			` )
		);

		expect( mapped ).toEqual( { live: 'default', draft: GONE, plan: false } );
	} );

	test( 'the Check a theme tab reads an uploaded file and keeps a plan', async ( { page } ) => {
		await page.goto( TAB );
		await page.locator( '#aptu-import-file' ).setInputFiles( { name: 'export.xml', mimeType: 'text/xml', buffer: Buffer.from( exportXml() ) } );
		await page.getByRole( 'button', { name: 'Check the file' } ).click();

		const row = page.locator( `tr[data-template="${ GONE }"]` );
		await expect( row ).toContainText( 'Missing' );
		await expect( row ).toContainText( '2' );

		await row.locator( 'select' ).selectOption( 'default' );
		await page.getByRole( 'button', { name: 'Save the plan' } ).click();
		await expect( page.locator( '.aptu-import .notice-success' ) ).toContainText( 'The plan is saved' );
		expect( wp( 'axle-page-template-usage', 'import-plan' ) ).toContain( GONE );
	} );
} );
