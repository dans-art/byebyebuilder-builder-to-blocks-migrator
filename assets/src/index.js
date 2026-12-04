/**
 * Mounts the wizard on Tools → ByeByeBuilder.
 */
import { createRoot } from '@wordpress/element';
import '@wordpress/dataviews/build-style/style.css';
import './style.css';
import App from './App.js';

const root = document.getElementById( 'byebyebuilder-app' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
