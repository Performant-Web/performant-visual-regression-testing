import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC F5 (each lab switch value, the refused save) and P8 (ten checks in a row), through a real check in Chromium.
const NS = '\\Performant\\VisualRegression';
const PAGES = [ '/lab-stable/', '/lab-shaky/', '/lab-break/' ];

type Row = { path: string; width: string; result: string; status: string; kinds: string[]; names: string[] };

function watch(): void {
	const list = PAGES.map( ( path ) => `"${ path }"` ).join( ',' );
	wpCli(
		`eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'`
	);
}

/** The stored `check` rows with their result, status and the kinds and names of their differences. */
function checkRows(): Row[] {
	const out = wpCli(
		`eval 'global $wpdb; $urls = array(); foreach ( ${ NS }\\Pages::all() as $p ) { $urls[ $p["id"] ] = wp_parse_url( $p["url"], PHP_URL_PATH ); } foreach ( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"check\\" ORDER BY id" ) as $r ) { $d = json_decode( (string) $r->diff, true ); $d = is_array( $d ) ? $d : array(); echo "ROW " . wp_json_encode( array( ( $urls[ $r->page_id ] ?? "?" ), $r->width, (string) $r->result, (string) $r->http_status, array_column( $d, "kind" ), array_column( $d, "name" ) ) ) . "\\n"; }'`
	);
	return out
		.split( '\n' )
		.filter( ( line ) => line.startsWith( 'ROW ' ) )
		.map( ( line ) => {
			const [ path, width, result, status, kinds, names ] = JSON.parse( line.slice( 4 ) );
			return { path, width, result, status, kinds: [ ...kinds ].sort(), names };
		} );
}

async function checkNow( page: Page ): Promise< void > {
	await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
}

const labBreak = ( rows: Row[] ) => rows.filter( ( r ) => r.path === '/lab-break/' );

/**
 * A "no change" result proves nothing unless the switch was on: the lab page must carry the switch's markup
 * before the check runs, so a `same` can't come from a switch that never took effect.
 */
async function expectLabMarkup( page: Page, value: string, marker: string ): Promise< void > {
	const response = await page.request.get( new URL( '/lab-break/', page.url() ).href );
	expect( await response.text(), `${ value } is on` ).toContain( marker );
}

test.describe( 'Lab switches through a real check', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
		lab( 'off' );
	} );

	test( 'every switch value gives the differences F5 states, and a refused save is rejected', async ( { page } ) => {
		test.setTimeout( 15 * 60_000 );
		watch();
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 3, { timeout: 90_000 } );

		const expectKinds = async ( value: string, result: string, kinds: string[] ) => {
			setBreak( value );
			await checkNow( page );
			const rows = checkRows();
			expect( rows, value ).toHaveLength( 6 );
			expect( rows.filter( ( r ) => r.path !== '/lab-break/' ).every( ( r ) => r.result === 'same' ), `${ value }: others` ).toBe( true );
			for ( const row of labBreak( rows ) ) {
				expect( row.result, `${ value } ${ row.width }` ).toBe( result );
				expect( row.kinds, `${ value } ${ row.width }` ).toEqual( kinds );
			}
			return labBreak( rows );
		};

		const gone = await expectKinds( 'gone', 'changed', [ 'removed' ] );
		expect( gone.every( ( r ) => r.names[ 0 ] === 'a.cta "Buy now"' ) ).toBe( true );
		await expectKinds( 'shift', 'changed', [ 'added', 'moved', 'page_size' ] );

		setBreak( 'css' );
		await checkNow( page );
		for ( const row of labBreak( checkRows() ) ) {
			expect( row.result ).toBe( 'changed' );
			expect( row.kinds.some( ( k ) => k === 'resized' || k === 'restyled' ) ).toBe( true );
			expect( row.kinds ).toContain( 'file_failed' );
		}

		await expectKinds( 'error', 'changed', [ 'script_error' ] );
		await expectKinds( 'image', 'changed', [ 'image_broken' ] );
		await expectKinds( 'text', 'text_only', [ 'text' ] );
		setBreak( 'nudge' );
		await expectLabMarkup( page, 'nudge', 'left:2px' );
		await expectKinds( 'nudge', 'same', [] );
		await expectKinds( 'nudge3', 'changed', [ 'moved' ] );

		const requests: string[] = [];
		page.on( 'request', ( request ) => {
			if ( request.resourceType() === 'document' && request.url().includes( '/lab-break/' ) ) {
				requests.push( request.url() );
			}
		} );
		setBreak( '500' );
		await checkNow( page );
		const rows = checkRows();
		expect( labBreak( rows ).map( ( r ) => `${ r.result } ${ r.status }` ) ).toEqual( [ 'http_error 500', 'http_error 500' ] );
		expect( requests ).toEqual( [] );

		setBreak( 'none' );
		wpCli( 'option update vrtlab_reject "/lab-stable/ desktop"' );
		expect( wpCli( 'option get vrtlab_reject' ).trim(), 'refusal is set' ).toBe( '/lab-stable/ desktop' );
		await checkNow( page );
		const refused = checkRows();
		expect( refused ).toHaveLength( 6 );
		const rejected = refused.filter( ( r ) => r.result === 'rejected' );
		expect( rejected.map( ( r ) => `${ r.path } ${ r.width } ${ r.status }` ) ).toEqual( [ '/lab-stable/ desktop 400' ] );
		expect( refused.filter( ( r ) => r.result === 'same' ) ).toHaveLength( 5 );
	} );

	test( 'ten checks in a row all run (P8)', async ( { page } ) => {
		test.setTimeout( 15 * 60_000 );
		watch();
		setBreak( 'none' );
		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 3, { timeout: 90_000 } );
		for ( let check = 1; check <= 10; check++ ) {
			await checkNow( page );
			expect( checkRows(), `check ${ check }` ).toHaveLength( 6 );
		}
	} );
} );
