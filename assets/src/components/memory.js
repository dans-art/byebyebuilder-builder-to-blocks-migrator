/**
 * Wizard memory: the choices made so far, so a reload lands on the same step
 * with the same settings. Kept in the browser tab only (sessionStorage), so
 * nothing is saved on the site and it ends with the tab. The scan report is
 * not stored, only its run ID; it is fetched again on reload.
 */

const STORAGE_KEY = 'byebyebuilder-wizard';

/**
 * Steps a reload can come back to. Runs and later phases are reopened from
 * the server instead (active run, `run` in the address bar).
 */
const NOT_RESUMABLE = [
	'welcome',
	'run',
	'review',
	'freeze',
	'finalise',
	'cleanup',
];

/**
 * Whether a reload can come back to a step.
 *
 * @param {string} step Step ID.
 * @return {boolean} Resumable.
 */
export const isResumable = ( step ) => ! NOT_RESUMABLE.includes( step );

/**
 * Whether this page load is a reload. Opening the wizard again from the menu
 * or a link (e.g. after activating the plugin) starts on the welcome screen.
 *
 * @return {boolean} Reloaded.
 */
const isReload = () => {
	const entries = window.performance?.getEntriesByType?.( 'navigation' );
	const navigation = entries && entries.length ? entries[ 0 ] : null;
	return Boolean( navigation ) && navigation.type === 'reload';
};

/**
 * Saved wizard state, or null. Only a reload comes back to it; any other
 * visit forgets it.
 *
 * @return {Object|null} State.
 */
export const loadWizard = () => {
	if ( ! isReload() ) {
		forgetWizard();
		return null;
	}
	try {
		const raw = window.sessionStorage.getItem( STORAGE_KEY );
		const data = raw ? JSON.parse( raw ) : null;
		const isObject = Boolean( data ) && typeof data === 'object';
		return isObject ? data : null;
	} catch {
		return null;
	}
};

/**
 * Saves the wizard state.
 *
 * @param {Object} data State.
 */
export const saveWizard = ( data ) => {
	try {
		window.sessionStorage.setItem( STORAGE_KEY, JSON.stringify( data ) );
	} catch {
		// Storage full or blocked: the wizard just starts over on reload.
	}
};

/**
 * Forgets the wizard state (restart, or a run was started).
 */
export const forgetWizard = () => {
	try {
		window.sessionStorage.removeItem( STORAGE_KEY );
	} catch {
		// Nothing stored.
	}
};
