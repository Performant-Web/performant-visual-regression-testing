import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Locator } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC F6's first criterion: the layout map of /lab-break/ with its one part gone, drawn by map.js.
const NS = '\\Performant\\VisualRegression';

// Pixels of the chosen-part outline (#2271b1, drawn 2px wide by map.js); the fills and grey are not this colour.
async function outlinePixels( canvas: Locator ): Promise<number> {
	return canvas.evaluate( ( el: HTMLCanvasElement ) => {
		const data = el.getContext( '2d' )!.getImageData( 0, 0, el.width, el.height ).data;
		let count = 0;
		for ( let i = 0; i < data.length; i += 4 ) {
			if ( data[ i + 3 ] === 255 && Math.abs( data[ i ] - 34 ) < 20 && Math.abs( data[ i + 1 ] - 113 ) < 20 && Math.abs( data[ i + 2 ] - 177 ) < 20 ) {
				count++;
			}
		}
		return count;
	} );
}

test.describe( 'Result view', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		lab( 'off' );
	} );

	test( 'draws Before and Now, and the removed part only on Before', async ( { page } ) => {
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/lab-break/" ) );'` );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 60_000 } );
		setBreak( 'gone' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 60_000 } );

		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.locator( 'tr', { hasText: 'lab-break' } ).first().getByRole( 'link', { name: 'View' } ).click();
		await expect( page.locator( '.perfvrt-diff li' ) ).toHaveCount( 1 );
		const maps = page.locator( '.perfvrt-maps' );
		await expect( maps ).toHaveAttribute( 'data-perfvrt-drawn', /./ );

		// #133: at a phone width the drawings scroll inside their own boxes, so the page never scrolls sideways.
		await page.setViewportSize( { width: 390, height: 844 } );
		expect( await page.evaluate( () => document.documentElement.scrollWidth ) ).toBeLessThanOrEqual( await page.evaluate( () => window.innerWidth ) );
		const drawnAtPhone = await maps.getAttribute( 'data-perfvrt-drawn' );

		for ( const side of [ 'before', 'now' ] ) {
			const canvas = page.locator( `canvas[data-perfvrt-map="${ side }"]` );
			const size = await canvas.boundingBox();
			expect( size?.width ).toBeGreaterThan( 0 );
			expect( size?.height ).toBeGreaterThan( 0 );
			const drawn = await canvas.evaluate( ( el: HTMLCanvasElement ) => el.getContext( '2d' )!.getImageData( 0, 0, el.width, el.height ).data.some( ( v ) => v !== 0 ) );
			expect( drawn, `${ side } canvas has pixels` ).toBe( true );
		}
		const numbered = JSON.parse( ( await maps.getAttribute( 'data-perfvrt-drawn' ) ) as string );
		expect( Object.keys( numbered.before ) ).toEqual( [ '1' ] );
		expect( Object.keys( numbered.now ) ).toEqual( [] );

		// Choosing an entry must scroll the map into view and outline the part in #2271b1 (SPEC F6).
		const before = page.locator( 'canvas[data-perfvrt-map="before"]' );
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		expect( await page.evaluate( () => window.scrollY ) ).toBe( 0 );
		expect( await outlinePixels( before ) ).toBe( 0 );
		await page.getByRole( 'button', { name: 'Show on the map' } ).click();
		await expect.poll( () => page.evaluate( () => window.scrollY ) ).toBeGreaterThan( 0 );
		await expect( before ).toBeInViewport();
		await expect.poll( () => outlinePixels( before ) ).toBeGreaterThan( 0 );
		expect( await maps.getAttribute( 'data-perfvrt-drawn' ) ).toBe( drawnAtPhone );

		// #131: at a phone width the Results and Pages tables scroll inside their own boxes, so the page never scrolls sideways.
		for ( const tab of [ 'results', 'pages' ] ) {
			await page.goto( `${ OUR_SCREEN as string }&tab=${ tab }` );
			await expect( page.locator( '.perfvrt-screen table.widefat' ) ).toBeVisible();
			expect( await page.evaluate( () => document.documentElement.scrollWidth ), `${ tab } tab fits` ).toBeLessThanOrEqual( 390 );
		}
	} );
	// SPEC F6: the list and the map number the same parts. With the shift switch the list has three entries; the added part is entry 1 and number 1 on Now.
	test( 'numbers the added part on Now the same as its list entry', async ( { page } ) => {
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/lab-break/" ) );'` );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 60_000 } );
		setBreak( 'shift' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 60_000 } );

		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.locator( 'tr', { hasText: 'lab-break' } ).first().getByRole( 'link', { name: 'View' } ).click();
		await expect( page.locator( '.perfvrt-diff li' ) ).toHaveCount( 3 );
		await expect( page.locator( '.perfvrt-diff li' ).first() ).toContainText( 'New:' );
		const maps = page.locator( '.perfvrt-maps' );
		await expect( maps ).toHaveAttribute( 'data-perfvrt-drawn', /./ );
		const numbered = JSON.parse( ( await maps.getAttribute( 'data-perfvrt-drawn' ) ) as string );
		expect( Object.keys( numbered.now ) ).toEqual( [ '1' ] );
		expect( Object.keys( numbered.before ) ).toEqual( [] );
	} );
	// SPEC F6's second and third criteria: Ignore this part and Stop ignoring compare the stored captures again.
	test( 'ignores a part and stops ignoring it without a new capture', async ( { page } ) => {
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/lab-break/" ) );'` );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 60_000 } );
		setBreak( 'gone' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 60_000 } );

		const frames: string[] = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'perfvrt_capture' ) ) {
				frames.push( request.url() );
			}
		} );
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.locator( 'tr', { hasText: 'lab-break' } ).first().getByRole( 'link', { name: 'View' } ).click();
		await page.getByRole( 'button', { name: 'Ignore this part' } ).click();
		await expect( page.getByRole( 'button', { name: 'Ignore this part' } ) ).toHaveCount( 0 );
		await expect( page.getByText( 'Same', { exact: true } ).first() ).toBeVisible();

		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await expect( page.locator( '.perfvrt-results tbody tr' ) ).toHaveCount( 2 );
		for ( const row of await page.locator( '.perfvrt-results tbody tr' ).all() ) {
			await expect( row ).toContainText( 'Same' );
		}

		await page.goto( `${ OUR_SCREEN as string }&tab=pages` );
		await expect( page.locator( '.perfvrt-ignored' ) ).toContainText( 'a.cta "Buy now"' );
		await page.getByRole( 'button', { name: 'Stop ignoring' } ).click();
		await expect( page.getByRole( 'button', { name: 'Stop ignoring' } ) ).toHaveCount( 0 );
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		for ( const row of await page.locator( '.perfvrt-results tbody tr' ).all() ) {
			await expect( row ).toContainText( 'Changed' );
		}
		expect( frames ).toEqual( [] );
	} );
	// SPEC F6's fourth criterion: Accept as the new Before replaces the Before without a capture.
	test( 'accepts the check as the new Before without a new capture', async ( { page } ) => {
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/lab-break/" ) );'` );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 60_000 } );
		setBreak( 'gone' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 60_000 } );

		const frames: string[] = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'perfvrt_capture' ) ) {
				frames.push( request.url() );
			}
		} );
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.locator( 'tr', { hasText: 'lab-break' } ).first().getByRole( 'link', { name: 'View' } ).click();
		await page.getByRole( 'button', { name: 'Accept as the new Before' } ).click();
		await expect( page.getByText( 'Same', { exact: true } ).first() ).toBeVisible();
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		for ( const row of await page.locator( '.perfvrt-results tbody tr' ).all() ) {
			await expect( row ).toContainText( 'Same' );
		}
		expect( frames ).toEqual( [] );

		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 60_000 } );
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		for ( const row of await page.locator( '.perfvrt-results tbody tr' ).all() ) {
			await expect( row ).toContainText( 'Same' );
		}

		setBreak( 'none' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 60_000 } );
		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.locator( 'tr', { hasText: 'lab-break' } ).first().getByRole( 'link', { name: 'View' } ).click();
		await expect( page.locator( '.perfvrt-diff li' ) ).toHaveCount( 1 );
		await expect( page.locator( '.perfvrt-diff li' ) ).toContainText( 'New:' );
	} );
} );
