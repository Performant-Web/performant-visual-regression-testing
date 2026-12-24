import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC §12 edge cases that only a browser run shows: a deleted page, a redirect to login, SAMEORIGIN, one width off.
const NS = '\\Performant\\VisualRegression';

function watch( paths: string[] ): void {
	const list = paths.map( ( path ) => `"${ path }"` ).join( ',' );
	wpCli(
		`eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'`
	);
}

/** Stored rows of a kind as "path width state-or-result status" lines. */
function rows( kind: 'before' | 'check' ): string[] {
	const col = kind === 'before' ? 'state' : 'result';
	const out = wpCli(
		`eval 'global $wpdb; $urls = array(); foreach ( ${ NS }\\Pages::all() as $p ) { $urls[ $p["id"] ] = wp_parse_url( $p["url"], PHP_URL_PATH ); } foreach ( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"${ kind }\\" ORDER BY id" ) as $r ) { echo ( $urls[ $r->page_id ] ?? "?" ) . " " . $r->width . " " . $r->${ col } . " " . $r->http_status . "\\n"; }'`
	);
	return out
		.split( '\n' )
		.filter( ( line ) => line.startsWith( '/' ) )
		.map( ( line ) => line.trim() );
}

async function takeBefore( page: Page ): Promise< void > {
	await page.goto( OUR_SCREEN as string );
	await page.getByRole( 'button', { name: 'Take the Before' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
}

async function checkNow( page: Page ): Promise< void > {
	await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
	await page.getByRole( 'button', { name: 'Check now' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toBeVisible();
	await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
}

type Logged = { type: string; url: string; hop: boolean };

// `hop` marks the redirect Chromium reports for a manual redirect (nothing is fetched for it).
function log( page: Page ): Logged[] {
	const requests: Logged[] = [];
	page.on( 'request', ( request ) => requests.push( { type: request.resourceType(), url: request.url(), hop: request.redirectedFrom() !== null } ) );
	return requests;
}

test.describe( 'Edge cases in a browser run', () => {
	test.beforeEach( () => {
		lab( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" ); delete_option( "perfvrt_settings" );\'' );
		lab( 'off' );
	} );

	test( 'a watched page deleted after the Before is an http_error 404', async ( { page } ) => {
		watch( [ '/lab-gone/' ] );
		await takeBefore( page );
		expect( rows( 'before' ).sort() ).toEqual( [ '/lab-gone/ desktop ok', '/lab-gone/ phone ok' ] );
		wpCli( 'option update vrtlab_gone 1' );
		await checkNow( page );
		expect( rows( 'check' ).sort() ).toEqual( [ '/lab-gone/ desktop http_error 404', '/lab-gone/ phone http_error 404' ] );
	} );

	test( 'a watched page that now redirects to login is redirected, and the login screen is not requested', async ( { page } ) => {
		watch( [ '/lab-tologin/' ] );
		const requests = log( page );
		await takeBefore( page );
		expect( rows( 'before' ).every( ( r ) => r.startsWith( '/lab-tologin/ ' ) && / redirected( |$)/.test( r ) ) ).toBe( true );
		expect( rows( 'before' ) ).toHaveLength( 2 );
		expect( requests.filter( ( r ) => r.url.includes( 'wp-login.php' ) && ! r.hop ) ).toHaveLength( 0 );
	} );

	test( 'a front page sending SAMEORIGIN is captured normally', async ( { page } ) => {
		watch( [ '/lab-same/' ] );
		await takeBefore( page );
		expect( rows( 'before' ).sort() ).toEqual( [ '/lab-same/ desktop ok', '/lab-same/ phone ok' ] );
	} );

	test( 'with Phone switched off a check makes half the frame loads, and the phone rows return', async ( { page, requestUtils } ) => {
		watch( [ '/lab-stable/' ] );
		await takeBefore( page );
		const resultsBefore = JSON.stringify( await requestUtils.rest( { path: '/performant-vrt/v1/results' } ) );
		expect( resultsBefore ).toContain( 'phone' );

		await requestUtils.rest( { method: 'POST', path: '/performant-vrt/v1/settings', data: { widths: [ 'desktop' ] } } );
		await page.goto( OUR_SCREEN as string );
		const requests = log( page );
		await checkNow( page );
		const frames = requests.filter( ( r ) => r.type === 'document' && r.url.includes( '/lab-stable/' ) && r.url.includes( 'perfvrt_capture' ) );
		expect( frames ).toHaveLength( 1 );
		expect( JSON.stringify( await requestUtils.rest( { path: '/performant-vrt/v1/results' } ) ) ).not.toContain( '"phone"' );

		await requestUtils.rest( { method: 'POST', path: '/performant-vrt/v1/settings', data: { widths: [ 'desktop', 'phone' ] } } );
		const back = JSON.stringify( await requestUtils.rest( { path: '/performant-vrt/v1/results' } ) );
		expect( back ).toContain( '"phone"' );
		expect( rows( 'before' ).sort() ).toEqual( [ '/lab-stable/ desktop ok', '/lab-stable/ phone ok' ] );
	} );
} );
