import type { Page } from '@playwright/test';
import { testsCli, wpCli } from './debug-log';

// The visual lab (SPEC §12): fixed pages from tests/fixtures/visual-lab, switched on for a spec and off in teardown.
const FIXTURES = 'wp-content/plugins/performant-visual-regression-testing/tests/fixtures/visual-lab';
const LOADER = 'wp-content/mu-plugins/perfvrt-visual-lab.php';
const LAB_PLUGIN = 'wp-content/plugins/vrtlab-plugin';

/** `on` copies the one-line loader into mu-plugins; `off` removes it, the lab plugin and the lab's options. */
export function lab( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/loader.php ${ LOADER }` );
		return;
	}
	testsCli( `rm -f ${ LOADER }` );
	removeLabPlugin();
	wpCli( 'option delete vrtlab_break' );
	wpCli( 'option delete vrtlab_posts' );
	wpCli( 'option delete vrtlab_reject' );
	wpCli( 'option delete vrtlab_gone' );
	wpCli( 'option delete vrtlab_timeouts' );
}

/** The lab switch: none, gone, shift, css, error, image, text, nudge, nudge3 or 500. */
export function setBreak( value: string ): void {
	if ( ! /^[a-z0-9]+$/.test( value ) ) {
		throw new Error( `Not a lab switch value: ${ value }` );
	}
	wpCli( `option update vrtlab_break ${ value }` );
}

/** The lab's waits for the runner, in seconds: `{ load: 2 }`. An empty object puts the defaults back. */
export function setTimeouts( timeouts: Partial< Record< 'precheck' | 'load' | 'settle', number > > ): void {
	if ( Object.keys( timeouts ).length === 0 ) {
		wpCli( 'option delete vrtlab_timeouts' );
		return;
	}
	const pairs = Object.entries( timeouts ).map( ( [ name, seconds ] ) => {
		if ( ! /^(precheck|load|settle)$/.test( name ) || ! Number.isInteger( seconds ) ) {
			throw new Error( `Not a timeout: ${ name }` );
		}
		return `"${ name }"=>${ seconds }`;
	} );
	wpCli( `eval 'update_option( "vrtlab_timeouts", array( ${ pairs.join( ',' ) } ) );'` );
}

/** The lab clock: makes the active run `minutes` older, so its expiry can be tested. */
export function moveClock( minutes: number ): void {
	const seconds = Math.trunc( minutes * 60 );
	wpCli(
		`eval '$run = get_option( "perfvrt_run" ); if ( is_array( $run ) ) { $run["started"] -= ${ seconds }; $run["last"] -= ${ seconds }; update_option( "perfvrt_run", $run ); }'`
	);
}

/** Install the lab plugin with this version header, and activate it. */
export function setLabPluginVersion( version: string ): void {
	if ( ! /^\d+\.\d+\.\d+$/.test( version ) ) {
		throw new Error( `Not a version: ${ version }` );
	}
	testsCli(
		`mkdir -p ${ LAB_PLUGIN } && sed 's/^ \\* Version: .*/ * Version: ${ version }/' ${ FIXTURES }/lab-plugin/lab-plugin.php > ${ LAB_PLUGIN }/vrtlab-plugin.php`
	);
	wpCli( 'plugin activate vrtlab-plugin' );
}

function removeLabPlugin(): void {
	wpCli( 'plugin deactivate vrtlab-plugin' );
	testsCli( `rm -rf ${ LAB_PLUGIN }` );
}

/** Every request the browser makes on this page, as `METHOD url`, in order. */
export function requestLog( page: Page ): string[] {
	const log: string[] = [];
	page.on( 'request', ( request ) => log.push( `${ request.method() } ${ request.url() }` ) );
	return log;
}
