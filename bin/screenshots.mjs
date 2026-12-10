// Design-review screenshots: Home, Services, Contact, 404 and every state of
// the Track page, at 360, 768 and 1280 px. Usage:
//   node bin/screenshots.mjs <base-url> <out-dir> "<CODE last4 status>"...
// Each ticket argument is one line of bin/seed-local.sh output (or the live
// equivalent); one ticket per status is enough.
// RESET_CMD (optional, local only) runs before each lookup so the 5-per-10-minute
// rate limit does not trip during a run, e.g.
//   RESET_CMD="npx wp-env run cli wp transient delete --all"
import { chromium } from 'playwright';
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const [ base, out, ...ticketArgs ] = process.argv.slice( 2 );
if ( ! base || ! out ) {
	console.error( 'usage: node bin/screenshots.mjs <base-url> <out-dir> "CODE last4 status"...' );
	process.exit( 1 );
}
mkdirSync( out, { recursive: true } );

const byStatus = {};
for ( const line of ticketArgs ) {
	const [ code, last4, status ] = line.trim().split( /\s+/ );
	byStatus[ status ] ??= { code, last4 };
}

const widths = [ 360, 768, 1280 ];
const browser = await chromium.launch();
const shots = [];

async function shot( page, name, width ) {
	const file = `${ out }/${ name }-${ width }.png`;
	await page.screenshot( { path: file, fullPage: true } );
	shots.push( file );
}

for ( const width of widths ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, deviceScaleFactor: 1 } );
	const page = await context.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	// The 404 page and the no-match lookup answer 404 on purpose; only other errors count.
	page.on( 'console', ( m ) => m.type() === 'error' && ! /status of 404/.test( m.text() ) && errors.push( m.text() ) );
	page.on( 'response', ( r ) => r.status() === 404 && ! /no-such-page|fennimore\/v1\/lookup/.test( r.url() ) && errors.push( `404 ${ r.url() }` ) );

	for ( const [ name, path ] of [ [ 'home', '/' ], [ 'services', '/services/' ], [ 'contact', '/contact/' ], [ '404', '/no-such-page/' ] ] ) {
		await page.goto( base + path, { waitUntil: 'networkidle' } );
		await shot( page, name, width );
	}

	const track = async () => page.goto( base + '/track-my-repair/', { waitUntil: 'networkidle' } );
	const fill = async ( code, last4 ) => {
		if ( process.env.RESET_CMD ) {
			execSync( process.env.RESET_CMD, { stdio: 'ignore' } );
		}
		await page.fill( '#frr-code', code );
		await page.fill( '#frr-last4', last4 );
		await page.click( '.frr-lookup__submit' );
	};

	await track();
	await shot( page, 'track-empty', width );

	// Form errors in plain language: submit with nothing filled in.
	await page.click( '.frr-lookup__submit' );
	await shot( page, 'track-form-errors', width );

	// Loading: hold the request open until the screenshot is taken.
	await track();
	let release;
	await page.route( '**/fennimore/v1/lookup', async ( route ) => {
		await new Promise( ( r ) => ( release = r ) );
		await route.continue();
	} );
	await fill( 'FR-ZZZZ-ZZZZ', '0000' );
	await page.waitForSelector( '.frr-lookup__loading' );
	await shot( page, 'track-loading', width );
	release();
	await page.waitForSelector( '.frr-notice' );
	await page.unroute( '**/fennimore/v1/lookup' );
	await shot( page, 'track-no-match', width );

	for ( const [ status, t ] of Object.entries( byStatus ) ) {
		await track();
		await fill( t.code, t.last4 );
		await page.waitForSelector( '.frr-ticket' );
		await shot( page, `track-${ status }`, width );
		if ( width === 1280 && status === 'ready' ) {
			await page.emulateMedia( { media: 'print' } );
			await shot( page, 'track-ready-print', width );
			await page.emulateMedia( { media: 'screen' } );
		}
	}

	if ( errors.length ) {
		console.error( `JS errors at ${ width }px:\n  ${ [ ...new Set( errors ) ].join( '\n  ' ) }` );
		process.exitCode = 1;
	}
	await context.close();
}

await browser.close();
console.log( `${ shots.length } screenshots in ${ out }` );
