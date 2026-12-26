import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, outboundLogger, outboundRequests, runDueCron, wpCli } from './utils/debug-log';
import { lab, setLabPluginVersion } from './utils/lab';
import { OUR_SCREEN, PLUGIN, setPluginStatus } from './utils/main-flow';

// SPEC §6 "Must never 6" and §12: a fresh activation, then an update of the lab plugin, capture and
// schedule nothing. Nothing is captured until the owner presses a button on our screen (SPEC §10,
// "Background work: none"). The test starts from no data of ours: deactivate, uninstall (keeping the
// folder, as lifecycle.spec does), then activate from the Plugins screen as an owner would.
const SLUG = 'performant-visual-regression-testing';
const NS = '\\Performant\\VisualRegression';
const OURS = 'plugins/performant-visual-regression-testing/';

test.describe( 'Fresh install: nothing is captured or scheduled', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		// The lab plugin goes back to 1.0.0 and then the lab's own teardown removes it.
		setLabPluginVersion( '1.0.0' );
		wpCli( 'eval \'delete_option( "perfvrt_settings" );\'' );
		lab( 'off' );
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'activation and a plugin update capture and schedule nothing', async ( { admin, page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( `plugin uninstall ${ SLUG } --skip-delete` ), 'uninstall removes our data' ).toContain( 'Success' );
		clearDebugLog();
		outboundRequests();

		await admin.visitAdminPage( 'plugins.php' );
		const row = page.locator( `tr[data-plugin="${ PLUGIN }.php"]` );
		await expect( row ).toBeVisible();
		await row.getByRole( 'link', { name: /^Activate/ } ).click();
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }.php"].active` ) ).toBeVisible();

		// The lab plugin: installed at 1.0.0, then its Version header becomes 1.1.0 and WordPress reads it.
		setLabPluginVersion( '1.0.0' );
		setLabPluginVersion( '1.1.0' );
		wpCli( 'plugin list' );

		await page.goto( '/' );
		await admin.visitAdminPage( 'index.php' );
		runDueCron();

		// Self-checks: each "nothing happened" assertion first proves its detector works (QUALITY §8.1).
		const captureTable = wpCli( 'eval \'global $wpdb; echo $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->prefix . "perfvrt_captures" ) );\'' ).trim();
		expect( captureTable, 'the captures table exists, so the count below means something' ).toMatch( /perfvrt_captures$/ );
		const count = wpCli( 'eval \'global $wpdb; echo $wpdb->get_var( "SELECT COUNT(*) FROM " . $wpdb->prefix . "perfvrt_captures" );\'' ).trim();
		expect( count, 'the capture count is a number, not empty' ).toMatch( /^\d+$/ );
		expect( Number( count ), 'no capture is written' ).toBe( 0 );
		expect(
			wpCli( 'eval \'echo get_option( "perfvrt_run", "absent" ) === "absent" ? "absent" : "present";\'' ).trim(),
			'no active run is recorded'
		).toBe( 'absent' );

		const output = wpCli( 'cron event list --format=json' ).trim();
		expect( output, 'the cron listing is a JSON array, so the check below means something' ).toMatch( /^\[/ );
		const events: { hook: string }[] = JSON.parse( output );
		expect(
			events.map( ( event ) => event.hook ).filter( ( hook ) => hook.startsWith( 'perfvrt' ) ),
			'no scheduled event of ours (SPEC §10)'
		).toEqual( [] );

		// Read the real requests first: the self-check below drains the log too.
		const seen = outboundRequests();
		wpCli( 'eval \'wp_remote_get( "https://example.invalid/", array( "timeout" => 5 ) );\'' );
		expect(
			outboundRequests().some( ( request ) => request.url.includes( 'example.invalid' ) ),
			'the logger records a non-loopback request (self-check)'
		).toBe( true );

		const ours = seen.filter( ( request ) => ! request.loopback && request.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'outbound requests from our files (SPEC §6.1)' ).toEqual( [] );

		await page.goto( OUR_SCREEN );
		await expect( page.locator( '.perfvrt-status[data-perfvrt-status="grey"]' ) ).toContainText( 'No Before yet' );
		await expect( page.locator( 'table.perfvrt-pages tbody tr' ), 'one watched page' ).toHaveCount( 1 );
	} );

	test( 'v0.1 options in place: loading the plugin and ticking tablet capture and schedule nothing', async ( { admin, page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( `plugin uninstall ${ SLUG } --skip-delete` ), 'uninstall removes our data' ).toContain( 'Success' );
		await setPluginStatus( requestUtils, 'active' );
		// What v0.1 stored: settings with no `tablet`, and a watched page with no `widths`.
		wpCli( 'eval \'update_option( "perfvrt_settings", array( "widths" => array( "desktop", "phone" ) ), false );\'' );
		wpCli( `eval '${ NS }\\Pages::add( home_url( "/lab-stable/" ) );'` );
		const stored = wpCli( 'eval \'echo in_array( "tablet", get_option( "perfvrt_settings" )["widths"], true ) ? "has-tablet" : "no-tablet";\'' ).trim();
		expect( stored, 'the v0.1 options have no tablet (self-check)' ).toBe( 'no-tablet' );
		clearDebugLog();
		outboundRequests();

		await admin.visitAdminPage( 'index.php' );
		await page.goto( OUR_SCREEN );
		const tablet = page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } );
		await expect( tablet ).not.toBeChecked();
		await tablet.check();
		await expect( tablet ).toBeChecked();
		await page.reload();
		await expect( page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ), 'the choice was saved' ).toBeChecked();
		runDueCron();

		const count = wpCli( 'eval \'global $wpdb; echo $wpdb->get_var( "SELECT COUNT(*) FROM " . $wpdb->prefix . "perfvrt_captures" );\'' ).trim();
		expect( count, 'the capture count is a number' ).toMatch( /^\d+$/ );
		expect( Number( count ), 'no capture is written' ).toBe( 0 );
		expect( wpCli( 'eval \'echo get_option( "perfvrt_run", "absent" ) === "absent" ? "absent" : "present";\'' ).trim(), 'no run' ).toBe( 'absent' );

		const output = wpCli( 'cron event list --format=json' ).trim();
		expect( output, 'the cron listing is a JSON array' ).toMatch( /^\[/ );
		const events: { hook: string }[] = JSON.parse( output );
		expect( events.map( ( event ) => event.hook ).filter( ( hook ) => hook.startsWith( 'perfvrt' ) ), 'no scheduled event of ours' ).toEqual( [] );
		const ours = outboundRequests().filter( ( request ) => ! request.loopback && request.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'outbound requests from our files' ).toEqual( [] );
	} );
} );
