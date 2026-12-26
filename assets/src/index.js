/**
 * Mounts the wizard on Tools → ByeByeBuilder.
 */
import { createRoot } from '@wordpress/element';
import '@wordpress/dataviews/build-style/style.css';
import './style.css';
import App from './App.js';
import { applyColorScheme, prefersDark } from './components/ColorScheme.js';
import './dark/style.css';

// Before the first render, so the screen does not flash light.
applyColorScheme( prefersDark() );

const root = document.getElementById( 'byebyebuilder-app' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
