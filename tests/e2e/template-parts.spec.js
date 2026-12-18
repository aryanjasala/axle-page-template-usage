const { test, expect, wp, wpEval } = require( './utils' );
const { openPartPanel } = require( './site-editor' );

// A block theme written for this spec: page.html shows "Header (dark)" (which holds the logo part) and a
// pattern with the promo part; single.html and index.html show the plain header; a landing template shows
// only the footer; page-about.html shows the header and a sidebar part the theme does not have.
// Not "...-parts": core finds a part's slug by the first "parts/" in its path, so such a folder name breaks every slug.
const THEME = 'aptu-tpu';
const REPORT = '/wp-admin/themes.php?page=axle-page-template-usage';

const part = ( slug ) => `<!-- wp:template-part {"slug":"${ slug }"} /-->`;
const FILES = {
	'style.css': '/*\nTheme Name: APTU Parts\nVersion: 1.0.0\n*/\n',
	'theme.json': JSON.stringify( {
		version: 2,
		customTemplates: [ { name: 'aptu-landing', title: 'APTU Landing', postTypes: [ 'page' ] } ],
		templateParts: [
			{ name: 'header', title: 'Header', area: 'header' },
			{ name: 'header-dark', title: 'Header (dark)', area: 'header' },
			{ name: 'footer', title: 'Footer', area: 'footer' },
			{ name: 'logo', title: 'Logo', area: 'uncategorized' },
			{ name: 'promo', title: 'Promo', area: 'uncategorized' },
		],
	} ),
	'templates/index.html': part( 'header' ) + '<!-- wp:post-content /-->' + part( 'footer' ),
	'templates/page.html': '<!-- wp:group --><div class="wp-block-group">' + part( 'header-dark' ) + '</div><!-- /wp:group --><!-- wp:pattern {"slug":"aptu-tpu/promo"} /--><!-- wp:post-content /-->' + part( 'footer' ),
	'templates/single.html': part( 'header' ) + '<!-- wp:post-content /-->' + part( 'footer' ),
	'templates/aptu-landing.html': '<!-- wp:post-content /-->' + part( 'footer' ),
	'templates/page-about.html': part( 'header' ) + part( 'sidebar' ) + '<!-- wp:post-content /-->',
	'parts/header.html': '<!-- wp:site-title /-->',
	'parts/header-dark.html': part( 'logo' ),
	'parts/logo.html': '<!-- wp:site-logo /-->',
	'parts/footer.html': '<!-- wp:paragraph --><p>APTU footer</p><!-- /wp:paragraph -->',
	'parts/promo.html': '<!-- wp:paragraph --><p>APTU promo</p><!-- /wp:paragraph -->',
	'patterns/promo.php': '<?php\n/**\n * Title: APTU Promo\n * Slug: aptu-tpu/promo\n * Inserter: no\n */\n?>\n' + part( 'promo' ) + '\n',
};

const writeTheme = () =>
	wpEval( `
		$root  = get_theme_root() . '/${ THEME }';
		$files = json_decode( base64_decode( '${ Buffer.from( JSON.stringify( FILES ) ).toString( 'base64' ) }' ), true );
		foreach ( $files as $path => $content ) {
			wp_mkdir_p( dirname( "$root/$path" ) );
			file_put_contents( "$root/$path", $content );
		}
		wp_clean_themes_cache();
	` );
const removeTheme = () =>
	wpEval( `
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		global $wp_filesystem;
		$wp_filesystem->delete( get_theme_root() . '/${ THEME }', true );
		wp_clean_themes_cache();
	` );
const create = ( type, title, extra = [] ) => Number( wp( 'post', 'create', `--post_type=${ type }`, '--post_status=publish', `--post_title=${ title }`, ...extra, '--porcelain' ) );
// `wp ... parts` exits with 1 while an item shows a part the theme lacks.
const partsCli = () => {
	try {
		return { code: 0, rows: JSON.parse( wp( 'axle-page-template-usage', 'parts', '--format=json' ) ) };
	} catch ( error ) {
		return { code: error.status, rows: JSON.parse( String( error.stdout || '[]' ) ) };
	}
};

test.describe( 'Which pages show a template part', () => {
	test.describe.configure( { mode: 'serial' } );

	let original;
	const ids = {};

	test.beforeAll( () => {
		original = wp( 'theme', 'list', '--status=active', '--field=name' );
		const old = wp( 'post', 'list', '--post_type=page,post', '--post_status=any', '--format=ids' );
		if ( old ) {
			wp( 'post', 'delete', ...old.split( ' ' ), '--force' );
		}
		writeTheme();
		wp( 'theme', 'activate', THEME );
		ids.plain = create( 'page', 'PP Plain' );
		ids.landing = create( 'page', 'PP Landing', [ '--meta_input={"_wp_page_template":"aptu-landing"}' ] );
		ids.about = create( 'page', 'PP About', [ '--post_name=about' ] );
		ids.post = create( 'post', 'PP Post' );
	} );

	test.afterAll( () => {
		wp( 'post', 'delete', ...Object.values( ids ).map( String ), '--force' );
		wp( 'theme', 'activate', original );
		removeTheme();
		wp( 'option', 'delete', 'axle_page_template_usage_switch_result' );
	} );

	test( 'the Templates tab lists every part with the pages and posts that show it, and flags a part the theme lacks', async ( { page } ) => {
		await page.goto( REPORT );
		const card = page.locator( '.aptu-parts' );
		await expect( card.getByRole( 'heading', { name: 'Template parts' } ) ).toBeVisible();
		const row = ( slug ) => card.locator( `tr[data-part="${ slug }"]` );

		await expect( row( 'footer' ) ).toContainText( '2 pages, 1 post' );
		await expect( row( 'header' ) ).toContainText( '1 page, 1 post' );
		await expect( row( 'header-dark' ) ).toContainText( '1 page' );
		// Inside another part, and inside a pattern, count too.
		await expect( row( 'logo' ) ).toContainText( '1 page' );
		await expect( row( 'promo' ) ).toContainText( '1 page' );
		await expect( row( 'footer' ) ).toContainText( 'Pages' );

		// The about page's template points at a part the theme does not have: it shows nothing there.
		await expect( row( 'sidebar' ) ).toContainText( 'Missing' );
		await expect( row( 'sidebar' ) ).toContainText( '1 page' );
		await expect( card.locator( '.aptu-parts-missing .axle-stat__value' ) ).toHaveText( '1' );
		await expect( card.locator( '.aptu-parts-missing' ) ).toContainText( 'item shows nothing where a part should be' );
		await expect( card.locator( '.aptu-parts-missing' ) ).toHaveClass( /axle-stat--error/ );

		const edit = row( 'footer' ).getByRole( 'link', { name: /Edit "Footer" in the Site Editor/ } );
		await expect( edit ).toHaveAttribute( 'href', new RegExp( `postType=wp_template_part&postId=${ THEME }%2F%2Ffooter&canvas=edit` ) );
	} );

	test( 'a count opens the list of those pages, with a view that says so', async ( { page } ) => {
		await page.goto( REPORT );
		await page.locator( '.aptu-parts tr[data-part="footer"]' ).getByRole( 'link', { name: '2 pages' } ).click();
		await expect( page ).toHaveURL( /axle_ptu_part=footer/ );
		await expect( page.locator( '#the-list .row-title' ) ).toHaveText( [ 'PP Landing', 'PP Plain' ] );
		const view = page.locator( '.subsubsub li.aptu_part a' );
		await expect( view ).toHaveText( 'Shows “Footer” (2)' );
		await expect( view ).toHaveAttribute( 'aria-current', 'page' );

		await page.goto( '/wp-admin/edit.php?post_type=page&axle_ptu_part=header' );
		await expect( page.locator( '#the-list .row-title' ) ).toHaveText( [ 'PP About' ] );
		await page.goto( '/wp-admin/edit.php?post_type=post&axle_ptu_part=header' );
		await expect( page.locator( '#the-list .row-title' ) ).toHaveText( [ 'PP Post' ] );

		// All brings every page back.
		await page.goto( '/wp-admin/edit.php?post_type=page&axle_ptu_part=footer' );
		await page.locator( '.subsubsub li.all a' ).click();
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 3 );
	} );

	test( 'a template saved in the Site Editor and the posts page setting change the answer', async ( { rest } ) => {
		const usage = async ( slug ) => ( await rest( 'GET', `/axle-page-template-usage/v1/template-part-usage?id=${ THEME }//${ slug }` ) ).body;
		expect( await usage( 'header-dark' ) ).toMatchObject( { total: 1, exists: true } );

		// The page template, edited in the Site Editor to show the plain header.
		wpEval( `
			$id = wp_insert_post( array( 'post_type' => 'wp_template', 'post_status' => 'publish', 'post_name' => 'page', 'post_title' => 'Pages', 'post_content' => '<!-- wp:template-part {"slug":"header"} /--><!-- wp:post-content /-->' ) );
			wp_set_object_terms( $id, '${ THEME }', 'wp_theme' );
		` );
		expect( ( await usage( 'header-dark' ) ).total ).toBe( 0 );
		const header = await usage( 'header' );
		expect( header.items ).toEqual( [
			expect.objectContaining( { post_type: 'page', count: 2, text: '2 pages' } ),
			expect.objectContaining( { post_type: 'post', count: 1, text: '1 post' } ),
		] );
		expect( header.templates.map( ( template ) => template.slug ) ).toEqual( expect.arrayContaining( [ 'index', 'page', 'single', 'page-about' ] ) );
		wpEval( `foreach ( get_posts( array( 'post_type' => 'wp_template', 'name' => 'page', 'post_status' => 'any' ) ) as $post ) { wp_delete_post( $post->ID, true ); }` );

		// The posts page shows the blog, with index.html here, whatever its own template.
		wp( 'option', 'update', 'show_on_front', 'page' );
		wp( 'option', 'update', 'page_for_posts', String( ids.landing ) );
		try {
			expect( ( await usage( 'header' ) ).items[ 0 ] ).toMatchObject( { post_type: 'page', count: 2 } );
			expect( ( await usage( 'footer' ) ).items[ 0 ] ).toMatchObject( { post_type: 'page', count: 2 } );
		} finally {
			wp( 'option', 'update', 'show_on_front', 'posts' );
			wp( 'option', 'update', 'page_for_posts', '0' );
		}
	} );

	test( 'WP-CLI lists the parts and exits with 1 while a page shows a part the theme lacks, and Site Health says so', () => {
		const broken = partsCli();
		expect( broken.code ).toBe( 1 );
		expect( broken.rows.find( ( row ) => 'sidebar' === row.part ) ).toMatchObject( { exists: 'no', total: 1, items: 'page:1', templates: 'page-about' } );
		expect( broken.rows.find( ( row ) => 'footer' === row.part ) ).toMatchObject( { exists: 'yes', total: 3, items: 'page:2, post:1' } );

		const health = () => JSON.parse( wpEval( "wp_set_current_user( 1 ); echo wp_json_encode( AryanX\\Axle\\PageTemplateUsage\\Plugin::instance() ? ( new AryanX\\Axle\\PageTemplateUsage\\Health( AryanX\\Axle\\PageTemplateUsage\\Plugin::instance()->missing(), null, AryanX\\Axle\\PageTemplateUsage\\Plugin::instance()->template_parts() ) )->run_parts() : null );" ) );
		expect( health() ).toMatchObject( { status: 'recommended', label: '1 item shows nothing where a template part should be' } );

		// Once the theme has the part, all is well.
		wpEval( `file_put_contents( get_theme_root() . '/${ THEME }/parts/sidebar.html', '<!-- wp:paragraph --><p>Sidebar</p><!-- /wp:paragraph -->' ); wp_clean_themes_cache();` );
		try {
			expect( partsCli().code ).toBe( 0 );
			expect( health().status ).toBe( 'good' );
		} finally {
			wpEval( `unlink( get_theme_root() . '/${ THEME }/parts/sidebar.html' ); wp_clean_themes_cache();` );
		}
	} );

	test( 'the Site Editor shows where the part being edited shows', async ( { page } ) => {
		test.skip( ! ( await openPartPanel( page, `${ THEME }//footer` ) ), 'This WordPress has no document panels for plugins in the Site Editor.' );
		const panel = page.locator( '.aptu-parts-panel' );
		await expect( panel ).toContainText( 'Shown on 2 pages, 1 post' );
		await expect( panel ).toContainText( 'In 4 templates' );
		await expect( panel.getByRole( 'link', { name: '2 pages' } ) ).toHaveAttribute( 'href', /axle_ptu_part=footer/ );
	} );
} );
