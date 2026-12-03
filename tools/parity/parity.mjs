/**
 * Block-markup parity gate (§3, §15).
 *
 * For every WordPress branch, loads that release's own block library and
 * validates each PHP-built fixture snapshot the way the editor does:
 *   FAIL – block invalid, unknown (core/missing) or parsed as classic content;
 *   WARN – valid, but the editor would write different markup on save;
 *   PASS – editor re-serializes the markup byte for byte (comment attribute
 *          order ignored).
 * Exit code 1 when any fixture fails. Dev tooling only, never shipped.
 *
 * Usage: npm run parity [-- --branch=7.1] [-- --verbose]
 *        npm run parity -- --corpus=<file.json> --branch=7.1
 *   Corpus mode validates converted real content (id → markup, written by
 *   `wp eval-file tools/build-corpus.php`) instead of the fixture snapshots.
 */
import { readFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { ensureWp, BRANCHES, PLUGIN_ROOT } from './fetch-wp.mjs';
import { createWpEnv } from './wp-env.mjs';

const args = process.argv.slice( 2 );
const verbose = args.includes( '--verbose' );
const only = args.find( ( a ) => a.startsWith( '--branch=' ) )?.slice( 9 );
const corpus = args.find( ( a ) => a.startsWith( '--corpus=' ) )?.slice( 9 );
const branches = only ? [ only ] : BRANCHES;
const MIN_FIXTURES = 60;
if ( corpus && ! only ) {
	console.error( '--corpus needs --branch=<the WordPress branch the corpus was converted for>' );
	process.exit( 1 );
}

/** Sorts the JSON in block comments so attribute order does not count. */
function normalizeComments( markup ) {
	return markup.replace( /<!-- (\/?)wp:([a-z0-9/-]+) (\{.*?\}) (\/?)-->/g, ( match, close, name, json, selfClose ) => {
		try {
			const sorted = JSON.stringify( sortKeys( JSON.parse( json ) ) );
			return `<!-- ${ close }wp:${ name } ${ sorted } ${ selfClose }-->`;
		} catch {
			return match;
		}
	} );
}

function sortKeys( value ) {
	if ( Array.isArray( value ) ) {
		return value.map( sortKeys );
	}
	if ( value && typeof value === 'object' ) {
		return Object.fromEntries( Object.keys( value ).sort().map( ( k ) => [ k, sortKeys( value[ k ] ) ] ) );
	}
	return value;
}

/** Context around the first differing character of two strings. */
function firstDifference( a, b ) {
	let i = 0;
	while ( i < a.length && a[ i ] === b[ i ] ) {
		i++;
	}
	const from = Math.max( 0, i - 120 );
	const show = ( text ) => text.slice( from, i + 120 ).replace( /\n/g, '⏎' );
	return `php:    …${ show( a ) }…\n       editor: …${ show( b ) }…`;
}

function collectProblems( blocks, path = '' ) {
	const problems = [];
	blocks.forEach( ( block, index ) => {
		const here = `${ path }/${ index }:${ block.name }`;
		if ( block.name === 'core/missing' || block.name === 'core/freeform' ) {
			problems.push( `${ here } parsed as ${ block.name }` );
		}
		if ( ! block.isValid ) {
			const issues = ( block.validationIssues ?? [] )
				.map( ( issue ) => issue.args?.slice( 1 ).map( String ).join( ' | ' ) )
				.join( ' ; ' );
			problems.push( `${ here } invalid: ${ issues }` );
		}
		problems.push( ...collectProblems( block.innerBlocks ?? [], here ) );
	} );
	return problems;
}

let failed = 0;
let warned = 0;
let checked = 0;
const fixtureIds = new Set();

for ( const branch of branches ) {
	const file = corpus ?? join( PLUGIN_ROOT, `tests/fixtures/snapshots/blocks-${ branch }.json` );
	if ( ! existsSync( file ) ) {
		console.error( `✗ ${ branch }: ${ file } not found. Run: composer fixtures` );
		failed++;
		continue;
	}
	const fixtures = JSON.parse( readFileSync( file, 'utf8' ) );
	const root = await ensureWp( branch );
	const version = readFileSync( join( root, 'VERSION' ), 'utf8' ).trim();
	const env = createWpEnv( root );
	// Silence the editor's own validation logging; issues are read from the blocks.
	env.window.console.error = () => {};
	env.window.console.warn = () => {};
	env.window.console.info = () => {};
	let branchFail = 0;
	let branchWarn = 0;

	for ( const [ id, markup ] of Object.entries( fixtures ) ) {
		fixtureIds.add( id );
		checked++;
		const parsed = env.wp.blocks.parse( markup );
		const problems = collectProblems( parsed );
		if ( problems.length ) {
			branchFail++;
			console.log( `  FAIL ${ branch } ${ id }\n       ${ problems.join( '\n       ' ) }` );
			continue;
		}
		const resaved = env.wp.blocks.serialize( parsed );
		if ( normalizeComments( resaved ) !== normalizeComments( markup ) ) {
			branchWarn++;
			console.log( `  WARN ${ branch } ${ id } (valid, editor would re-save differently)` );
			if ( verbose && corpus ) {
				console.log( `       ${ firstDifference( normalizeComments( markup ), normalizeComments( resaved ) ) }` );
			} else if ( verbose ) {
				console.log( `       php:    ${ markup.replace( /\n/g, '⏎' ) }\n       editor: ${ resaved.replace( /\n/g, '⏎' ) }` );
			}
		}
	}
	env.window.close();
	failed += branchFail;
	warned += branchWarn;
	const count = Object.keys( fixtures ).length;
	const mark = branchFail ? '✗' : '✓';
	console.log( `${ mark } WordPress ${ version }: ${ count } fixtures, ${ branchFail } failed, ${ branchWarn } warnings` );
}

console.log( `\n${ fixtureIds.size } distinct fixtures, ${ checked } checks, ${ failed } failed, ${ warned } warnings.` );
if ( ! only && ! corpus && fixtureIds.size < MIN_FIXTURES ) {
	console.log( `✗ Gate needs at least ${ MIN_FIXTURES } fixtures.` );
	failed++;
}
process.exit( failed ? 1 : 0 );
