const { test, expect, wp, wpEval } = require( './utils' );

// The theme the suite runs with offers "page-no-title", a block template that hides the page title.
const NO_TITLE = 'page-no-title';

const metaOf = ( id ) => wpEval( `echo get_post_meta( ${ id }, '_wp_page_template', true );` );
const history = ( ...args ) => JSON.parse( wp( 'axle-page-template-usage', 'history', '--format=json', ...args ) );

/**
 * A page with two revisions: the first has the content "Version one" and the first template, the second
 * "Version two" and the second template.
 *
 * @param {string} first  Template the first revision has.
 * @param {string} second Template the page has now.
 * @return {{ id: number, revisions: number[] }} Page and its revisions, oldest first.
 */
const pageWithRevisions = ( first, second ) =>
	JSON.parse(
		wpEval( `
			$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Revision template page', 'post_content' => 'Version zero' ) );
			update_post_meta( $id, '_wp_page_template', '${ first }' );
			wp_update_post( array( 'ID' => $id, 'post_content' => 'Version one' ) );
			update_post_meta( $id, '_wp_page_template', '${ second }' );
			wp_update_post( array( 'ID' => $id, 'post_content' => 'Version two' ) );
			$revisions = array_reverse( array_map( static function ( $r ) { return $r->ID; }, wp_get_post_revisions( $id, array( 'order' => 'DESC' ) ) ) );
			echo wp_json_encode( array( 'id' => $id, 'revisions' => array_values( $revisions ) ) );
		` )
	);

test.describe( 'Revisions keep the template', () => {
	test.describe.configure( { mode: 'serial' } );

	test( 'restoring a revision brings its template back, as one history entry that can be undone', () => {
		const page = pageWithRevisions( NO_TITLE, 'default' );
		const first = page.revisions[ 0 ];
		expect( metaOf( first ) ).toBe( NO_TITLE );
		expect( metaOf( page.id ) ).toBe( 'default' );

		wpEval( `wp_restore_post_revision( ${ first } ); echo 'ok';` );

		expect( wpEval( `echo get_post( ${ page.id } )->post_content;` ) ).toBe( 'Version one' );
		expect( metaOf( page.id ) ).toBe( NO_TITLE );

		const rows = history( `--post=${ page.id }`, '--source=revision' );
		expect( rows ).toHaveLength( 1 );
		expect( rows[ 0 ].from ).toMatch( /default|^$/i );
		expect( rows[ 0 ].to ).toBeTruthy();

		// The entry is a normal one: Undo puts the template back.
		wp( 'axle-page-template-usage', 'undo', String( rows[ 0 ].id ) );
		expect( [ 'default', '' ] ).toContain( metaOf( page.id ) );
	} );

	test( 'the compare screen has a Template row', () => {
		const page = pageWithRevisions( NO_TITLE, 'default' );
		const [ from, to ] = page.revisions;
		const names = JSON.parse(
			wpEval( `
				require_once ABSPATH . 'wp-admin/includes/revision.php';
				$rows = wp_get_revision_ui_diff( ${ page.id }, ${ from }, ${ to } );
				echo wp_json_encode( array_map( static function ( $row ) { return array( $row['id'], wp_strip_all_tags( $row['diff'] ) ); }, $rows ) );
			` )
		);
		const row = names.find( ( item ) => item[ 0 ] === '_wp_page_template' );
		expect( row ).toBeTruthy();
		expect( row[ 1 ] ).toContain( 'Default' );
	} );

	test( 'the template stays out of the REST revisions', async ( { rest } ) => {
		const page = pageWithRevisions( NO_TITLE, 'default' );
		const { status, body } = await rest( 'GET', `/wp/v2/pages/${ page.id }/revisions` );

		expect( status ).toBe( 200 );
		expect( JSON.stringify( body ) ).not.toContain( '_wp_page_template' );
	} );

	test( 'a revision saved before tracking leaves the template alone', () => {
		const page = pageWithRevisions( NO_TITLE, NO_TITLE );
		const first = page.revisions[ 0 ];
		// What a revision from before this feature looks like: no template, no marker.
		wpEval( `delete_metadata( 'post', ${ first }, '_wp_page_template' ); delete_metadata( 'post', ${ first }, '_axle_page_template_usage_tracked' ); echo 'ok';` );

		wpEval( `wp_restore_post_revision( ${ first } ); echo 'ok';` );

		expect( metaOf( page.id ) ).toBe( NO_TITLE );
	} );

	test( 'a revision saved before tracking adds no false Template row to the compare screen', () => {
		const page = pageWithRevisions( NO_TITLE, NO_TITLE );
		const [ from, to ] = page.revisions;
		wpEval( `delete_metadata( 'post', ${ from }, '_wp_page_template' ); delete_metadata( 'post', ${ from }, '_axle_page_template_usage_tracked' ); echo 'ok';` );
		wpEval( `delete_metadata( 'post', ${ to }, '_wp_page_template' ); delete_metadata( 'post', ${ to }, '_axle_page_template_usage_tracked' ); echo 'ok';` );

		const ids = JSON.parse(
			wpEval( `
				require_once ABSPATH . 'wp-admin/includes/revision.php';
				$rows = wp_get_revision_ui_diff( ${ page.id }, ${ from }, ${ page.id } );
				echo wp_json_encode( array_map( static function ( $row ) { return $row['id']; }, $rows ) );
			` )
		);
		expect( ids ).not.toContain( '_wp_page_template' );
	} );
} );
