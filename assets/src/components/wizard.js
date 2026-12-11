/**
 * Wizard context: the steps of the chosen mode (D60) and the current one.
 */
import { createContext } from '@wordpress/element';

export const WizardContext = createContext( {
	steps: [],
	current: '',
	mode: 'convert',
} );
