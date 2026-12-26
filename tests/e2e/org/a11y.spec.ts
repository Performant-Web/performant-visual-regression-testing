import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from '../utils/debug-log';
import { lab, setBreak } from '../utils/lab';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC §12 F6): axe-core on each state of our screen,
// failing on any violation of impact serious or critical. Moderate and minor ones are attached to
// the test's report, not failed on. Copied from the pilot (performant-activity-log's tests/e2e/org/).
//
// axe-core is injected from node_modules (the dev image's copy, which CI's dev-check uses too),
// not through @axe-core/playwright: the image doesn't have that wrapper, and calling axe.run()
// ourselves is all the wrapper would do here.
//
// Only our part of the page is checked: #wpbody-content, without WordPress core's chrome around it
// (admin bar, admin menu, footer), which isn't ours to fix. Nothing inside #wpbody-content is
// excluded today; a core violation there would be excluded here by selector, with its core ticket.
// Frames are not entered: the only one is the run panel's capture frame, which shows the owner's
// own page, not our markup.
const SLUG = 'performant-visual-regression-testing';
const SCREEN = OUR_SCREEN as string;
const NS = '\\Performant\\VisualRegression';
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const WRAPPER = [ '#wpbody-content' ];
const LAB_SET = [ '/lab-stable/', '/lab-shaky/', '/lab-break/' ];

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( { include: selectors.map( ( s: string ) => [ s ] ) }, { runOnly: { type: 'tag', values: tags }, iframes: false } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] = WRAPPER ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

/** Watch exactly the lab set, with no Before. */
function watchLabSet(): void {
	const list = LAB_SET.map( ( path ) => `"${ path }"` ).join( ',' );
	wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'` );
}

/** The Before of the lab set with the switch at `none`, then a check with it at `gone`. */
async function checkLabSet( page: Page ): Promise< void > {
	watchLabSet();
	setBreak( 'none' );
	await page.goto( SCREEN );
	await page.getByRole( 'button', { name: 'Take the Before' } ).click();
	await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( LAB_SET.length, { timeout: 120_000 } );
	setBreak( 'gone' );
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 120_000 } );
}

test.describe( 'Org pain suite: accessibility', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
	} );

	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		lab( 'off' );
	} );

	test( 'the Pages tab on a fresh install', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( `plugin uninstall ${ SLUG } --skip-delete` ), 'uninstall removes our data' ).toContain( 'Success' );
		await setPluginStatus( requestUtils, 'active' );
		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Visual Regression Testing' } ) ).toBeVisible();
		await expectAccessible( page, 'pages-fresh' );
	} );

	test( 'the Pages tab with tablet, a page\'s width control and the suggestions open', async ( { page } ) => {
		watchLabSet();
		await page.goto( SCREEN );
		const tablet = page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } );
		await tablet.check();
		await expect( tablet ).toBeChecked();
		const row = page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-stable' } );
		// Ticking tablet redraws the table; a click that lands before the redraw is lost, so click until it opens.
		await expect( async () => {
			await row.getByRole( 'button', { name: 'Change' } ).click();
			await expect( row.getByRole( 'button', { name: 'Change' } ) ).toHaveAttribute( 'aria-expanded', 'true', { timeout: 2000 } );
		} ).toPass( { timeout: 15_000 } );
		await expect( row.getByLabel( 'Tablet, 768 pixels' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Suggest pages' } ).click();
		await expect( page.locator( '#perfvrt-suggestions li' ).first() ).toBeVisible();
		await expectAccessible( page, 'pages-v02' );
	} );

	test( 'the Results tab and the view of /lab-break/ after a check of the lab set', async ( { page } ) => {
		await checkLabSet( page );

		await page.goto( `${ SCREEN }&tab=results` );
		await expect( page.locator( '.perfvrt-results tbody tr', { hasText: 'lab-break' } ).first() ).toContainText( 'Changed' );
		await expectAccessible( page, 'results' );

		await page.locator( 'tr', { hasText: 'lab-break' } ).first().getByRole( 'link', { name: 'View' } ).click();
		await expect( page.locator( '.perfvrt-diff li' ) ).toHaveCount( 1 );
		await expect( page.locator( '.perfvrt-maps' ) ).toHaveAttribute( 'data-perfvrt-drawn', /./ );
		await expectAccessible( page, 'view-lab-break-desktop' );
	} );

	test( 'the Checking… panel during a run', async ( { page } ) => {
		watchLabSet();
		setBreak( 'none' );
		// The first capture frame is held until axe has run, so the panel is scanned mid-run, not after it.
		let release: () => void = () => {};
		const held = new Promise< void >( ( resolve ) => ( release = resolve ) );
		await page.route( /perfvrt_capture/, async ( route ) => {
			await held;
			// The runner may have given up on the held frame and removed it by now; that is not what this test checks.
			await route.continue().catch( () => {} );
		} );
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		try {
			await expectAccessible( page, 'run-panel' );
		} finally {
			release();
			await page.unroute( /perfvrt_capture/ );
		}
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 120_000 } );
	} );
} );
