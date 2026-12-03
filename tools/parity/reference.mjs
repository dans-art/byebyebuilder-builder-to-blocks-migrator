/**
 * Prints the editor's own serialization of a block tree, per WP branch.
 * Usage: node tools/parity/reference.mjs '<json>' [branch…]
 * JSON: [ { "name": "core/heading", "attributes": {}, "innerBlocks": [] } ]
 * Dev helper for writing BlockMarkup classes; never shipped.
 */
import { ensureWp, BRANCHES } from './fetch-wp.mjs';
import { createWpEnv } from './wp-env.mjs';

const tree = JSON.parse( process.argv[ 2 ] );
const branches = process.argv.length > 3 ? process.argv.slice( 3 ) : BRANCHES;

for ( const branch of branches ) {
	const env = createWpEnv( await ensureWp( branch ) );
	const build = ( spec ) =>
		env.wp.blocks.createBlock( spec.name, spec.attributes ?? {}, ( spec.innerBlocks ?? [] ).map( build ) );
	try {
		console.log( `--- ${ branch }\n` + env.wp.blocks.serialize( tree.map( build ) ) );
	} catch ( e ) {
		console.log( `--- ${ branch }\nERROR ${ e.message }` );
	}
	env.window.close();
}
process.exit( 0 );
