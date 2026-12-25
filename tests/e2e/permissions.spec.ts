import { randomBytes } from 'node:crypto';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';
import { OUR_SCREEN } from './utils/main-flow';
import { submitLoginForm } from './utils/login';
import { wpCli } from './utils/debug-log';

// SPEC §12 (row F7): refusals in a browser. A subscriber gets WordPress's "not allowed" page for the
// screen, and 403 from the routes below with their own REST nonce; with no cookies the same routes answer
// 401. The full route list and its refusals are RestTest's (PHPUnit) and org/security.spec's.
const LOGIN = 'perfvrt_e2e_subscriber';
const PASSWORD = randomBytes( 18 ).toString( 'base64url' );

type Call = { name: string; method: 'GET' | 'POST'; route: string; data?: Record< string, unknown > };

// Bodies are valid in shape, so the answer is the permission check's, not the argument check's.
const CALLS: Call[] = [
	{ name: 'GET /pages', method: 'GET', route: '/performant-vrt/v1/pages' },
	{ name: 'POST /runs', method: 'POST', route: '/performant-vrt/v1/runs', data: { type: 'before' } },
	{ name: 'POST /results/accept', method: 'POST', route: '/performant-vrt/v1/results/accept', data: { pages: [ 1 ] } },
	// v0.2 (F9, F10): suggestions and a page's widths.
	{ name: 'GET /suggestions', method: 'GET', route: '/performant-vrt/v1/suggestions' },
	{ name: 'POST /pages/<id>/widths', method: 'POST', route: '/performant-vrt/v1/pages/1/widths', data: { widths: [ 'phone' ] } },
];

async function send( request: APIRequestContext, call: Call, nonce?: string ): Promise< number > {
	const url = `/?rest_route=${ encodeURIComponent( call.route ) }`;
	const headers: Record< string, string > = nonce ? { 'X-WP-Nonce': nonce } : {};
	const response =
		call.method === 'GET' ? await request.get( url, { headers } ) : await request.post( url, { headers, data: call.data } );
	return response.status();
}

function runState(): string {
	return wpCli( 'eval \'echo wp_json_encode( get_option( "perfvrt_run", "absent" ) );\'' ).trim();
}

function pageWidths(): string {
	return wpCli( 'eval \'echo md5( wp_json_encode( \\Performant\\VisualRegression\\Pages::all() ) );\'' ).trim();
}

test.describe( 'Refusals (F7)', () => {
	test.beforeAll( () => {
		wpCli( `user delete ${ LOGIN } --yes` );
		const out = wpCli( `user create ${ LOGIN } ${ LOGIN }@example.invalid --role=subscriber --user_pass=${ PASSWORD }` );
		expect( out, 'the subscriber exists' ).toContain( 'Success' );
	} );
	test.afterAll( () => {
		wpCli( `user delete ${ LOGIN } --yes` );
	} );

	test( 'a subscriber gets the not-allowed page and 403 from the routes', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		try {
			const page = await context.newPage();
			await submitLoginForm( page, LOGIN, PASSWORD );
			await expect( page.locator( '#wpadminbar' ) ).toBeAttached();

			const response = await page.goto( OUR_SCREEN as string );
			expect( response?.status() ).toBe( 403 );
			await expect( page.getByText( /Sorry, you are not allowed/ ) ).toBeVisible();
			await expect( page.locator( '.perfvrt-screen' ) ).toHaveCount( 0 );

			const nonceResponse = await context.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' );
			expect( nonceResponse.status(), "the subscriber's own REST nonce" ).toBe( 200 );
			const nonce = ( await nonceResponse.text() ).trim();
			expect( nonce ).toMatch( /^[0-9a-f]{10}$/ );

			const before = runState();
			const widths = pageWidths();
			for ( const call of CALLS ) {
				expect( await send( context.request, call, nonce ), call.name ).toBe( 403 );
			}
			expect( runState(), 'nothing started' ).toBe( before );
			expect( pageWidths(), 'no page width changed' ).toBe( widths );
		} finally {
			await context.close();
		}
	} );

	test( 'with no cookies the routes answer 401', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		try {
			const before = runState();
			const widths = pageWidths();
			for ( const call of CALLS ) {
				expect( await send( context.request, call ), call.name ).toBe( 401 );
			}
			expect( runState(), 'nothing started' ).toBe( before );
			expect( pageWidths(), 'no page width changed' ).toBe( widths );
		} finally {
			await context.close();
		}
	} );
} );
