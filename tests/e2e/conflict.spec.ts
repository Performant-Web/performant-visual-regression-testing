import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

// SPEC §11 and §15 questions 3 and 6: with the conflict set active, a Before and five checks of the three real pages
// (a page in a block theme, in a classic theme, and an Elementor page). Whatever the dev image lacks is skipped
// one case at a time and named in the test title; the rest still runs.
const NS = '\\Performant\\VisualRegression';
const CONFLICT_SET: Record< string, string > = {
	elementor: 'elementor',
	'litespeed-cache': 'litespeed-cache',
	wordfence: 'wordfence',
	'really-simple-ssl': 'really-simple-ssl',
};

const installed = ( kind: 'plugin' | 'theme', slug: string ): boolean => wpCli( `${ kind } is-installed ${ slug } && echo yes` ).includes( 'yes' );
const themeKind = ( slug: string ): string => wpCli( `eval 'echo wp_get_theme( "${ slug }" )->is_block_theme() ? "block" : "classic";'` ).trim();

/** The stylesheet slugs of the installed themes, as [block, classic] (undefined when the image has none). */
function themes(): { block?: string; classic?: string } {
	const slugs = wpCli( 'theme list --field=name --status=active,inactive' ).split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean );
	const found: { block?: string; classic?: string } = {};
	for ( const slug of slugs ) {
		const kind = themeKind( slug );
		if ( kind === 'block' ) {
			found.block ??= slug;
		} else if ( kind === 'classic' ) {
			found.classic ??= slug;
		}
	}
	return found;
}

/** Create a published page; an Elementor page carries Elementor's own data. Returns its path and ID. */
function createPage( title: string, builder: boolean ): { path: string; id: string } {
	const data = JSON.stringify( [ { id: 'a1b2c3d', elType: 'section', settings: [], elements: [ { id: 'e4f5a6b', elType: 'column', settings: { _column_size: 100 }, elements: [ { id: 'c7d8e9f', elType: 'widget', widgetType: 'heading', settings: { title: 'Real page heading' }, elements: [] } ] } ], isInner: false } ] );
	const meta = builder ? `update_post_meta( $id, "_elementor_edit_mode", "builder" ); update_post_meta( $id, "_elementor_template_type", "wp-page" ); update_post_meta( $id, "_elementor_data", wp_slash( '${ data }' ) );` : '';
	const out = wpCli( `eval '$id = wp_insert_post( array( "post_type" => "page", "post_status" => "publish", "post_title" => "${ title }", "post_content" => "Real page text. A second paragraph of real text." ) ); ${ meta } echo "PATH " . wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) . "\\n"; echo "ID " . $id;'` );
	const field = ( prefix: string ): string => out.split( '\n' ).find( ( l ) => l.startsWith( prefix ) )!.slice( prefix.length ).trim();
	return { path: field( 'PATH ' ), id: field( 'ID ' ) };
}

function watch( path: string ): void {
	wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); } ${ NS }\\Pages::add( home_url( "${ path }" ) );'` );
}

/** Stored rows of a kind as "state result diff_count" lines. */
function rows( kind: string ): string[] {
	return wpCli( `eval 'global $wpdb; foreach ( $wpdb->get_results( "SELECT * FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"${ kind }\\" ORDER BY id" ) as $r ) { echo "ROW " . $r->state . " " . $r->result . " " . $r->diff_count . "\\n"; }'` )
		.split( '\n' ).filter( ( l ) => l.startsWith( 'ROW ' ) ).map( ( l ) => l.slice( 4 ).trim() );
}

/**
 * True when a stored capture has a part whose key starts with div#wpadminbar (§15 question 3).
 * Reads each row's JSON and tests the part keys (`k`) by prefix; a bare substring match would also hit page text.
 */
function storedAdminBar(): boolean {
	const out = wpCli( `eval 'global $wpdb; $n = 0; foreach ( $wpdb->get_results( "SELECT data FROM " . ${ NS }\\Lifecycle::table() ) as $r ) { $c = json_decode( (string) $r->data, true ); foreach ( is_array( $c["els"] ?? null ) ? $c["els"] : array() as $p ) { if ( 0 === strpos( (string) ( $p["k"] ?? "" ), "div#wpadminbar" ) ) { $n++; } } } echo "BAR:" . $n;'` );
	const match = /BAR:(\d+)/.exec( out );
	if ( ! match ) {
		throw new Error( `no count from WP-CLI: ${ out }` );
	}
	return Number( match[ 1 ] ) > 0;
}

function lastCheckId(): number {
	return Number( wpCli( `eval 'global $wpdb; echo "ID " . (int) $wpdb->get_var( "SELECT MAX(id) FROM " . ${ NS }\\Lifecycle::table() . " WHERE kind = \\"check\\"" );'` ).replace( /\D/g, '' ) );
}

test.describe( 'Conflict set and the three real pages', () => {
	const activated: string[] = [];
	const created: string[] = [];
	let original = '';
	let litespeedCache = '';
	const have = themes();

	test.beforeAll( () => {
		original = wpCli( 'theme list --field=name --status=active' ).trim();
		for ( const slug of Object.values( CONFLICT_SET ) ) {
			if ( installed( 'plugin', slug ) ) {
				wpCli( `plugin activate ${ slug }` );
				activated.push( slug );
			}
		}
		if ( activated.includes( 'litespeed-cache' ) ) {
			// The page cache is on for the run; the value read here is put back in afterAll.
			litespeedCache = wpCli( 'litespeed-option get cache' ).trim();
			wpCli( 'litespeed-option set cache true' );
		}
		wpCli( 'option delete perfvrt_run' );
	} );

	test.afterAll( () => {
		if ( created.length > 0 ) {
			wpCli( `post delete ${ created.join( ' ' ) } --force` );
		}
		if ( activated.includes( 'litespeed-cache' ) && litespeedCache !== '' ) {
			wpCli( `litespeed-option set cache ${ litespeedCache }` );
		}
		for ( const slug of activated ) {
			wpCli( `plugin deactivate ${ slug }` );
		}
		if ( original ) {
			wpCli( `theme activate ${ original }` );
		}
		wpCli( 'option delete perfvrt_run' );
		wpCli( `eval 'foreach ( ${ NS }\\Pages::all() as $p ) { ${ NS }\\Pages::remove( $p["id"] ); }'` );
	} );

	const cases: { name: string; theme: () => string | undefined; builder: boolean }[] = [
		{ name: 'a page in a block theme', theme: () => have.block, builder: false },
		{ name: 'a page in a classic theme', theme: () => have.classic, builder: false },
		{ name: 'an Elementor page', theme: () => have.block, builder: true },
	];

	// SPEC §15 question 7: the tablet width on the block-theme real page, with only tablet ticked. If a check is
	// not same or text_only, 768 stays and this failure names the page layout that broke.
	test( 'a page in a block theme at the tablet width only: a Before and five checks are all same or text_only', async ( { page } ) => {
		test.setTimeout( 10 * 60_000 );
		test.skip( ! have.block, 'the dev image has no block theme (factory#292)' );
		test.skip( activated.includes( 'litespeed-cache' ), 'LiteSpeed page cache on: the Before is not_marked (the cases below)' );
		wpCli( `theme activate ${ have.block }` );
		const made = createPage( 'Conflict page tablet', false );
		created.push( made.id );
		watch( made.path );
		wpCli( 'eval \'update_option( "perfvrt_settings", array( "widths" => array( "tablet" ) ), false );\'' );
		try {
			await page.goto( OUR_SCREEN as string );
			await expect( page.getByRole( 'checkbox', { name: 'Tablet, 768 pixels' } ) ).toBeChecked();
			await page.getByRole( 'button', { name: 'Take the Before' } ).click();
			await expect( page.locator( '.perfvrt-pages' ).getByText( /Before taken/ ) ).toBeVisible( { timeout: 120_000 } );
			const before = rows( 'before' );
			expect( before.length, 'one Before row, at tablet' ).toBe( 1 );
			expect( before.every( ( r ) => r.startsWith( 'ok ' ) ), `Before of ${ made.path }: ${ before.join( ' | ' ) }` ).toBe( true );
			for ( let check = 1; check <= 5; check++ ) {
				await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
				const previous = lastCheckId();
				await page.getByRole( 'button', { name: 'Check now' } ).click();
				await expect.poll( () => lastCheckId(), { timeout: 90_000 } ).toBeGreaterThan( previous );
				await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
				const results = rows( 'check' );
				expect( results.length, `check ${ check }` ).toBeGreaterThan( 0 );
				expect( results.every( ( r ) => / (same|text_only) /.test( r ) ), `tablet layout of ${ made.path } (theme ${ have.block }) check ${ check }: ${ results.join( ' | ' ) }` ).toBe( true );
			}
		} finally {
			wpCli( 'eval \'delete_option( "perfvrt_settings" );\'' );
		}
	} );

	for ( const c of cases ) {
		// `activated` fills in beforeAll, so the page-cache decision is taken inside the test, not here.
		test( `${ c.name }: a Before and five checks are all same or text_only, never logged in (LiteSpeed page cache on: Before not_marked, no checks)`, async ( { page } ) => {
			test.setTimeout( 10 * 60_000 );
			test.skip( ! c.theme(), `the dev image has no such theme (factory#292)` );
			test.skip( c.builder && ! activated.includes( 'elementor' ), 'Elementor is not in the dev image (factory#292)' );
			// With LiteSpeed's page cache on, the Before is named `not_marked` and no checks run; the annotation says so.
			const pageCacheOn = activated.includes( 'litespeed-cache' );
			if ( pageCacheOn ) {
				test.info().annotations.push( { type: 'outcome', description: 'LiteSpeed page cache on: Before must be not_marked, checks not run' } );
			}

			wpCli( `theme activate ${ c.theme() }` );
			const made = createPage( 'Conflict page', c.builder );
			created.push( made.id );
			watch( made.path );
			await page.goto( OUR_SCREEN as string );
			await page.getByRole( 'button', { name: 'Take the Before' } ).click();
			await expect( page.locator( '.perfvrt-pages' ).getByText( pageCacheOn ? /Not marked|marker/i : /Before taken/ ) ).toBeVisible( { timeout: 120_000 } );

			const want = pageCacheOn ? 'not_marked' : 'ok';
			const before = rows( 'before' );
			expect( before.length ).toBeGreaterThan( 0 );
			expect( before.every( ( r ) => r.startsWith( `${ want } ` ) ), before.join( ' | ' ) ).toBe( true );

			if ( ! pageCacheOn ) {
				for ( let check = 1; check <= 5; check++ ) {
					await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
					const previous = lastCheckId();
					await page.getByRole( 'button', { name: 'Check now' } ).click();
					await expect.poll( () => lastCheckId(), { timeout: 90_000 } ).toBeGreaterThan( previous );
					await expect( page.getByRole( 'heading', { name: 'Checking…' } ) ).toHaveCount( 0, { timeout: 90_000 } );
					const results = rows( 'check' );
					expect( results.length, `check ${ check }` ).toBeGreaterThan( 0 );
					expect( results.every( ( r ) => / (same|text_only) /.test( r ) ), `check ${ check }: ${ results.join( ' | ' ) }` ).toBe( true );
				}
			}
			expect( storedAdminBar() ).toBe( false );
		} );
	}
} );
