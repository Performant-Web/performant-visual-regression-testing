import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3): in German, the admin, our screen and the front end
// log no "translation loading … triggered too early" notice for our domain: we translate nothing
// before `init`. WordPress loads a domain just in time only when a translation file exists, so the
// spec brings a test-only one (tests/e2e/fixtures/performant-visual-regression-testing-de_DE.l10n.php);
// our screen's heading in German shows it was used. Untranslatable strings are PHPCS's i18n sniffs' job.
const DOMAIN = 'performant-visual-regression-testing';
const PROBE = 'wp-content/plugins/performant-visual-regression-testing/tests/e2e/fixtures/textdomain-probe.php';
const PROBE_MU = 'wp-content/mu-plugins/perfvrt-textdomain-probe.php';

/** Lines of the debug log where WordPress says a translation of our domain loaded before `init`. */
function earlyLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
}

test.describe( 'Org pain suite: text domain', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		siteLanguage( 'de_DE' );
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ PROBE_MU }` );
		siteLanguage( 'en_US' );
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page } ) => {
		// Positive control (QUALITY §8.1): a must-use plugin that translates our domain before `init` must be logged,
		// so the check below can't pass on a broken detector. The probe is removed before the real check.
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ PROBE } ${ PROBE_MU }` );
		clearDebugLog();
		await page.goto( '/' );
		expect( earlyLines( readDebugLog() ), 'the probe translation call before init is logged' ).not.toEqual( [] );
		testsCli( `rm -f ${ PROBE_MU }` );

		clearDebugLog();

		await page.goto( '/wp-admin/index.php' );
		await page.goto( OUR_SCREEN as string );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Visuelle Regressionstests' } ), 'our strings are translated' ).toBeVisible();

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await ( await visitor.newPage() ).goto( '/' );
		await visitor.close();

		expect( earlyLines( readDebugLog() ), 'translations of ours loaded before init' ).toEqual( [] );
	} );
} );
