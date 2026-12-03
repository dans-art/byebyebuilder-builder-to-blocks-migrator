/**
 * Loads a WordPress release's own block library (wp-includes/js/dist) into a
 * jsdom window, so block markup can be validated exactly like the editor of
 * that release does. Dev tooling only, never shipped.
 */
import { readFileSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { join } from 'node:path';
import { JSDOM, VirtualConsole } from 'jsdom';

const VENDOR = {
	react: 'react',
	'react-dom': 'react-dom',
	'react-jsx-runtime': 'react-jsx-runtime',
	lodash: 'lodash',
	moment: 'moment',
	'wp-polyfill': 'wp-polyfill',
	'regenerator-runtime': 'regenerator-runtime',
};

/** Vendor scripts are not in script-loader-packages; their deps live in script-loader.php. */
const VENDOR_DEPS = {
	'react-dom': [ 'react' ],
	'react-jsx-runtime': [ 'react' ],
};

function readPackages( wpRoot ) {
	const candidates = [ 'script-loader-packages.php', 'script-loader-packages.min.php' ];
	const file = candidates
		.map( ( name ) => join( wpRoot, 'wp-includes/assets', name ) )
		.find( ( path ) => existsSync( path ) );
	if ( ! file ) {
		throw new Error( `No script-loader-packages.php in ${ wpRoot }` );
	}
	const php = `echo json_encode( include $argv[1] );`;
	return JSON.parse( execFileSync( 'php', [ '-r', php, file ] ).toString() );
}

function resolveOrder( packages, entry ) {
	const order = [];
	const seen = new Set();
	const visit = ( handle ) => {
		if ( seen.has( handle ) ) {
			return;
		}
		seen.add( handle );
		const key = handle.replace( /^wp-/, '' ) + '.js';
		const deps = packages[ key ]?.dependencies ?? VENDOR_DEPS[ handle ] ?? [];
		deps.forEach( visit );
		order.push( handle );
	};
	visit( entry );
	return order;
}

function scriptPath( wpRoot, handle ) {
	const dist = join( wpRoot, 'wp-includes/js/dist' );
	if ( VENDOR[ handle ] ) {
		return join( dist, 'vendor', VENDOR[ handle ] + '.min.js' );
	}
	return join( dist, handle.replace( /^wp-/, '' ) + '.min.js' );
}

export function createWpEnv( wpRoot ) {
	const packages = readPackages( wpRoot );
	const order = resolveOrder( packages, 'wp-block-library' );
	const virtualConsole = new VirtualConsole();
	const errors = [];
	virtualConsole.on( 'jsdomError', ( e ) => {
		// jsdom's CSS parser is stricter than browsers; harmless here.
		if ( ! String( e.message ).includes( 'Could not parse CSS' ) ) {
			errors.push( e.message );
		}
	} );

	const dom = new JSDOM( '<!DOCTYPE html><html><head></head><body></body></html>', {
		runScripts: 'dangerously',
		pretendToBeVisual: true,
		url: 'https://example.test/wp-admin/',
		virtualConsole,
	} );
	const { window } = dom;
	window.matchMedia ??= () => ( {
		matches: false,
		addListener() {},
		removeListener() {},
		addEventListener() {},
		removeEventListener() {},
	} );
	class NoopObserver {
		observe() {}
		unobserve() {}
		disconnect() {}
	}
	window.ResizeObserver ??= NoopObserver;
	window.IntersectionObserver ??= NoopObserver;
	// Node globals jsdom does not provide.
	for ( const name of [ 'TextEncoder', 'TextDecoder', 'structuredClone', 'crypto', 'MessageChannel' ] ) {
		if ( ! window[ name ] && globalThis[ name ] ) {
			Object.defineProperty( window, name, { value: globalThis[ name ], configurable: true, writable: true } );
		}
	}
	window.wpApiSettings = { root: '/wp-json/', nonce: 'x' };
	window.userSettings = { uid: 1 };

	for ( const handle of order ) {
		const path = scriptPath( wpRoot, handle );
		if ( ! existsSync( path ) ) {
			continue;
		}
		// A <script> element runs the bundle as a classic global script, so
		// top-level `var` globals (e.g. ReactJSXRuntime) land on window even
		// though the bundles start with "use strict".
		const before = errors.length;
		const script = window.document.createElement( 'script' );
		script.textContent = readFileSync( path, 'utf8' );
		window.document.head.appendChild( script );
		if ( errors.length > before ) {
			throw new Error( `Loading ${ handle } failed: ${ errors[ before ] }` );
		}
	}
	if ( ! window.wp?.blockLibrary ) {
		throw new Error( 'Block library did not load: ' + errors.join( '; ' ) );
	}
	window.wp.blockLibrary.registerCoreBlocks();
	return { window, wp: window.wp, errors };
}
