/**
 * Dark mode for the ByeByeBuilder screen. The choice is stored in this
 * browser only (localStorage), so nothing is saved on the site. Without a
 * stored choice the screen follows the system setting.
 */
import { ToggleControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const STORAGE_KEY = 'byebyebuilder-color-scheme';
const BODY_CLASS = 'byebyebuilder-dark';

/**
 * Stored choice, else the system preference.
 *
 * @return {boolean} Whether dark mode is on.
 */
export const prefersDark = () => {
	let stored = null;
	try {
		stored = window.localStorage.getItem( STORAGE_KEY );
	} catch {
		// Storage can be blocked; fall back to the system setting.
	}
	if ( stored === 'dark' || stored === 'light' ) {
		return stored === 'dark';
	}
	const query = window.matchMedia
		? window.matchMedia( '(prefers-color-scheme: dark)' )
		: null;
	return Boolean( query ) && query.matches;
};

/**
 * Sets the body class that the dark styles hang on.
 *
 * @param {boolean} isDark Whether dark mode is on.
 */
export const applyColorScheme = ( isDark ) => {
	document.body.classList.toggle( BODY_CLASS, isDark );
};

export default function ColorSchemeToggle() {
	const [ isDark, setIsDark ] = useState( prefersDark );

	useEffect( () => applyColorScheme( isDark ), [ isDark ] );

	const change = ( checked ) => {
		setIsDark( checked );
		try {
			window.localStorage.setItem(
				STORAGE_KEY,
				checked ? 'dark' : 'light'
			);
		} catch {
			// Not stored; the choice lasts until the page is reloaded.
		}
	};

	return (
		<div className="byebyebuilder-color-scheme">
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Dark mode',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
				checked={ isDark }
				onChange={ change }
			/>
		</div>
	);
}
