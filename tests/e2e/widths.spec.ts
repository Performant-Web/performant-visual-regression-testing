import { test, expect } from '@wordpress/e2e-test-utils-playwright';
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
		await page.goto( OUR_SCREEN as string );
		const tablet = page.getByLabel( 'Tablet, 768 pixels' );
		await expect( tablet ).not.toBeChecked();
		await tablet.check();
		await expect( tablet ).toBeChecked();
		await page.reload();
		await expect( page.getByLabel( 'Tablet, 768 pixels' ) ).toBeChecked();

		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 90_000 } );
		expect( beforeParts().sort() ).toEqual( [ 'desktop 1280 nav -', 'phone 390 - menu', 'tablet 768 - menu' ].sort() );
		const before = tabletHash();

		await page.getByLabel( 'Tablet, 768 pixels' ).uncheck();
		await expect( page.getByLabel( 'Tablet, 768 pixels' ) ).not.toBeChecked();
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

		await page.getByLabel( 'Tablet, 768 pixels' ).check();
		await expect( page.getByLabel( 'Tablet, 768 pixels' ) ).toBeChecked();
		expect( tabletHash() ).toBe( before );
	} );
} );
