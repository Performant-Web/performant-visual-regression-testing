import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

const NS = '\\Performant\\VisualRegression';

// F1's main flow on the Pages tab.
test.describe( 'Pages tab', () => {
	// Earlier specs leave their lab pages watched (no-email, a11y): start from the home page alone, as a fresh install does.
	test.beforeAll( () => {
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/" ) );'` );
	} );

	test( 'adds, refuses and removes addresses', async ( { page } ) => {
		const consoleErrors: string[] = [];
		page.on( 'console', ( message ) => {
			if ( message.type() === 'error' ) {
				consoleErrors.push( message.text() );
			}
		} );
		page.on( 'dialog', ( dialog ) => dialog.accept() );

		// Ask for the tab: with a check on file the screen opens on Results (#120's no-email spec leaves one).
		await page.goto( `${ OUR_SCREEN as string }&tab=pages` );
		const home = ( await page.locator( '.perfvrt-pages tbody tr a' ).first().getAttribute( 'href' ) ) as string;
		await expect( page.locator( '.perfvrt-pages tbody tr' ) ).toHaveCount( 1 );

		const field = page.getByLabel( 'Page address' );
		await field.fill( '/about/' );
		await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: `${ home }about/` } ) ).toBeVisible();
		await expect( page.locator( '.perfvrt-pages tbody tr' ) ).toHaveCount( 2 );

		await page.getByLabel( 'Page address' ).fill( 'https://other.test/' );
		await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
		await expect( page.getByRole( 'alert' ).filter( { hasText: 'That address is not on this site.' } ) ).toBeVisible();
		await expect( page.locator( '.perfvrt-pages tbody tr' ) ).toHaveCount( 2 );

		await page.getByLabel( 'Page address' ).fill( `${ home }wp-admin/` );
		await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
		await expect( page.getByRole( 'alert' ).filter( { hasText: "Admin, login and API addresses can't be watched." } ) ).toBeVisible();

		await page.locator( '.perfvrt-pages tbody tr', { hasText: `${ home }about/` } ).getByRole( 'button', { name: 'Remove' } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr' ) ).toHaveCount( 1 );
		expect( consoleErrors.filter( ( text ) => ! /Failed to load resource/.test( text ) ) ).toEqual( [] );
	} );
} );
