/**
 * REST helpers for byebyebuilder/v1 (cookie auth, wp_rest nonce via core apiFetch).
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const BASE = '/byebyebuilder/v1';

export const get = ( path, query = {} ) =>
	apiFetch( { path: addQueryArgs( BASE + path, query ) } );

export const post = ( path, data = {} ) =>
	apiFetch( { path: BASE + path, method: 'POST', data } );

/**
 * Download URL of a scan export (streamed by the server).
 *
 * @param {number} scanId Scan run ID.
 * @param {string} format csv or json.
 * @return {string} URL.
 */
export const exportUrl = ( scanId, format ) => {
	const settings = window.byebyebuilderSettings || {};
	return addQueryArgs( `${ settings.exportBase }${ scanId }/export`, {
		format,
		_wpnonce: settings.restNonce,
	} );
};

/**
 * Message of a failed request.
 *
 * @param {Object} error apiFetch error.
 * @return {string} Message.
 */
export const errorMessage = ( error ) =>
	( error && error.message ) || String( error );
