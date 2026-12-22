const { test, expect, wp, wpEval } = require( './utils' );

test.describe( 'Uninstall leaves no notice transients', () => {
	test( 'uninstall.php removes the flash transients', () => {
		wp( 'transient', 'set', 'axle_ptu_flash_99', '["success","Done"]', '600', '--format=json' );
		const rows = wpEval( `
			define( 'WP_UNINSTALL_PLUGIN', 'axle-page-template-usage/axle-page-template-usage.php' );
			global $wpdb;
			$count = static function () use ( $wpdb ) {
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%axle\\\\_ptu\\\\_flash%'" );
			};
			$before = $count();
			include WP_PLUGIN_DIR . '/axle-page-template-usage/uninstall.php';
			echo wp_json_encode( array( 'before' => $before, 'after' => $count() ) );
		` );

		expect( JSON.parse( rows ).after ).toBe( 0 );
		// The table comes back on the next request.
		wp( 'option', 'get', 'blogname' );
	} );
} );
