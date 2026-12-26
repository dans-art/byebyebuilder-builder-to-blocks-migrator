/**
 * Target theme / New theme.
 */
import {
	ExternalLink,
	Notice,
	RadioControl,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { errorMessage, get } from '../api.js';
import StepCard from '../components/StepCard.js';

const themeDescription = ( theme ) => {
	const parts = [
		theme.block_theme
			? __( 'Block theme', 'byebyebuilder-builder-to-blocks-migrator' )
			: __( 'Classic theme', 'byebyebuilder-builder-to-blocks-migrator' ),
	];
	if ( theme.default ) {
		parts.push(
			__( 'recommended', 'byebyebuilder-builder-to-blocks-migrator' )
		);
	}
	if ( theme.active ) {
		parts.push(
			__( 'active now', 'byebyebuilder-builder-to-blocks-migrator' )
		);
	}
	return parts.join( ', ' );
};

export default function Theme( { mode, theme, setTheme, onBack, onNext } ) {
	const activates = mode === 'removal';
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		get( '/themes' )
			.then( ( response ) => {
				setData( response );
				if ( ! theme ) {
					setTheme( response.default );
				}
			} )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );
	const themes = data ? data.themes : [];
	const chosen = themes.find( ( item ) => item.stylesheet === theme );
	const hasBlockTheme = themes.some( ( item ) => item.block_theme );
	const isClassic = Boolean( chosen ) && ! chosen.block_theme;
	return (
		<StepCard onBack={ onBack } onNext={ onNext } nextDisabled={ ! chosen }>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! data && ! error && <Spinner /> }
			{ data && ! hasBlockTheme && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'No block theme is installed.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }{ ' ' }
					<ExternalLink href={ data.install_url }>
						{ __(
							'Add a block theme',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</ExternalLink>
				</Notice>
			) }
			{ isClassic && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'With a classic theme, theme templates and fonts are only reported, not created. A block theme is recommended.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ data && (
				<RadioControl
					label={
						activates
							? __(
									'Select the theme to apply after the conversion',
									'byebyebuilder-builder-to-blocks-migrator'
								)
							: __(
									'Target theme',
									'byebyebuilder-builder-to-blocks-migrator'
								)
					}
					selected={ theme }
					options={ themes.map( ( item ) => ( {
						value: item.stylesheet,
						label: `${ item.name } ${ item.version }`,
						description: themeDescription( item ),
					} ) ) }
					onChange={ setTheme }
				/>
			) }
		</StepCard>
	);
}
