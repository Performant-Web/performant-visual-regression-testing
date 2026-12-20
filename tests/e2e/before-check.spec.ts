import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak, setTimeouts } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC F3 and F4 (one pass): "Take the Before" and a row's "Take Before", end to end in Chromium, against the visual lab.
const NS = '\\Performant\\VisualRegression';

/** Watch exactly these lab paths, with no Before. */
function watch( paths: string[] ): void {
	const list = paths.map( ( path ) => `"${ path }"` ).join( ',' );
	wpCli(
		`eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'`
	);
}

/** The `before` rows as "path width state status" lines; `path` limits them to one page. */
function beforeRows( path = '' ): string[] {
	const out = wpCli(
		`eval 'global $wpdb; $urls = array(); foreach ( ${ NS }\\Pages::all() as $p ) { $urls[ $p["id"] ] = wp_parse_url( $p["url"], PHP_URL_PATH ); } foreach ( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"before\\" ORDER BY id" ) as $r ) { echo ( $urls[ $r->page_id ] ?? "?" ) . " " . $r->width . " " . $r->state . " " . $r->http_status . "\\n"; }'`
	);
	return out
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '/' ) && line.startsWith( path ) )
		.map( ( line ) => line.trim() );
}

/** Everything stored for the kind `before`, as one hash (ids, times and capture data included). */
function beforeHash(): string {
	return wpCli( `eval 'global $wpdb; echo md5( wp_json_encode( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"before\\" ORDER BY id" ) ) );'` ).trim();
}

/** The `skip` lists of a page's `before` rows, as JSON strings. */
function skipLists( path: string ): string[] {
	const out = wpCli(
		`eval 'global $wpdb; foreach ( ${ NS }\\Pages::all() as $p ) { if ( wp_parse_url( $p["url"], PHP_URL_PATH ) === "${ path }" ) { foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT skip FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"before\\" AND page_id = %d ORDER BY id", $p["id"] ) ) as $s ) { echo "SKIP " . $s . "\\n"; } } }'`
	);
	return out
		.split( '\n' )
		.filter( ( line ) => line.startsWith( 'SKIP ' ) )
		.map( ( line ) => line.slice( 5 ).trim() );
}

/** The `check` rows as "path width result diff_count[ removed]" lines; `removed` when the one difference is a removed line. */
function checkRows(): string[] {
	const out = wpCli(
		`eval 'global $wpdb; $urls = array(); foreach ( ${ NS }\\Pages::all() as $p ) { $urls[ $p["id"] ] = wp_parse_url( $p["url"], PHP_URL_PATH ); } foreach ( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"check\\" ORDER BY id" ) as $r ) { echo ( $urls[ $r->page_id ] ?? "?" ) . " " . $r->width . " " . $r->result . " " . $r->diff_count . ( 1 === (int) $r->diff_count && false !== strpos( (string) $r->diff, "removed" ) ? " removed" : "" ) . "\\n"; }'`
	);
	return out
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '/' ) )
		.map( ( line ) => line.trim() );
}

function countKind( kind: string ): number {
	return Number( wpCli( `eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"${ kind }\\"" );'` ).trim() );
}

/** The newest stored `check` row's id (0 when none); a new check always stores rows with a larger id. */
function lastCheckId(): number {
	return Number( wpCli( `eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT MAX(id) FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"check\\"" );'` ).trim() );
}

type Logged = { type: string; url: string; hop: boolean };

/** Every request of the page; `hop` marks the redirect Chromium reports for a manual redirect (nothing is fetched for it). */
function log( page: Page ): Logged[] {
	const requests: Logged[] = [];
	page.on( 'request', ( request ) => requests.push( { type: request.resourceType(), url: request.url(), hop: request.redirectedFrom() !== null } ) );
	return requests;
}

test.describe( 'Before run', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
		lab( 'off' );
	} );

	test( 'takes the Before of two pages in both widths, two passes', async ( { page } ) => {
		watch( [ '/lab-stable/', '/lab-shaky/' ] );
		const requests = log( page );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-shaky' } ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 60_000 } );

		const lab_ = requests.filter( ( r ) => /\/lab-(stable|shaky)\//.test( r.url ) );
		expect( lab_.filter( ( r ) => r.type === 'fetch' ) ).toHaveLength( 2 );
		expect( lab_.filter( ( r ) => r.type === 'document' && r.url.includes( 'perfvrt_capture' ) ) ).toHaveLength( 8 );
		expect( beforeRows().sort() ).toEqual( [ '/lab-shaky/ desktop ok', '/lab-shaky/ phone ok', '/lab-stable/ desktop ok', '/lab-stable/ phone ok' ].sort() );
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 2 );
		expect( skipLists( '/lab-shaky/' ) ).toEqual( [ '["@page","main#content[1]>div#clock[1]","main#content[1]>div.promo[1]"]', '["@page","main#content[1]>div#clock[1]","main#content[1]>div.promo[1]"]' ] );
		expect( skipLists( '/lab-stable/' ) ).toEqual( [ '[]', '[]' ] );
	} );

	test( 'stores what each page answers, and never leaves the site or the screen', async ( { page } ) => {
		const paths = [ 'lab-deny', 'lab-500', 'lab-away', 'lab-moved', 'lab-cached', 'lab-buster', 'lab-slow' ].map( ( p ) => `/${ p }/` );
		watch( paths );
		setTimeouts( { load: 2 } );
		const requests = log( page );
		const answered: string[] = [];
		page.on( 'response', ( response ) => {
			if ( response.url().includes( 'elsewhere.invalid' ) ) {
				answered.push( response.url() );
			}
		} );
		const dialogs: string[] = [];
		page.on( 'dialog', ( dialog ) => {
			dialogs.push( dialog.message() );
			void dialog.dismiss();
		} );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-slow' } ).getByText( /Timed out|Before taken|did not/i ) ).toBeVisible( { timeout: 120_000 } );

		const expected = [ 'blocked', 'http_error', 'redirected', 'redirected', 'not_marked', 'ok', 'timeout' ];
		const rows = beforeRows();
		paths.forEach( ( path, i ) => {
			for ( const width of [ 'desktop', 'phone' ] ) {
				expect( rows.some( ( r ) => r.startsWith( `${ path } ${ width } ${ expected[ i ] }` ) ) ).toBe( true );
			}
		} );
		expect( rows.find( ( r ) => r.startsWith( '/lab-500/ desktop' ) ) ).toBe( '/lab-500/ desktop http_error 500' );

		for ( const noFrame of [ 'lab-deny', 'lab-500', 'lab-away', 'lab-moved' ] ) {
			expect( requests.filter( ( r ) => r.type === 'document' && r.url.includes( `/${ noFrame }/` ) ) ).toHaveLength( 0 );
		}
		expect( requests.filter( ( r ) => r.url.includes( 'elsewhere.invalid' ) && ! r.hop ) ).toHaveLength( 0 );
		expect( answered ).toEqual( [] );
		expect( requests.filter( ( r ) => r.url.includes( '/lab-stable/' ) && ! r.hop ) ).toHaveLength( 0 );
		expect( page.url() ).toContain( 'page=performant-visual-regression-testing' );
		expect( dialogs ).toEqual( [] );
		expect( wpCli( 'option get vrtlab_posts' ).trim() ).toBe( '' );
		setTimeouts( {} );
	} );

	test( 'cancel keeps the Before, busy is explained, a row changes only its page', async ( { page } ) => {
		watch( [ '/lab-stable/', '/lab-shaky/' ] );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 2, { timeout: 60_000 } );
		const before = beforeHash();

		let shaky = 0;
		let release: () => void = () => undefined;
		const held = new Promise< void >( ( resolve ) => {
			release = resolve;
		} );
		await page.route( /lab-shaky.*perfvrt_capture/, async ( route ) => {
			if ( route.request().resourceType() === 'document' && ++shaky === 4 ) {
				await held;
			}
			await route.continue().catch( () => undefined );
		} );
		try {
			await page.getByRole( 'button', { name: 'Take the Before' } ).click();
			await expect( page.getByText( '4 of 4:' ) ).toBeVisible( { timeout: 60_000 } );
			await page.getByRole( 'button', { name: 'Cancel', exact: true } ).click();
			await expect( page.getByText( 'Cancelled. Nothing was changed.' ) ).toBeVisible();
		} finally {
			release();
		}
		await page.unroute( /lab-shaky.*perfvrt_capture/ );
		expect( beforeHash() ).toBe( before );
		expect( countKind( 'before_new' ) ).toBe( 0 );

		await page.goto( OUR_SCREEN as string );
		wpCli( `eval '${ NS }\\Runs::start( "before", null, 1 );'` );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.getByText( /A run started by .* is in progress\./ ).first() ).toBeVisible();
		await page.getByRole( 'button', { name: 'Cancel that run' } ).first().click();
		await expect( page.getByRole( 'button', { name: 'Take the Before' } ) ).toBeVisible();

		const stable = beforeRows( '/lab-stable/' );
		const stableHash = beforeHash();
		await page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-shaky' } ).getByRole( 'button', { name: 'Take Before' } ).click();
		await expect( page.getByRole( 'button', { name: 'Take the Before' } ) ).toBeVisible( { timeout: 60_000 } );
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0 );
		expect( beforeRows( '/lab-stable/' ) ).toEqual( stable );
		expect( beforeHash() ).not.toBe( stableHash );
	} );

	test( 'a lazy image below the fold is loaded before the capture (open question 1)', async ( { page } ) => {
		watch( [ '/lab-lazy/' ] );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 60_000 } );
		expect( beforeRows().sort() ).toEqual( [ '/lab-lazy/ desktop ok', '/lab-lazy/ phone ok' ] );
	} );

	test( 'Check now compares against the Before (F5)', async ( { page } ) => {
		watch( [ '/lab-stable/', '/lab-shaky/', '/lab-break/' ] );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeDisabled();
		await expect( page.getByText( 'Take the Before first.' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 3, { timeout: 90_000 } );

		const requests = log( page );
		await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
		const labRequests = requests.filter( ( r ) => /\/lab-(stable|shaky|break)\//.test( r.url ) );
		expect( labRequests.filter( ( r ) => r.type === 'fetch' ) ).toHaveLength( 3 );
		expect( labRequests.filter( ( r ) => r.type === 'document' && r.url.includes( 'perfvrt_capture' ) ) ).toHaveLength( 6 );
		expect( checkRows() ).toHaveLength( 6 );
		expect( checkRows().every( ( r ) => r.endsWith( ' same 0' ) ) ).toBe( true );

		setBreak( 'gone' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
		const rows = checkRows();
		expect( rows ).toHaveLength( 6 );
		expect( rows.filter( ( r ) => r.startsWith( '/lab-break/' ) && r.includes( ' changed ' ) ) ).toHaveLength( 2 );
		expect( rows.filter( ( r ) => r.startsWith( '/lab-break/' ) && r.endsWith( ' removed' ) ) ).toHaveLength( 2 );
		expect( rows.filter( ( r ) => ! r.startsWith( '/lab-break/' ) ).every( ( r ) => r.includes( ' same ' ) ) ).toBe( true );
	} );

	// SPEC §15 question 6: with nothing changed, five checks in a row must all be `same`, or the starting numbers change.
	test( 'five checks in a row with nothing changed are all same (open question 6)', async ( { page } ) => {
		test.setTimeout( 10 * 60_000 );
		watch( [ '/lab-stable/', '/lab-shaky/', '/lab-break/' ] );
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 3, { timeout: 90_000 } );

		for ( let check = 1; check <= 5; check++ ) {
			await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
			const previous = lastCheckId();
			await page.getByRole( 'button', { name: 'Check now' } ).click();
			// Each check replaces the stored check rows (six: 3 pages x 2 widths); wait for this check's rows, not a fixed time.
			await expect.poll( () => lastCheckId(), { timeout: 90_000 } ).toBeGreaterThan( previous );
			await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
			const rows = checkRows();
			expect( rows, `check ${ check }` ).toHaveLength( 6 );
			expect( rows.every( ( r ) => r.endsWith( ' same 0' ) ), `check ${ check }: ${ rows.join( ' | ' ) }` ).toBe( true );
		}
	} );
} );
