import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC F6's first criterion: the layout map of /lab-break/ with its one part gone, drawn by map.js.
const NS = '\\Performant\\VisualRegression';

test.describe( 'Result view', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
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

		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		await page.getByRole( 'button', { name: 'Show on the map' } ).click();
		await expect( page.locator( 'canvas[data-perfvrt-map="before"]' ) ).toBeInViewport();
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
