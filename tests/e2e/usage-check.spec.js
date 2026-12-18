const { test, expect, wp, wpEval } = require( './utils' );

const GONE = 'templates/aptu-retired.php';

const createPage = ( title, template ) => {
	const id = Number( wp( 'post', 'create', '--post_type=page', '--post_status=publish', `--post_title=${ title }`, '--porcelain' ) );
	wp( 'post', 'meta', 'update', String( id ), '_wp_page_template', template );
	return id;
};
// WP-CLI commands that exit with 1 when something is missing still print their output.
const run = ( ...args ) => {
	try {
		return { code: 0, out: wp( 'axle-page-template-usage', ...args ) };
	} catch ( error ) {
		return { code: error.status, out: String( error.stdout || '' ) };
	}
};

test.describe( 'Deploy check against the templates pages use', () => {
	test.describe.configure( { mode: 'serial' } );

	let theme = '';

	test.beforeAll( () => {
		theme = wpEval( 'echo get_stylesheet_directory();' );
		createPage( 'Usage Check Alpha', GONE );
		createPage( 'Usage Check Beta', GONE );
	} );

	test( 'export-usage prints template names and counts, with no titles', () => {
		const manifest = JSON.parse( wp( 'axle-page-template-usage', 'export-usage' ) );

		expect( manifest.version ).toBe( 1 );
		const row = manifest.templates.find( ( item ) => item.template === GONE );
		expect( row ).toMatchObject( { post_type: 'page', count: 2, saved: false } );
		expect( JSON.stringify( manifest ) ).not.toContain( 'Usage Check Alpha' );
	} );

	test( 'check-folder exits 1 while a template pages use is not in the theme folder', () => {
		const result = run( 'check-folder', theme, '--format=json' );

		expect( result.code ).toBe( 1 );
		expect( JSON.parse( result.out ).find( ( item ) => item.template === GONE ).count ).toBe( 2 );
	} );

	test( 'a template that is meant to go can be left out', () => {
		const result = run( 'check-folder', theme, `--ignore=${ GONE }`, '--format=json' );

		expect( JSON.parse( result.out ).some( ( item ) => item.template === GONE ) ).toBe( false );
	} );

	test( 'check-folder exits 0 once the pages moved', () => {
		wp( 'axle-page-template-usage', 'reassign', GONE, 'default', '--post_type=page' );
		wp( 'axle-page-template-usage', 'reassign', 'missing', 'default', '--post_type=page' );

		const result = run( 'check-folder', theme, '--post_type=page', '--format=json' );

		expect( JSON.parse( result.out ).some( ( item ) => item.template === GONE ) ).toBe( false );
	} );
} );
