/**
 * Downloads the WordPress releases the parity gate validates against and
 * extracts only what it needs (wp-includes/js/dist + script-loader-packages).
 * Cached in .cache/wp/<version>. Dev tooling only, never shipped.
 */
import { existsSync, mkdirSync, writeFileSync, rmSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

export const PLUGIN_ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '../..' );
export const CACHE_DIR = join( PLUGIN_ROOT, '.cache/wp' );

/** WordPress branches the plugin supports (§15 parity matrix). */
export const BRANCHES = [ '6.6', '6.7', '6.8', '6.9', '7.0', '7.1' ];

async function latestPatch( branch ) {
	const res = await fetch( 'https://api.wordpress.org/core/stable-check/1.0/' );
	const all = Object.keys( await res.json() );
	const matching = all
		.filter( ( v ) => v === branch || v.startsWith( branch + '.' ) )
		.sort( ( a, b ) => a.localeCompare( b, undefined, { numeric: true } ) );
	if ( ! matching.length ) {
		throw new Error( `No release found for ${ branch }` );
	}
	return matching[ matching.length - 1 ];
}

/**
 * Returns the extracted root (containing wp-includes/) for a branch.
 */
export async function ensureWp( branch ) {
	const root = join( CACHE_DIR, branch );
	const marker = join( root, 'VERSION' );
	if ( existsSync( marker ) ) {
		return root;
	}
	const version = await latestPatch( branch );
	mkdirSync( root, { recursive: true } );
	const zip = join( CACHE_DIR, `wordpress-${ version }.zip` );
	if ( ! existsSync( zip ) ) {
		process.stderr.write( `Downloading WordPress ${ version }…\n` );
		const res = await fetch( `https://wordpress.org/wordpress-${ version }.zip` );
		if ( ! res.ok ) {
			throw new Error( `Download failed: ${ res.status }` );
		}
		writeFileSync( zip, Buffer.from( await res.arrayBuffer() ) );
	}
	const staging = join( CACHE_DIR, `staging-${ branch }` );
	rmSync( staging, { recursive: true, force: true } );
	execFileSync( 'unzip', [
		'-q', zip,
		'wordpress/wp-includes/js/dist/*',
		'wordpress/wp-includes/assets/*',
		'-d', staging,
	] );
	rmSync( root, { recursive: true, force: true } );
	execFileSync( 'mv', [ join( staging, 'wordpress' ), root ] );
	rmSync( staging, { recursive: true, force: true } );
	writeFileSync( marker, version );
	return root;
}

const isMain = process.argv[ 1 ] === fileURLToPath( import.meta.url );
if ( isMain ) {
	for ( const branch of BRANCHES ) {
		const root = await ensureWp( branch );
		console.log( branch, '→', root );
	}
}
