/**
 * Step 2: target theme (D19).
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

const themeLabel = ( theme ) => {
	const kind = theme.block_theme
		? __( 'block theme', 'byebyebuilder' )
		: __( 'classic theme', 'byebyebuilder' );
	const tags = [ kind ];
	if ( theme.default ) {
		tags.push( __( 'recommended', 'byebyebuilder' ) );
	}
	if ( theme.active ) {
		tags.push( __( 'active', 'byebyebuilder' ) );
	}
	return `${ theme.name } ${ theme.version } (${ tags.join( ', ' ) })`;
};

export default function Theme( { theme, setTheme, onBack, onNext } ) {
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
		<StepCard
			number={ 2 }
			title={ __( 'Target theme', 'byebyebuilder' ) }
			onBack={ onBack }
			onNext={ onNext }
			nextDisabled={ ! chosen }
		>
			<p>
				{ __(
					'The theme you will use after the migration. It is used for color and font presets and theme templates; it is only activated in the final step.',
					'byebyebuilder'
				) }
			</p>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! data && ! error && <Spinner /> }
			{ data && ! hasBlockTheme && (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'No block theme is installed.', 'byebyebuilder' ) }{ ' ' }
					<ExternalLink href={ data.install_url }>
						{ __( 'Add a block theme', 'byebyebuilder' ) }
					</ExternalLink>
				</Notice>
			) }
			{ isClassic && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'With a classic theme, theme templates and fonts are only reported, not created. A block theme is recommended.',
						'byebyebuilder'
					) }
				</Notice>
			) }
			{ data && (
				<RadioControl
					label={ __( 'Theme', 'byebyebuilder' ) }
					selected={ theme }
					options={ themes.map( ( item ) => ( {
						value: item.stylesheet,
						label: themeLabel( item ),
					} ) ) }
					onChange={ setTheme }
				/>
			) }
		</StepCard>
	);
}
