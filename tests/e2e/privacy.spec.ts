import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Request } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { lab, setBreak } from './utils/lab';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';

// SPEC §3 P2, §6 Must never 1, §12 row P2: during a whole Before, check, Ignore and Accept, with
// `/lab-away/` (302 to https://elsewhere.invalid/) watched, every request the browser makes stays
// on the dashboard's origin, nothing asks for elsewhere.invalid, the watched pages are only read
// (GET), every write goes to our REST routes or WordPress's own admin-ajax, and the site's PHP
// makes no HTTP request (tests/e2e/fixtures/outbound-logger.php notes every pre_http_request).
const NS = '\\Performant\\VisualRegression';
const WATCHED = [ '/lab-stable/', '/lab-shaky/', '/lab-break/', '/lab-away/' ];
const AWAY = 'elsewhere.invalid';

type Logged = { method: string; url: string; frame: string; hop: boolean };

/** `fetch( url, { redirect: 'manual' } )` makes Chromium report the redirect's target as a request that is never sent. */
function isHop( request: Request ): boolean {
	return request.redirectedFrom() !== null;
}

/** A write WordPress or our screen may make: our REST routes, or admin-ajax.php (heartbeat, the REST nonce). */
function allowedWrite( url: URL ): boolean {
	const route = url.pathname.startsWith( '/wp-json/' ) ? url.pathname.slice( '/wp-json'.length ) : url.searchParams.get( 'rest_route' ) ?? '';
	return route.startsWith( '/performant-vrt/v1/' ) || url.pathname.endsWith( '/wp-admin/admin-ajax.php' );
}

test.describe( 'Privacy: the whole flow stays on the site (P2)', () => {
	test.describe.configure( { timeout: 300_000 } );

	// Core's admin bar asks secure.gravatar.com for the user's avatar; that is WordPress's, not ours, so
	// the spec turns avatars off for its run (and puts the setting back) to keep assert (1) strict.
	let avatars = '';
	test.beforeEach( () => {
		avatars = wpCli( 'option get show_avatars' ).trim();
		wpCli( 'option update show_avatars 0' );
		lab( 'on' );
		outboundLogger( 'on' );
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
		outboundLogger( 'off' );
		lab( 'off' );
		wpCli( `option update show_avatars ${ /^[01]?$/.test( avatars ) ? avatars || '0' : '1' }` );
	} );

	test( 'Before, check, Ignore and Accept all ask only the site, and the site asks no one', async ( { page, baseURL } ) => {
		const list = WATCHED.map( ( path ) => `"${ path }"` ).join( ',' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } foreach ( array( ${ list } ) as $path ) { ${ NS }\\Pages::add( home_url( $path ) ); }'` );
		setBreak( 'none' );
		outboundRequests();

		const origin = new URL( baseURL ?? 'http://localhost' ).origin;
		const requests: Logged[] = [];
		const answeredAway: string[] = [];
		const context = page.context();
		context.on( 'request', ( request ) => {
			requests.push( { method: request.method(), url: request.url(), frame: request.frame().url(), hop: isHop( request ) } );
		} );
		context.on( 'response', ( response ) => {
			if ( response.url().includes( AWAY ) ) {
				answeredAway.push( response.url() );
			}
		} );

		await page.goto( OUR_SCREEN as string );
		await page.getByRole( 'button', { name: 'Take the Before' } ).click();
		await expect( page.locator( '.perfvrt-pages tbody tr', { hasText: 'lab-break' } ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 90_000 } );
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );

		setBreak( 'gone' );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );

		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.locator( 'tr', { hasText: 'lab-break' } ).filter( { hasText: /desktop/i } ).first().getByRole( 'link', { name: 'View' } ).click();
		await page.getByRole( 'button', { name: 'Ignore this part' } ).click();
		await expect( page.getByRole( 'button', { name: 'Ignore this part' } ) ).toHaveCount( 0 );

		await page.goto( `${ OUR_SCREEN as string }&tab=results` );
		await page.getByRole( 'button', { name: 'Accept all as the new Before' } ).click();
		await expect( page.locator( '.wrap .notice.inline' ) ).toBeVisible();

		const sent = requests.filter( ( r ) => /^https?:$/.test( new URL( r.url ).protocol ) && ! r.hop );
		console.table( sent.map( ( r ) => ( { method: r.method, url: r.url } ) ) );
		expect( sent.length, 'the flow made requests' ).toBeGreaterThan( 0 );

		// (1) Every request, the frames' included, is for the dashboard's origin.
		expect( sent.filter( ( r ) => new URL( r.url ).origin !== origin ), 'requests to another origin' ).toEqual( [] );
		// The only hop Chromium reports is /lab-away/'s redirect, and nothing answered it.
		expect( requests.filter( ( r ) => r.hop ).every( ( r ) => new URL( r.url ).host === AWAY ) ).toBe( true );

		// (2) Nothing is sent to elsewhere.invalid, and nothing from it answers.
		expect( sent.filter( ( r ) => r.url.includes( AWAY ) ) ).toEqual( [] );
		expect( answeredAway ).toEqual( [] );

		// (3) Watched pages are only read; every write is to our REST routes or WordPress's admin-ajax.
		const watched = sent.filter( ( r ) => WATCHED.some( ( path ) => new URL( r.url ).pathname.startsWith( path ) ) );
		expect( watched.length, 'the watched pages were requested' ).toBeGreaterThan( 0 );
		expect( watched.filter( ( r ) => r.method !== 'GET' ), 'non-GET requests to watched pages' ).toEqual( [] );
		const writes = sent.filter( ( r ) => r.method !== 'GET' );
		expect( writes.length, 'the flow wrote through our REST routes' ).toBeGreaterThan( 0 );
		expect( writes.filter( ( r ) => ! allowedWrite( new URL( r.url ) ) ), 'writes outside our REST routes and admin-ajax' ).toEqual( [] );

		// (4) The site's PHP made no HTTP request during the flow.
		const outbound = outboundRequests();
		console.table( outbound.map( ( r ) => ( { url: r.url, loopback: r.loopback, callers: r.callers.slice( 0, 3 ).join( ' < ' ) } ) ) );
		expect( outbound, 'PHP HTTP requests during the flow' ).toEqual( [] );
	} );
} );
