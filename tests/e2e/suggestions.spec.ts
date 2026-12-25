import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';
import { lab, requestLog } from './utils/lab';

const NS = '\\Performant\\VisualRegression';
const TITLES = [ 'Sugg Public Page', 'Sugg Public Post', 'Sugg Draft', 'Sugg Secret', 'Sugg Private' ];

// F10's main flow: the Pages tab lists addresses from the site's own content, and Add watches one.
test.describe( 'Suggested pages', () => {
	test.beforeAll( () => {
		lab( 'on' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "/" ) );'` );
		wpCli(
			`eval 'wp_insert_post( array( "post_title" => "${ TITLES[ 0 ] }", "post_type" => "page", "post_status" => "publish" ) ); wp_insert_post( array( "post_title" => "${ TITLES[ 1 ] }", "post_status" => "publish" ) ); wp_insert_post( array( "post_title" => "${ TITLES[ 2 ] }", "post_status" => "draft" ) ); wp_insert_post( array( "post_title" => "${ TITLES[ 3 ] }", "post_type" => "page", "post_status" => "publish", "post_password" => "x" ) ); wp_insert_post( array( "post_title" => "${ TITLES[ 4 ] }", "post_status" => "private" ) );'`
		);
	} );

	test.afterAll( () => {
		wpCli( `eval 'foreach ( get_posts( array( "post_type" => "any", "post_status" => "any", "numberposts" => -1, "s" => "Sugg " ) ) as $p ) { wp_delete_post( $p->ID, true ); }'` );
		lab( 'off' );
	} );

	test( 'lists public pages, adds one, and stops at the cap', async ( { page } ) => {
		const log = requestLog( page );
		await page.goto( `${ OUR_SCREEN as string }&tab=pages` );
		const list = page.locator( '#perfvrt-suggestions' );
		await expect( list.locator( 'li' ) ).toHaveCount( 0 );

		await page.getByRole( 'button', { name: 'Suggest pages' } ).click();
		await expect( list ).toContainText( TITLES[ 0 ] );
		await expect( list ).toContainText( TITLES[ 1 ] );
		for ( const hidden of TITLES.slice( 2 ) ) {
			await expect( list ).not.toContainText( hidden );
		}

		const first = list.locator( 'li' ).first();
		const address = ( await first.locator( 'code' ).textContent() ) as string;
		await first.getByRole( 'button', { name: 'Add' } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: address } ) ).toBeVisible();
		await expect( list.locator( 'li', { hasText: address } ) ).toHaveCount( 0 );
		expect( log.filter( ( line ) => line.includes( address ) && ! line.startsWith( 'POST' ) && ! line.includes( 'wp-json' ) && ! line.includes( 'rest_route' ) && ! line.includes( 'tab=pages' ) ) ).toEqual( [] );

		// The cap: fill the list to the limit; every Add is then disabled.
		wpCli( `eval 'for ( $i = 0; $i < 20 && count( ${ NS }\\Pages::all() ) < ${ NS }\\Pages::max_pages(); $i++ ) { ${ NS }\\Pages::add( home_url( "/cap-" . $i . "/" ) ); }'` );
		await page.goto( `${ OUR_SCREEN as string }&tab=pages` );
		await page.getByRole( 'button', { name: 'Suggest pages' } ).click();
		await expect( list.locator( '#perfvrt-suggest-status' ) ).toContainText( 'pages is the limit. Remove one first.' );
		const adds = list.getByRole( 'button', { name: 'Add' } );
		for ( const add of await adds.all() ) {
			await expect( add ).toBeDisabled();
		}
	} );
} );
