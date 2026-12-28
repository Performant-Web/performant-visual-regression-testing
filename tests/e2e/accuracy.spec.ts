import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak } from './utils/lab';
import { testsCli, wpCli } from './utils/debug-log';

/*
 * Accuracy (QUALITY §9 item 2, #190): what the screen says about the site, compared with its sources of truth,
 * WP-CLI (`wp performant-vrt pages list|results|status`) and the captures table (`wp db query`), never the
 * plugin's own PHP. Known state: /lab-stable/, /lab-shaky/ and /lab-break/ watched, the Before taken from the
 * screen at switch `none`, then switch `gone` and "Check now": /lab-break/ changed, the other two the same.
 *
 * The claims found in #190's inventory:
 * - Status header "N of M pages changed since the Before": covered (text = `status`, n and m = the table).
 * - Status header "All M pages look the same as the Before (checked DATE)": covered, after one Ignore.
 * - Status header "N of M pages did not load / could not be checked", "Error N": not covered: the known state
 *   has no page that fails to load; StatusTest (PHPUnit) pins the wording against fixtures.
 * - Status header "N updates since your last capture": not covered: no update runs in this state; StatusTest pins it.
 * - "Watched pages" and the Pages tab's page count: covered (rows = `pages list`).
 * - Pages tab "N ignored": covered, before and after one Ignore (= `pages list` `ignored`).
 * - Pages tab "Before taken DATE": covered (same calendar date as `pages list` `before_taken`).
 * - Pages tab "Widths: ...": not covered here: widths.spec covers the per-page widths.
 * - Pages tab "N of M parts change by themselves and are left out": not covered: M has no outside source
 *   other than the stored capture itself; before-check.spec checks the stored skip lists.
 * - Results tab result label and Differences, per page and width: covered (= `results` JSON and `diff_count`).
 * - Results view lines (New, Gone, changed size, property, wording, "N other parts moved"), "and N more",
 *   "Since the Before (taken DATE)": not covered: no outside source for the wording; ResultsTest pins it.
 * - "N pages were not accepted because ...": not covered: needs a failed accept, outside this state.
 * - "A run started by NAME at TIME is in progress": not covered: no run is active when the screen is read; before-check.spec checks it.
 * - WP-CLI table and csv output: not covered: the json output is the source of truth here; CliTest pins the rest.
 * - Diagnostics (table rows and bytes, last run, caps line): not covered: bytes have no outside source.
 * - Email: none is sent (org no-email spec).
 */

const SCREEN = OUR_SCREEN as string;
const LAB = [ '/lab-stable/', '/lab-shaky/', '/lab-break/' ];

type PageRow = { id: number; url: string; post_id: number; ignored: number; before_taken: string; widths: string };
type ResultRow = { page_id: number; url: string; width: string; result: string; differences: number; checked: string };
type TableRow = { page_id: number; width: string; result: string; diff_count: number };

/** WP-CLI that must succeed: a non-zero exit fails the test with what the command printed. */
function wp( command: string ): string {
	try {
		return testsCli( `wp ${ command } 2>/tmp/perfvrt-accuracy.err || { cat /tmp/perfvrt-accuracy.err; exit 1; }` );
	} catch ( error ) {
		const out = ( error as { stdout?: string } ).stdout ?? '';
		throw new Error( `wp ${ command } failed:\n${ out }` );
	}
}

function pagesList(): PageRow[] {
	return JSON.parse( wp( 'performant-vrt pages list --format=json' ) ) as PageRow[];
}

function results(): ResultRow[] {
	return ( JSON.parse( wp( 'performant-vrt results --format=json' ) ) as ResultRow[] ).sort( byPageThenWidth );
}

/** The `status` command's text line, split into its colour and text. */
function status(): { colour: string; text: string } {
	const line = wp( 'performant-vrt status' ).split( '\n' )[ 0 ].trim();
	const at = line.indexOf( ': ' );
	return { colour: line.slice( 0, at ), text: line.slice( at + 2 ) };
}

/** The table's `check` rows of the watched pages, ordered by page_id then width. */
function checkRows( watched: number[] ): TableRow[] {
	const prefix = wp( 'db prefix' ).trim();
	const out = wp( `db query "SELECT page_id, width, result, diff_count FROM ${ prefix }perfvrt_captures WHERE kind = 'check' ORDER BY page_id, width" --skip-column-names` );
	return out
		.split( '\n' )
		.filter( ( line ) => line.trim() )
		.map( ( line ) => {
			const [ pageId, width, result, diffCount ] = line.split( '\t' );
			return { page_id: Number( pageId ), width, result, diff_count: Number( diffCount ) };
		} )
		.filter( ( row ) => watched.includes( row.page_id ) )
		.sort( byPageThenWidth );
}

function byPageThenWidth( a: { page_id: number; width: string }, b: { page_id: number; width: string } ): number {
	return a.page_id - b.page_id || ( a.width < b.width ? -1 : a.width > b.width ? 1 : 0 );
}

/** The header's counts from the table: n pages with a `changed` row, of m pages with a `check` row. */
function tableCounts( rows: TableRow[] ): { changed: number; checked: number } {
	const pages = new Set( rows.map( ( row ) => row.page_id ) );
	const changed = new Set( rows.filter( ( row ) => 'changed' === row.result ).map( ( row ) => row.page_id ) );
	return { changed: changed.size, checked: pages.size };
}

/** The date a UTC `Y-m-d H:i:s` shows as on this site, by WordPress's own wp_date() and date_format. */
function siteDate( utc: string ): string {
	if ( ! /^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test( utc ) ) {
		throw new Error( `Not a stored time: ${ utc }` );
	}
	return wp( `eval 'echo wp_date( get_option( "date_format" ), strtotime( "${ utc } UTC" ) );'` ).trim();
}

const LABELS: Record< string, string > = { same: 'Same', changed: 'Changed', text_only: 'Wording only' };

async function expectHeader( page: Page ): Promise< void > {
	const cli = status();
	const header = page.locator( '.perfvrt-status' );
	await expect( header ).toHaveText( cli.text );
	await expect( header ).toHaveAttribute( 'data-perfvrt-status', cli.colour );
}

async function expectResultsTab( page: Page, watched: number[] ): Promise< void > {
	const cli = results();
	const table = checkRows( watched );
	expect( cli.map( ( r ) => [ r.page_id, r.width, r.result, r.differences ] ), 'results = table' ).toEqual( table.map( ( r ) => [ r.page_id, r.width, r.result, r.diff_count ] ) );
	await page.goto( `${ SCREEN }&tab=results` );
	const rows = page.locator( '.perfvrt-results tbody tr' );
	await expect( rows ).toHaveCount( cli.length );
	const shown: { page_id: number; width: string; label: string; differences: number }[] = [];
	for ( const row of await rows.all() ) {
		const href = ( await row.getByRole( 'link', { name: /View/ } ).getAttribute( 'href' ) ) ?? '';
		const [ id, width ] = ( new URL( href, 'http://x' ).searchParams.get( 'view' ) ?? '' ).split( '-' );
		const cells = row.locator( 'td' );
		shown.push( { page_id: Number( id ), width, label: ( await cells.nth( 2 ).innerText() ).trim(), differences: Number( ( await cells.nth( 3 ).innerText() ).trim() ) } );
	}
	shown.sort( byPageThenWidth );
	expect( shown ).toEqual( cli.map( ( r ) => ( { page_id: r.page_id, width: r.width, label: LABELS[ r.result ], differences: r.differences } ) ) );
}

async function expectPagesTab( page: Page ): Promise< void > {
	const cli = pagesList();
	await page.goto( `${ SCREEN }&tab=pages` );
	const rows = page.locator( '.perfvrt-pages tbody tr' );
	await expect( rows ).toHaveCount( cli.length );
	for ( const listed of cli ) {
		const row = page.locator( '.perfvrt-pages tbody tr', { has: page.locator( `a[href="${ listed.url }"]` ) } );
		await expect( row ).toHaveCount( 1 );
		await expect( row.locator( 'td' ).nth( 2 ) ).toContainText( `${ listed.ignored } ignored` );
		expect( listed.before_taken, `${ listed.url } has a Before` ).not.toBe( '' );
		await expect( row.locator( 'td' ).nth( 1 ) ).toContainText( `Before taken ${ siteDate( listed.before_taken ) }` );
	}
}

test.describe( 'Accuracy: the screen against WP-CLI and the table', () => {
	let home = '';

	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		home = wp( 'option get home' ).trim().replace( /\/$/, '' );
		for ( const listed of pagesList() ) {
			wp( `performant-vrt pages remove ${ Number( listed.id ) }` );
		}
		for ( const path of LAB ) {
			wp( `performant-vrt pages add ${ home }${ path }` );
		}
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		for ( const listed of pagesList() ) {
			wp( `performant-vrt pages remove ${ Number( listed.id ) }` );
		}
		wp( `performant-vrt pages add ${ home }/` );
		lab( 'off' );
	} );

	test( 'status header, Results and Pages tabs equal WP-CLI and the captures table', async ( { page } ) => {
		const watched = pagesList().map( ( listed ) => listed.id );
		expect( watched ).toHaveLength( 3 );

		setBreak( 'none' );
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toHaveCount( 3, { timeout: 90_000 } );
		setBreak( 'gone' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );

		// The known state, from the table: /lab-break/ changed with one difference per width, the others the same.
		const breakId = pagesList().find( ( listed ) => listed.url.endsWith( '/lab-break/' ) )?.id as number;
		const table = checkRows( watched );
		expect( table.length ).toBeGreaterThan( 0 );
		for ( const row of table ) {
			expect( [ row.result, row.diff_count ], `page ${ row.page_id } ${ row.width }` ).toEqual( row.page_id === breakId ? [ 'changed', 1 ] : [ 'same', 0 ] );
		}

		// Status header: text and colour = `status`; its numbers = the table.
		await page.goto( `${ SCREEN }&tab=results` );
		await expectHeader( page );
		const counts = tableCounts( table );
		expect( counts ).toEqual( { changed: 1, checked: 3 } );
		await expect( page.locator( '.perfvrt-status' ) ).toContainText( `${ counts.changed } of ${ counts.checked } pages changed since the Before.` );

		await expectResultsTab( page, watched );
		await expectPagesTab( page );
		expect( pagesList().map( ( listed ) => listed.ignored ) ).toEqual( [ 0, 0, 0 ] );

		// One Ignore on /lab-break/'s difference: its ignored count is 1, and all three pages are the same.
		await page.goto( `${ SCREEN }&tab=results` );
		await page.locator( `.perfvrt-results tbody tr:has(a[href*="view=${ breakId }-"])` ).first().getByRole( 'link', { name: /View/ } ).click();
		await page.getByRole( 'button', { name: 'Ignore this part' } ).click();
		await expect( page.getByRole( 'button', { name: 'Ignore this part' } ) ).toHaveCount( 0 );

		expect( pagesList().map( ( listed ) => [ listed.id, listed.ignored ] ) ).toEqual( watched.map( ( id ) => [ id, id === breakId ? 1 : 0 ] ) );
		await expectPagesTab( page );
		await expectHeader( page );
		expect( results().every( ( row ) => 'same' === row.result ), 'results: all same' ).toBe( true );
		expect( status().text ).toMatch( /^All 3 pages look the same as the Before/ );
		await expectResultsTab( page, watched );
	} );
} );
