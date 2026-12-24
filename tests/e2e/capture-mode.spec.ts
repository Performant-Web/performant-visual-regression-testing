import { test, expect, type Page } from '@playwright/test';
import { wpCli } from './utils/debug-log';

// assets/capture-head.js (SPEC §8 F2): the caps, the cut, and what it lists, in a real browser. A run is made
// active by hand; the page is the site's front page, asked for with the run id as the capture parameter.
const RUN_ID = 'abcdef0123456789abcdef0123456789';

// A visitor: a capture request is logged out anyway.
test.use( { storageState: { cookies: [], origins: [] } } );

interface Lists {
	errors: string[];
	failed: string[];
}

async function open( page: Page ): Promise< void > {
	await page.goto( `/?perfvrt_capture=${ RUN_ID }` );
	await page.waitForFunction( () => Array.isArray( ( window as any ).perfvrtErrors ) ); // eslint-disable-line @typescript-eslint/no-explicit-any
}

async function lists( page: Page ): Promise< Lists > {
	return page.evaluate( () => ( {
		errors: ( window as any ).perfvrtErrors as string[], // eslint-disable-line @typescript-eslint/no-explicit-any
		failed: ( window as any ).perfvrtFailed as string[], // eslint-disable-line @typescript-eslint/no-explicit-any
	} ) );
}

test.describe( 'capture-head.js', () => {
	test.beforeEach( () => {
		wpCli( `eval 'update_option( "perfvrt_run", array( "id" => "${ RUN_ID }", "last" => time(), "started" => time() ), false );'` );
	} );
	test.afterEach( () => {
		wpCli( 'eval \'delete_option( "perfvrt_run" );\'' );
	} );

	test( 'keeps 20 of 25 thrown errors', async ( { page } ) => {
		await open( page );
		await page.evaluate( () => {
			for ( let i = 0; i < 25; i++ ) {
				setTimeout( () => {
					throw new Error( `boom ${ i }` );
				}, 0 );
			}
		} );
		await expect.poll( async () => ( await lists( page ) ).errors.length ).toBe( 20 );
		await page.waitForTimeout( 200 );
		expect( ( await lists( page ) ).errors ).toHaveLength( 20 );
	} );

	test( 'cuts a 400-character message to 300', async ( { page } ) => {
		await open( page );
		await page.evaluate( () => {
			setTimeout( () => {
				throw new Error( 'x'.repeat( 400 ) );
			}, 0 );
		} );
		await expect.poll( async () => ( await lists( page ) ).errors.length ).toBe( 1 );
		const [ message ] = ( await lists( page ) ).errors;
		expect( message ).toHaveLength( 300 );
	} );

	test( 'lists an unhandled rejection', async ( { page } ) => {
		await open( page );
		await page.evaluate( () => {
			Promise.reject( new Error( 'lab rejection' ) ); // eslint-disable-line @typescript-eslint/no-floating-promises
		} );
		await expect.poll( async () => ( await lists( page ) ).errors.join( '|' ) ).toContain( 'lab rejection' );
	} );

	test( 'lists a missing stylesheet and a missing script, and keeps 50 of 60 failed files', async ( { page } ) => {
		await open( page );
		await page.evaluate( () => {
			const link = document.createElement( 'link' );
			link.rel = 'stylesheet';
			link.href = '/missing-lab.css';
			document.head.appendChild( link );
			const script = document.createElement( 'script' );
			script.src = '/missing-lab.js';
			document.head.appendChild( script );
		} );
		await expect
			.poll( async () => ( await lists( page ) ).failed.map( ( u ) => u.replace( /^.*\//, '' ) ).sort() )
			.toEqual( [ 'missing-lab.css', 'missing-lab.js' ] );

		await page.evaluate( () => {
			for ( let i = 0; i < 60; i++ ) {
				const script = document.createElement( 'script' );
				script.src = `/missing-many-${ i }.js`;
				document.head.appendChild( script );
			}
		} );
		await expect.poll( async () => ( await lists( page ) ).failed.length ).toBe( 50 );
		await page.waitForTimeout( 300 );
		expect( ( await lists( page ) ).failed ).toHaveLength( 50 );
	} );
} );
