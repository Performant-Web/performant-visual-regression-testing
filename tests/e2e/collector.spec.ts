import path from 'node:path';
import { test, expect, type Page } from '@playwright/test';
import { lab, requestLog } from './utils/lab';

// collector.js (SPEC §8 F3 "Collecting"): only a real browser lays a page out, so the spec opens the lab's host
// page, adds a same-origin frame, injects the collector into the host and reads the frame. No screen, no run.
const COLLECTOR = path.join( __dirname, '../../assets/collector.js' );

// A visitor, not the administrator: the admin bar would add parts to the lab's pages.
test.use( { storageState: { cookies: [], origins: [] } } );

interface Part {
	k: string;
	p: number;
	x: number;
	y: number;
	w: number;
	h: number;
	op: number;
	fs: number;
	tx?: string;
	tl?: number;
}
interface Capture {
	docW: number;
	truncated: boolean;
	errors: string[];
	failed: string[];
	els: Part[];
}
interface Limits {
	maxParts?: number;
	maxBytes?: number;
}
type Source = { src: string } | { srcdoc: string };

/** Add a frame of `width` x 800 holding the source, and wait for it to load. */
async function openFrame( page: Page, width: number, source: Source ): Promise< void > {
	await page.evaluate(
		( { width: w, source: s } ) =>
			new Promise< void >( ( resolve ) => {
				document.getElementById( 'perfvrt-frame' )?.remove();
				const frame = document.createElement( 'iframe' );
				frame.id = 'perfvrt-frame';
				frame.style.cssText = `width:${ w }px;height:800px;border:0`;
				frame.addEventListener( 'load', () => resolve() );
				if ( 'src' in s ) {
					frame.src = s.src;
				} else {
					frame.srcdoc = s.srcdoc;
				}
				document.body.appendChild( frame );
			} ),
		{ width, source }
	);
}

async function readFrame( page: Page, limits?: Limits ): Promise< string > {
	return page.evaluate( ( l ) => {
		const frame = document.getElementById( 'perfvrt-frame' ) as HTMLIFrameElement;
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		return ( window as any ).perfvrtCollect( frame.contentWindow, l ) as string;
	}, limits );
}

async function collectLab( page: Page, labPath: string, width: number, limits?: Limits ): Promise< Capture > {
	await openFrame( page, width, { src: labPath } );
	return JSON.parse( await readFrame( page, limits ) );
}

async function collectHtml( page: Page, html: string ): Promise< Capture > {
	await openFrame( page, 800, { srcdoc: `<!DOCTYPE html><html><body style="margin:0">${ html }</body></html>` } );
	return JSON.parse( await readFrame( page ) );
}

test.describe( 'collector.js', () => {
	test.beforeAll( () => lab( 'on' ) );
	test.afterAll( () => lab( 'off' ) );

	test.beforeEach( async ( { page } ) => {
		await page.goto( '/lab-host/' );
		await page.addScriptTag( { path: COLLECTOR } );
	} );

	test( 'reads the stable page at the desktop width', async ( { page } ) => {
		const capture = await collectLab( page, '/lab-stable/', 1280 );
		expect( capture.docW ).toBe( 1280 );
		expect( capture.els ).toHaveLength( 12 );
		expect( capture.truncated ).toBe( false );
		expect( capture.errors ).toEqual( [] );
		expect( capture.failed ).toEqual( [] );
		const h1 = capture.els.find( ( part ) => part.k === 'main#content[1]>h1[1]' );
		expect( h1?.tx ).toBe( 'The visual lab' );
		expect( h1?.fs ).toBe( 24 );
		for ( const [ i, part ] of capture.els.entries() ) {
			expect( part.p ).toBeLessThan( i );
		}
	} );

	test( 'the two columns stack at the phone width', async ( { page } ) => {
		const columns = ( capture: Capture ) => capture.els.filter( ( part ) => /col-[ab]\[1\]$/.test( part.k ) );
		const phone = await collectLab( page, '/lab-stable/', 390 );
		expect( phone.docW ).toBe( 390 );
		const [ a1, b1 ] = columns( phone );
		expect( a1.x ).toBe( b1.x );
		const desktop = await collectLab( page, '/lab-stable/', 1280 );
		const [ a2, b2 ] = columns( desktop );
		expect( a2.x ).not.toBe( b2.x );
	} );

	test( 'stops at 1,500 parts', async ( { page } ) => {
		const capture = await collectLab( page, '/lab-big/', 1280 );
		expect( capture.els ).toHaveLength( 1500 );
		expect( capture.truncated ).toBe( true );
	} );

	test( 'drops parts from the end to fit the byte limit', async ( { page } ) => {
		await openFrame( page, 1280, { src: '/lab-big/' } );
		const json = await readFrame( page, { maxBytes: 20000 } );
		const capture: Capture = JSON.parse( json );
		expect( Buffer.byteLength( json, 'utf8' ) ).toBeLessThanOrEqual( 20000 );
		expect( capture.truncated ).toBe( true );
		expect( capture.els.length ).toBeGreaterThan( 0 );
		for ( const [ i, part ] of capture.els.entries() ) {
			expect( part.p ).toBeLessThan( i );
		}
	} );

	test( 'records a hidden section with its box, and reads the same twice', async ( { page } ) => {
		const first = await collectLab( page, '/lab-reveal/', 1280 );
		const section = first.els.find( ( part ) => part.k.endsWith( 'section#reveal[1]' ) );
		expect( section?.op ).toBe( 0 );
		expect( section?.h ).toBe( 200 );
		expect( section?.y ).toBeGreaterThan( 0 );
		const second = await collectLab( page, '/lab-reveal/', 1280 );
		expect( second.els.map( ( { k, x, y, w, h } ) => [ k, x, y, w, h ] ) ).toEqual(
			first.els.map( ( { k, x, y, w, h } ) => [ k, x, y, w, h ] )
		);
	} );

	test( 'an id with digits gives a key from the classes', async ( { page } ) => {
		const capture = await collectHtml( page, '<div id="box42" class="card" style="height:10px"></div>' );
		expect( capture.els.map( ( part ) => part.k ) ).toEqual( [ 'div.card[1]' ] );
	} );

	test( 'a key takes the first two digit-free classes in alphabetical order', async ( { page } ) => {
		const capture = await collectHtml( page, '<div class="zeta col9 alpha beta" style="height:10px"></div>' );
		expect( capture.els.map( ( part ) => part.k ) ).toEqual( [ 'div.alpha.beta[1]' ] );
	} );

	test( 'identical siblings end [1] and [2]', async ( { page } ) => {
		const capture = await collectHtml( page, '<p class="same">One</p><p class="same">Two</p>' );
		expect( capture.els.map( ( part ) => part.k ) ).toEqual( [ 'p.same[1]', 'p.same[2]' ] );
	} );

	test( 'a long key keeps its last 300 characters and a clash gets ~2', async ( { page } ) => {
		const deep = ( cls: string ) =>
			`<div class="${ cls }">` + '<div class="deepdeepdeepdeep" style="padding-top:1px">'.repeat( 30 ) + 'x' + '</div>'.repeat( 31 );
		const capture = await collectHtml( page, deep( 'one' ) + deep( 'two' ) );
		const keys = capture.els.map( ( part ) => part.k );
		expect( new Set( keys ).size ).toBe( keys.length );
		expect( keys.some( ( key ) => key.length === 300 ) ).toBe( true );
		expect( keys.some( ( key ) => key.length === 302 && key.endsWith( '~2' ) ) ).toBe( true );
	} );

	test( 'never reads a form field value', async ( { page } ) => {
		await openFrame( page, 800, { srcdoc: '<!DOCTYPE html><body><input id="field" type="text"><textarea>secret</textarea>' } );
		await page.evaluate( () => {
			const frame = document.getElementById( 'perfvrt-frame' ) as HTMLIFrameElement;
			( frame.contentDocument?.getElementById( 'field' ) as HTMLInputElement ).value = 'typed secret';
		} );
		const json = await readFrame( page );
		const capture: Capture = JSON.parse( json );
		expect( capture.els.length ).toBeGreaterThanOrEqual( 2 );
		expect( capture.els.every( ( part ) => part.tx === undefined && part.tl === undefined ) ).toBe( true );
		expect( json ).not.toContain( 'secret' );
	} );

	test( 'children of a display: none element are not recorded', async ( { page } ) => {
		const capture = await collectHtml( page, '<div style="display:none"><p>Hidden</p></div><p>Shown</p>' );
		expect( capture.els.map( ( part ) => part.tx ) ).toEqual( [ 'Shown' ] );
	} );

	test( 'an svg with 5 children is one part', async ( { page } ) => {
		const rects = '<rect width="10" height="10"/>'.repeat( 5 );
		const capture = await collectHtml( page, `<svg width="100" height="100">${ rects }</svg>` );
		expect( capture.els ).toHaveLength( 1 );
		expect( capture.els[ 0 ].k ).toBe( 'svg[1]' );
	} );

	test( 'makes no request', async ( { page } ) => {
		await openFrame( page, 1280, { src: '/lab-stable/' } );
		const log = requestLog( page );
		await readFrame( page );
		expect( log ).toEqual( [] );
	} );
} );
