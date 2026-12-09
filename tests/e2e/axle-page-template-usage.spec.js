const { test, expect, wp, wpEval } = require( './utils' );

// Twenty Twenty-Five (set in global setup) offers one page template: "Page No Title" (page-no-title).
const NO_TITLE = 'page-no-title';
const GONE = 'templates/retired-landing.php';

test.describe( 'Axle Page Template Usage', () => {
	const ids = {};

	test.beforeAll( () => {
		const create = ( title, template, status = 'publish' ) => {
			const id = wp( 'post', 'create', '--post_type=page', `--post_status=${ status }`, `--post_title=${ title }`, '--porcelain' );
			if ( template ) {
				wp( 'post', 'meta', 'update', id, '_wp_page_template', template );
			}
			return Number( id );
		};

		ids.plain = create( 'PTU Plain page' );
		ids.noTitle = create( 'PTU No title page', NO_TITLE );
		ids.noTitleDraft = create( 'PTU No title draft', NO_TITLE, 'draft' );
		ids.gone = create( 'PTU Retired landing', GONE );
	} );

	test.afterAll( () => {
		wp( 'post', 'delete', ...Object.values( ids ).map( String ), '--force' );
	} );

	test( 'shows the template of every page, with missing templates flagged', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=page' );

		const row = ( id ) => page.locator( `#post-${ id } .column-axle_page_template_usage` );
		await expect( page.getByRole( 'columnheader', { name: /Template/ } ).first() ).toBeVisible();
		await expect( row( ids.plain ) ).toHaveText( 'Default' );
		await expect( row( ids.noTitle ) ).toHaveText( 'Page No Title' );
		await expect( row( ids.gone ) ).toContainText( 'Missing template' );
		await expect( row( ids.gone ).locator( '.aptu-missing' ) ).toHaveCSS( 'color', 'rgb(138, 36, 36)' );
		await expect( row( ids.gone ) ).toContainText( GONE );
		// The red mark is the warning here: notices only show on the plugin's own screen.
		await expect( page.locator( '.aptu-missing-notice, .aptu-missing-alert' ) ).toHaveCount( 0 );
	} );

	test( 'filters the list by template, with counts in the dropdown', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=page' );

		const options = await page.locator( '#filter-by-template option' ).allTextContents();
		expect( options ).toContain( 'Page No Title (2)' );
		expect( options ).toContain( 'Missing template (1)' );

		await page.locator( '#filter-by-template' ).selectOption( NO_TITLE );
		await page.locator( '#post-query-submit' ).click();
		await expect( page.locator( '#the-list .row-title' ) ).toHaveText( [ 'PTU No title draft', 'PTU No title page' ] );

		await page.goto( '/wp-admin/edit.php?post_type=page&axle_page_template_usage=__missing' );
		await expect( page.locator( '#the-list .row-title' ) ).toHaveText( [ 'PTU Retired landing' ] );
	} );

	test( 'clicking the column heading sorts by template and keeps every page', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=page' );
		const total = await page.locator( '#the-list tr' ).count();

		await page.locator( 'th#axle_page_template_usage a' ).click();
		await expect( page ).toHaveURL( /orderby=axle_page_template_usage/ );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( total );

		const cells = await page.locator( '#the-list .column-axle_page_template_usage' ).allInnerTexts();
		const firstNoTitle = cells.findIndex( ( text ) => text.includes( 'Page No Title' ) );
		const lastDefault = cells.map( ( text ) => text.trim() ).lastIndexOf( 'Default' );
		expect( firstNoTitle ).toBeGreaterThan( lastDefault );
	} );

	test( 'sorting by template keeps every page on the default template together, whatever other fields it has', async ( { page } ) => {
		// No template, but another custom field. Sorting used to read that field instead.
		const other = wp( 'post', 'create', '--post_type=page', '--post_status=publish', '--post_title=PTU Custom field', '--meta_input={"zzz_note":"zzz"}', '--porcelain' );
		const defaults = async () =>
			( await page.locator( '#the-list .column-axle_page_template_usage' ).allInnerTexts() )
				.map( ( text, index ) => ( 'Default' === text.trim() ? index : -1 ) )
				.filter( ( index ) => index >= 0 );
		try {
			await page.goto( '/wp-admin/edit.php?post_type=page&orderby=axle_page_template_usage&order=asc' );
			await expect( page.locator( '#the-list tr' ) ).toHaveCount( 5 );
			expect( await defaults() ).toEqual( [ 0, 1 ] );

			await page.goto( '/wp-admin/edit.php?post_type=page&orderby=axle_page_template_usage&order=desc' );
			expect( await defaults() ).toEqual( [ 3, 4 ] );
		} finally {
			wp( 'post', 'delete', other, '--force' );
		}
	} );

	test( 'a "Missing template" view next to All and Published lists the pages on a missing template', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=page' );
		const view = page.locator( '.subsubsub li.aptu_missing a' );
		await expect( view ).toHaveText( 'Missing template (1)' );
		await expect( view ).not.toHaveAttribute( 'aria-current', 'page' );

		await view.click();
		await expect( page.locator( '#the-list .row-title' ) ).toHaveText( [ 'PTU Retired landing' ] );
		await expect( page.locator( '.subsubsub li.aptu_missing a' ) ).toHaveAttribute( 'aria-current', 'page' );
		await expect( page.locator( '.subsubsub li.all a' ) ).not.toHaveClass( /current/ );

		// All brings the whole list back.
		await page.locator( '.subsubsub li.all a' ).click();
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 4 );
	} );

	test( 'quick edit keeps the column after saving', async ( { page } ) => {
		await page.goto( '/wp-admin/edit.php?post_type=page' );

		const row = page.locator( `#post-${ ids.plain }` );
		await row.hover();
		await row.locator( 'button.editinline' ).click();
		await page.locator( `#edit-${ ids.plain } select[name="page_template"]` ).selectOption( NO_TITLE );
		await page.locator( `#edit-${ ids.plain } .save` ).click();

		await expect( page.locator( `#post-${ ids.plain } .column-axle_page_template_usage` ) ).toHaveText( 'Page No Title' );
		wp( 'post', 'meta', 'update', String( ids.plain ), '_wp_page_template', 'default' );
	} );

	test( 'report lists used, unused and missing templates and moves pages off a missing one', async ( { page } ) => {
		await page.goto( '/wp-admin/themes.php?page=axle-page-template-usage' );

		const section = page.locator( '.aptu-report__section', { has: page.getByRole( 'heading', { name: 'Pages' } ) } );
		await expect( section.locator( `tr[data-template="${ NO_TITLE }"] .axle-badge` ) ).toHaveText( 'In use' );
		await expect( section.locator( `tr[data-template="${ GONE }"] .axle-badge` ) ).toHaveText( 'Missing' );
		await expect( section.locator( '.axle-stat--error' ) ).toContainText( '1' );

		const missingRow = section.locator( `tr[data-template="${ GONE }"]` );
		await missingRow.locator( 'select[name="to"]' ).selectOption( NO_TITLE );
		await missingRow.getByRole( 'button', { name: 'Move' } ).click();
		await page.getByRole( 'button', { name: 'Move the items' } ).click();

		await expect( page.locator( '.notice-success' ) ).toContainText( 'Moved 1 item to "Page No Title"' );
		await expect( page.locator( `tr[data-template="${ GONE }"]` ) ).toHaveCount( 0 );
		expect( wp( 'post', 'meta', 'get', String( ids.gone ), '_wp_page_template' ) ).toBe( NO_TITLE );
	} );

	test( 'one click moves at most 500 pages, and says how many are left', async ( { page } ) => {
		test.setTimeout( 180_000 );
		const ids = JSON.parse(
			wpEval( `
				global $wpdb;
				$now = current_time( 'mysql', true );
				$ids = array();
				for ( $batch = 0; $batch < 4; $batch++ ) {
					$rows = array();
					for ( $i = 0; $i < 155; $i++ ) {
						$rows[] = $wpdb->prepare( "( %s, %s, %s, 'publish', 'page', '', '', '', '' )", 'Bulk landing ' . ( $batch * 155 + $i ), $now, $now );
					}
					$wpdb->query( "INSERT INTO {$wpdb->posts} ( post_title, post_date, post_date_gmt, post_status, post_type, post_content, post_excerpt, to_ping, pinged ) VALUES " . implode( ',', $rows ) );
					$first = (int) $wpdb->insert_id;
					$meta  = array();
					for ( $i = 0; $i < 155; $i++ ) {
						$ids[]  = $first + $i;
						$meta[] = $wpdb->prepare( '( %d, %s, %s )', $first + $i, '_wp_page_template', 'templates/bulk-gone.php' );
					}
					$wpdb->query( "INSERT INTO {$wpdb->postmeta} ( post_id, meta_key, meta_value ) VALUES " . implode( ',', $meta ) );
				}
				wp_cache_flush();
				echo wp_json_encode( $ids );
			` )
		);

		await page.goto( '/wp-admin/themes.php?page=axle-page-template-usage' );
		const section = page.locator( '.aptu-report__section', { has: page.getByRole( 'heading', { name: 'Pages' } ) } );
		const row = section.locator( 'tr[data-template="templates/bulk-gone.php"]' );
		await expect( row ).toContainText( '620' );
		await row.locator( 'select[name="to"]' ).selectOption( NO_TITLE );
		await row.getByRole( 'button', { name: 'Move' } ).click();
		await page.getByRole( 'button', { name: 'Move the items' } ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( 'Moved 500 items to "Page No Title".' );
		await expect( page.locator( '.notice-success' ) ).toContainText( '120 more are left.' );

		// The report updates at once: the counts cache is cleared when templates change.
		await expect( row ).toContainText( '120' );
		await row.locator( 'select[name="to"]' ).selectOption( NO_TITLE );
		await row.getByRole( 'button', { name: 'Move' } ).click();
		await page.getByRole( 'button', { name: 'Move the items' } ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( 'Moved 120 items' );
		await expect( page.locator( '.notice-success' ) ).not.toContainText( 'left' );
		await expect( section.locator( 'tr[data-template="templates/bulk-gone.php"]' ) ).toHaveCount( 0 );

		wpEval( `foreach ( ${ JSON.stringify( ids ) } as $id ) { wp_delete_post( $id, true ); }` );
	} );

	test( 'abilities: an agent can read the report, and no ability changes anything', async ( { rest } ) => {
		test.skip( 'yes' !== wpEval( "echo function_exists( 'wp_register_ability' ) ? 'yes' : 'no';" ), 'The Abilities API needs WordPress 6.9.' );
		wp( 'post', 'meta', 'update', String( ids.gone ), '_wp_page_template', GONE );
		const path = ( name ) => `/wp-abilities/v1/abilities/axle-page-template-usage/${ name }/run`;

		const listed = await rest( 'GET', '/wp-abilities/v1/abilities?category=axle-page-template-usage' );
		// Read-only abilities only: moving, undoing and checking an update stay in wp-admin and WP-CLI.
		expect( listed.body.map( ( ability ) => ability.name ).sort() ).toEqual( [
			'axle-page-template-usage/check-theme',
			'axle-page-template-usage/get-missing',
			'axle-page-template-usage/get-preview-url',
			'axle-page-template-usage/get-report',
		] );
		// MCP clients only list abilities marked public.
		expect( JSON.parse( wpEval( `echo wp_json_encode( array_values( array_filter( array_map( function ( $ability ) { $meta = $ability->get_meta(); return ( ! empty( $meta['public'] ) && ! empty( $meta['mcp']['public'] ) ) ? '' : $ability->get_name(); }, wp_get_abilities() ), function ( $name ) { return 0 === strpos( $name, 'axle-page-template-usage/' ); } ) ) );` ) ) ).toEqual( [] );

		const report = await rest( 'GET', path( 'get-report' ) );
		expect( report.status ).toBe( 200 );
		expect( report.body ).toMatchObject( { post_type: 'page', missing: 1 } );
		expect( report.body.templates.find( ( row ) => row.slug === GONE ) ).toMatchObject( { status: 'missing', count: 1 } );

		const found = await rest( 'GET', path( 'get-missing' ) );
		expect( found.status ).toBe( 200 );
		expect( found.body.total ).toBe( 1 );
		expect( found.body.templates[ 0 ] ).toMatchObject( { post_type: 'page', slug: GONE, count: 1, suggestion: { template: 'default', reason: 'default' } } );

		const link = await rest( 'GET', `${ path( 'get-preview-url' ) }?input[post_id]=${ ids.gone }&input[template]=${ NO_TITLE }` );
		expect( link.status ).toBe( 200 );
		expect( link.body.url ).toContain( 'axle_ptu_preview=' + NO_TITLE );
		expect( ( await rest( 'GET', `${ path( 'get-preview-url' ) }?input[post_id]=${ ids.gone }&input[template]=not-a-template` ) ).status ).toBe( 400 );

		// Reading changed nothing.
		expect( wp( 'post', 'meta', 'get', String( ids.gone ), '_wp_page_template' ) ).toBe( GONE );

		// A post type that does not exist is refused, like one the user cannot edit. One without templates says so.
		expect( ( await rest( 'GET', `${ path( 'get-report' ) }?input[post_type]=nope` ) ).status ).toBe( 403 );
		const plain = await rest( 'GET', `${ path( 'get-report' ) }?input[post_type]=post` );
		expect( plain.body.code ).toBe( 'axle_page_template_usage_no_templates' );
	} );

	test( 'WP-CLI lists usage and reassigns', () => {
		wp( 'post', 'meta', 'update', String( ids.gone ), '_wp_page_template', GONE );

		const missing = JSON.parse( wp( 'axle-page-template-usage', 'list', '--post_type=page', '--status=missing', '--format=json' ) );
		expect( missing ).toEqual( [ expect.objectContaining( { slug: GONE, count: 1, status: 'missing' } ) ] );

		expect( wp( 'axle-page-template-usage', 'reassign', 'missing', 'default' ) ).toContain( 'Moved 1 item(s)' );
		expect( wp( 'axle-page-template-usage', 'list', '--status=missing', '--format=count' ) ).toBe( '0' );
	} );
} );
