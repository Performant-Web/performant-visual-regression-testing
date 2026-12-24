import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, runDueCron, wpCli } from '../utils/debug-log';
import { lab } from '../utils/lab';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §6 Must never 1 and §7 "Email or other alerts"): with
// the plugin active, the main flow, a Before and a Check of the visual lab's pages, and the due cron
// events make no wp_mail() call. SPEC names no mail, so the allowed list is empty. The test-only
// mu-plugin tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() on pre_wp_mail, so
// nothing is sent, and notes each call with its call stack. The whole log must stay empty, so a
// mail that core sends because of us is caught too.
const OURS = 'plugins/performant-visual-regression-testing/';
const LAB_PAGES = [ '/lab-stable/', '/lab-shaky/' ];
const NS = '\\Performant\\VisualRegression';

/** How many Check runs are stored; a new Check adds rows. */
function checkCount(): number {
	return Number( wpCli( `eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"check\\"" );'` ).trim() );
}

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		mailLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		lab( 'off' );
		mailLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activation, the main flow, a Before, a Check and cron send no email', async ( { browser, page, admin, editor, requestUtils } ) => {
		// Positive control (QUALITY §8.1): one mail sent from the test itself must reach the logger, so the
		// checks below can't pass on a broken logger. The log is emptied by the next mailCalls() call.
		wpCli( `eval 'wp_mail( "a@example.com", "probe", "probe" );'` );
		expect( mailCalls().map( ( call ) => call.subject ), 'the probe mail is logged' ).toContain( 'probe' );

		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		lab( 'on' );
		const list = LAB_PAGES.map( ( path ) => `"${ path }"` ).join( ',' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'` );

		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( LAB_PAGES.length, { timeout: 120_000 } );

		const checksBefore = checkCount();
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect.poll( checkCount, { timeout: 120_000 } ).toBeGreaterThan( checksBefore );

		runDueCron();

		const calls = mailCalls();
		console.table( calls.map( ( call ) => ( { subject: call.subject, recipients: call.recipients } ) ) );
		const ours = calls.filter( ( call ) => call.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'wp_mail() calls made from our files (SPEC §6 Must never 1, §7)' ).toEqual( [] );
		expect( calls, 'wp_mail() calls during flows where core sends none either' ).toEqual( [] );
	} );
} );
