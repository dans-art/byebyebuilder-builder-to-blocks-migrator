/**
 * Welcome screen (D62). Page::welcome() renders the same markup on the server,
 * so the screen shows before this script loads.
 */
import { Button } from '@wordpress/components';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export default function Welcome( { onNext } ) {
	const settings = window.byebyebuilderSettings || {};
	// The large logo replaces the small one above the app while this screen shows.
	useEffect( () => {
		const wrap = document.querySelector( '.byebyebuilder-wrap' );
		if ( ! wrap ) {
			return undefined;
		}
		wrap.classList.add( 'byebyebuilder-welcome-active' );
		return () => wrap.classList.remove( 'byebyebuilder-welcome-active' );
	}, [] );
	return (
		<div className="byebyebuilder-welcome">
			{ settings.logoUrl && (
				<img src={ settings.logoUrl } alt="" width="360" height="64" />
			) }
			<h2 className="byebyebuilder-welcome__title">
				{ __( 'Let’s make a change', 'byebyebuilder' ) }
			</h2>
			<Button __next40pxDefaultSize variant="primary" onClick={ onNext }>
				{ __( 'Continue', 'byebyebuilder' ) }
			</Button>
		</div>
	);
}
