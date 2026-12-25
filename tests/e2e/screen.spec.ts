import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC F7 and §12 (row F7): the screen in a real browser. Its fresh state, its text with JavaScript
// off, and the grey and amber header lines. The other status-header lines are StatusTest's (PHPUnit).
const NS = '\\Performant\\VisualRegression';
const LAYOUT =
	'This is a layout check. It compares where each part of a page sits, its size, colours and fonts, and what failed to load. It does not compare the content of images, video, maps or drawings.';
const NO_BEFORE = 'No Before yet. Take one while the site looks right, then check after your next update.';
const NO_JS = 'Checks and the buttons on this screen need JavaScript. You can still read the last results.';

/** The lab's reset: exactly these pages are watched, nothing is stored for them, no run is active. */
function reset( paths: string[] ): void {
	const list = paths.map( ( path ) => `"${ path }"` ).join( ',' );
	wpCli(
		`eval 'global $wpdb; delete_option( "perfvrt_run" ); foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } $wpdb->query( "DELETE FROM " . ${ NS }\\Lifecycle::table() ); foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'`
	);
}

test.describe( 'The screen (F7)', () => {
	test.beforeEach( () => {
		lab( 'on' );
		reset( [ '/' ] );
	} );
	test.afterEach( () => {
		reset( [ '/' ] );
		lab( 'off' );
	} );

	test( 'fresh state: the layout sentence, the grey header, one page, Check now disabled', async ( { page } ) => {
		const response = await page.goto( OUR_SCREEN as string );
		expect( response?.status() ).toBe( 200 );
		const screen = page.locator( '.perfvrt-screen' );
		await expect( screen.getByText( LAYOUT, { exact: true } ) ).toBeVisible();
		const header = page.locator( '.perfvrt-status' );
		await expect( header ).toHaveAttribute( 'data-perfvrt-status', 'grey' );
		await expect( header ).toHaveText( NO_BEFORE );
		await expect( page.locator( '.perfvrt-pages tbody tr' ) ).toHaveCount( 1 );
		await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeDisabled();
		await expect( page.getByText( 'Take the Before first.' ) ).toBeVisible();
		const updates = page.getByRole( 'link', { name: 'Go to Updates' } );
		await expect( updates ).toBeVisible();
		expect( await updates.getAttribute( 'href' ) ).toMatch( /\/wp-admin\/update-core\.php$/ );
	} );

	test( 'during a Before run at 1280 × 900, Cancel is in the window without scrolling', async ( { page } ) => {
		reset( [ '/lab-break/' ] );
		setBreak( 'none' );
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		// The 800 px frame is what pushed Cancel down, so wait until it is in the panel.
		await expect( page.locator( '.perfvrt-panel iframe' ) ).toBeAttached( { timeout: 90_000 } );
		// ratio 1: the whole button is in the window, not just its top edge.
		await expect( page.getByRole( 'button', { name: 'Cancel', exact: true } ) ).toBeInViewport( { ratio: 1 } );
		expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );
	} );

	test( 'with JavaScript off: says what needs it, and still shows the header', async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: false, storageState: process.env.STORAGE_STATE_PATH } );
		try {
			const page = await context.newPage();
			await page.goto( OUR_SCREEN as string );
			await expect( page.getByText( NO_JS, { exact: true } ) ).toBeVisible();
			await expect( page.locator( '.perfvrt-status' ) ).toHaveText( NO_BEFORE );
		} finally {
			await context.close();
		}
	} );

	test( 'after a Before and a check with the switch at gone, the header is amber', async ( { page } ) => {
		reset( [ '/lab-break/' ] );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 1, { timeout: 90_000 } );

		setBreak( 'gone' );
		await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );

		await page.goto( OUR_SCREEN as string );
		const header = page.locator( '.perfvrt-status' );
		await expect( header ).toHaveAttribute( 'data-perfvrt-status', 'amber' );
		await expect( header ).toHaveText( '1 of 1 pages changed since the Before. Review them below.' );
	} );
} );
