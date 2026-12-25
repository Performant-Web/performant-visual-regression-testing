import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';
import { lab, requestLog } from './utils/lab';

const NS = '\\Performant\\VisualRegression';
const TITLES = [ 'Lab Menu Page', 'Lab Page', 'Lab Post' ];
const HIDDEN = [ 'Lab Draft', 'Lab Secret', 'Lab Private' ];

// F10's main flow: the Pages tab lists addresses from the site's own content, and Add watches one.
test.describe( 'Suggested pages', () => {
	test.beforeAll( () => {
		lab( 'on' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/" ) );'` );
		wpCli( `eval 'perfvrt_lab_content_add();'` );
	} );

	test.afterAll( () => {
		wpCli( `eval 'perfvrt_lab_content_remove();'` );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/" ) );'` );
		lab( 'off' );
	} );

	test( 'lists public pages, adds one, and stops at the cap', async ( { page } ) => {
		const listed: string[] = [];
		const log = requestLog( page );
		await page.goto( `${ OUR_SCREEN as string }&tab=pages` );
		const list = page.locator( '#perfvrt-suggestions' );
		await expect( list.locator( 'li' ) ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Suggest pages' } ).click();
		await expect( list ).toContainText( TITLES[ 0 ] );
		await expect( list ).toContainText( TITLES[ 1 ] );
		await expect( list ).toContainText( TITLES[ 2 ] );
		for ( const hidden of HIDDEN ) {
			await expect( list ).not.toContainText( hidden );
		}

		for ( const code of await list.locator( 'li code' ).all() ) {
			listed.push( ( await code.textContent() ) as string );
		}
		const first = list.locator( 'li' ).first();
		const address = ( await first.locator( 'code' ).textContent() ) as string;
		await first.getByRole( 'button', { name: 'Add' } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: address } ) ).toBeVisible();
		await expect( list.locator( 'li', { hasText: address } ) ).toHaveCount( 0 );
		const urls = log.map( ( line ) => line.slice( line.indexOf( ' ' ) + 1 ).split( '#' )[ 0 ] );
		expect( listed.length ).toBeGreaterThan( 0 );
		for ( const item of listed ) {
			expect( urls ).not.toContain( item );
		}

		// The cap: fill the list to the limit; every Add is then disabled.
		wpCli( `eval 'for ( $i = 0; $i < 20 && count( ${ NS }\\Pages::all() ) < ${ NS }\\Pages::max_pages(); $i++ ) { ${ NS }\\Pages::add( home_url( "/cap-" . $i . "/" ) ); }'` );
		await page.goto( `${ OUR_SCREEN as string }&tab=pages` );
		await page.getByRole( 'button', { name: 'Suggest pages' } ).click();
		await expect( list.locator( '#perfvrt-suggest-status' ) ).toContainText( 'pages is the limit. Remove one first.' );
		const adds = list.getByRole( 'button', { name: 'Add' } );
		await expect( adds ).not.toHaveCount( 0 );
		for ( const add of await adds.all() ) {
			await expect( add ).toBeDisabled();
		}
	} );
} );
