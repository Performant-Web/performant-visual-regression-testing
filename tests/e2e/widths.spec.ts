import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Locator, Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC F8 main flow: the tablet box, a Before with three widths, a check with tablet unticked, ticking it again.
const NS = '\\Performant\\VisualRegression';
const PATH = '/lab-tablet/';

/** Per `before` row of the page: "width docW hasNav hasMenu" lines. */
function beforeParts(): string[] {
	const out = wpCli(
		`eval 'global $wpdb; foreach ( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"before\\" ORDER BY id" ) as $r ) { $d = (string) $r->data; echo "ROW " . $r->width . " " . (int) json_decode( $d, true )["docW"] . " " . ( false !== strpos( $d, "nav.bar" ) ? "nav" : "-" ) . " " . ( false !== strpos( $d, "button.menu-toggle" ) ? "menu" : "-" ) . "\\n"; }'`
	);
	return out
		.split( '\n' )
		.filter( ( line ) => line.startsWith( 'ROW ' ) )
		.map( ( line ) => line.slice( 4 ).trim() );
}

function tabletHash(): string {
	return wpCli( `eval 'global $wpdb; echo md5( wp_json_encode( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE width = \\"tablet\\" ORDER BY id" ) ) );'` ).trim();
}

test.describe( 'A tablet width', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "${ PATH }" ) );'` );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		lab( 'off' );
	} );

	test( 'is off until ticked, then captured, then hidden without losing anything', async ( { page } ) => {
		test.setTimeout( 240_000 );
		await page.goto( OUR_SCREEN as string );
		const tablet = page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } );
		await expect( tablet ).not.toBeChecked();
		await tablet.check();
		await expect( tablet ).toBeChecked();
		await page.reload();
		await expect( page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ) ).toBeChecked();

		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 90_000 } );
		expect( beforeParts().sort() ).toEqual( [ 'desktop 1280 nav -', 'phone 390 - menu', 'tablet 768 - menu' ].sort() );
		// The Results table appears only once a check exists, and the tablet row only while tablet is on. So take one
		// check with tablet on and keep the tablet row's text: that is what the screen shows for it after the first check.
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		const shownAfterFirstCheck = ( await tabletRow( page ).textContent() ) ?? '';
		expect( shownAfterFirstCheck ).not.toBe( '' );
		const before = tabletHash();
		await page.goto( OUR_SCREEN as string );

		// The box is saved by an async POST /settings. Wait for that answer before the next step reads the saved setting.
		await saveBox( page, () => page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ).uncheck() );
		await expect( page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ) ).not.toBeChecked();
		await page.reload();
		await expect( page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ) ).not.toBeChecked();

		const frames: string[] = [];
		page.on( 'request', ( r ) => {
			if ( r.resourceType() === 'document' && r.url().includes( PATH ) && r.url().includes( 'perfvrt_capture' ) ) {
				frames.push( r.url() );
			}
		} );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
		expect( frames ).toHaveLength( 2 );
		expect( tabletHash() ).toBe( before );
		await saveBox( page, () => page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ).check() );
		await page.goto( OUR_SCREEN as string );
		await expect( page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ) ).toBeChecked();
		expect( tabletHash() ).toBe( before );

		// SPEC F8 criterion 3: the tablet rows come back on screen with their earlier results.
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await expect( tabletRow( page ) ).toHaveCount( 1 );
		await expect( tabletRow( page ) ).toContainText( shownAfterFirstCheck );
	} );
} );

/** Click a box and wait until the settings save it triggers has answered 200. */
async function saveBox( page: Page, change: () => Promise< void > ): Promise< void > {
	// Only the POST that saves the box: a GET on the same route must not resolve the wait early.
	const saved = page.waitForResponse( ( r ) => r.url().includes( 'performant-vrt/v1/settings' ) && r.request().method() === 'POST' && r.status() === 200 );
	await change();
	await saved;
}

/** The Results row for the tablet width of the watched lab page. */
function tabletRow( page: Page ): Locator {
	return page
		.locator( '.perfvrt-results tbody tr', { hasText: PATH } )
		.filter( { has: page.locator( 'td', { hasText: /^Tablet$/ } ) } );
}

// SPEC F9 main flow: one page on Phone only through the Pages tab, the other on the site's widths.
function pageBefore( path: string, width: string ): string {
	return wpCli( `eval 'global $wpdb; foreach ( ${ NS }\\Pages::all() as $p ) { if ( wp_parse_url( $p["url"], PHP_URL_PATH ) === "${ path }" ) { echo "ROW " . md5( wp_json_encode( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"before\\" AND width = %s AND page_id = %d", "${ width }", $p["id"] ) ) ) ); } }'` )
		.split( '\n' )
		.find( ( line ) => line.startsWith( 'ROW ' ) ) as string;
}

test.describe( 'Widths for one page', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/lab-stable/" ) ); ${ NS }\\Pages::add( home_url( "/lab-shaky/" ) );'` );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		lab( 'off' );
	} );

	test( 'a page on Phone only is captured once, and goes back to the site\'s widths', async ( { page } ) => {
		await page.goto( OUR_SCREEN as string );
		const stable = page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-stable' } );
		const shaky = page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-shaky' } );
		await expect( stable.getByText( 'Widths: Same as the site' ) ).toBeVisible();
		await stable.getByRole( 'button', { name: 'Change' } ).click();
		await expect( stable.getByRole( 'button', { name: 'Change' } ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( stable.getByLabel( 'Tablet, 768 pixels' ) ).toBeVisible();
		await stable.getByLabel( 'Desktop, 1280 pixels' ).uncheck();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-stable' } ).getByText( 'Widths: Phone' ) ).toBeVisible();
		await expect( shaky.getByText( 'Widths: Same as the site' ) ).toBeVisible();

		const requests: Array< { type: string; url: string } > = [];
		page.on( 'request', ( r ) => requests.push( { type: r.resourceType(), url: r.url() } ) );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( shaky.getByText( /Before taken/ ) ).toBeVisible( { timeout: 90_000 } );
		const labRequests = requests.filter( ( r ) => /\/lab-(stable|shaky)\//.test( r.url ) );
		expect( labRequests.filter( ( r ) => r.type === 'fetch' ) ).toHaveLength( 2 );
		const frames = labRequests.filter( ( r ) => r.type === 'document' && r.url.includes( 'perfvrt_capture' ) );
		expect( frames.filter( ( r ) => r.url.includes( '/lab-stable/' ) ) ).toHaveLength( 2 );
		expect( frames.filter( ( r ) => r.url.includes( '/lab-shaky/' ) ) ).toHaveLength( 4 );
		await expect( stable.getByText( /\(Phone\)/ ) ).toBeVisible();

		const phone = pageBefore( '/lab-stable/', 'phone' );
		await stable.getByRole( 'button', { name: 'Change' } ).click();
		await stable.getByRole( 'button', { name: "Use the site's widths" } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-stable' } ).getByText( 'Widths: Same as the site' ) ).toBeVisible();
		expect( pageBefore( '/lab-stable/', 'desktop' ) ).toBe( 'ROW d751713988987e9331980363e24189ce' ); // No desktop Before row: its state is no_before.
		expect( pageBefore( '/lab-stable/', 'phone' ) ).toBe( phone );
	} );
} );
