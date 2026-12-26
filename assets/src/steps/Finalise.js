/**
 * Complete removal, Phase B – Finalise: activate the new theme and
 * deactivate the builder plugins. Nothing is deleted.
 */
import {
	CheckboxControl,
	Notice,
	Spinner,
	__experimentalHeading as Heading,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { errorMessage, get, post } from '../api.js';
import StepCard from '../components/StepCard.js';

export default function Finalise( { theme, onBack, onStarted, onSkip } ) {
	const [ plan, setPlan ] = useState( null );
	const [ themes, setThemes ] = useState( [] );
	const [ chosen, setChosen ] = useState( '' );
	// The theme was picked in the "New theme" step; it is not asked again.
	const [ plugins, setPlugins ] = useState( [] );
	const [ error, setError ] = useState( '' );
	const [ starting, setStarting ] = useState( false );

	useEffect( () => {
		Promise.all( [ get( '/finalise' ), get( '/themes' ) ] )
			.then( ( [ planned, installed ] ) => {
				setPlan( planned );
				setThemes( installed.themes );
				// The theme picked in the "New theme" step, else the server's choice.
				setChosen( theme || planned.target_theme );
				setPlugins( planned.plugins.map( ( item ) => item.id ) );
			} )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const togglePlugin = ( id, checked ) =>
		setPlugins( ( current ) =>
			checked
				? [ ...current, id ]
				: current.filter( ( value ) => value !== id )
		);

	const start = async () => {
		setStarting( true );
		setError( '' );
		try {
			const created = await post( '/finalise', {
				theme: chosen,
				plugins,
			} );
			onStarted( created.run.id );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setStarting( false );
		}
	};

	const hasPlan = Boolean( plan );
	const current = hasPlan ? plan.current_theme : null;
	const switches = hasPlan && chosen !== '' && chosen !== current.stylesheet;
	const hasPlugins = plugins.length > 0;
	const hasWork = switches || hasPlugins;
	const nothingToDo =
		hasPlan &&
		! current.is_builder &&
		plan.plugins.length === 0 &&
		! switches;

	const chosenTheme = themes.find( ( item ) => item.stylesheet === chosen );
	const chosenName = chosenTheme ? chosenTheme.name : chosen;

	return (
		<StepCard
			onBack={ onBack }
			onNext={ nothingToDo ? onSkip : start }
			nextLabel={
				nothingToDo
					? __(
							'Continue',
							'byebyebuilder-builder-to-blocks-migrator'
						)
					: __(
							'Switch theme and deactivate',
							'byebyebuilder-builder-to-blocks-migrator'
						)
			}
			nextDisabled={ ! hasPlan || ( ! nothingToDo && ! hasWork ) }
			nextBusy={ starting }
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! hasPlan && ! error && (
				<HStack justify="flex-start">
					<Spinner />
					<span>
						{ __(
							'Loading…',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</span>
				</HStack>
			) }
			{ nothingToDo && (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'The new theme is active and the builder plugins are off already.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ hasPlan && ! nothingToDo && (
				<VStack spacing={ 4 }>
					<p>
						{ switches
							? sprintf(
									/* translators: %s: theme name */
									__(
										'Activates the theme %s, chosen in the “New theme” step.',
										'byebyebuilder-builder-to-blocks-migrator'
									),
									chosenName
								)
							: sprintf(
									/* translators: %s: theme name */
									__(
										'The theme %s is active already.',
										'byebyebuilder-builder-to-blocks-migrator'
									),
									chosenName
								) }
					</p>
					{ plan.plugins.length > 0 && (
						<>
							<Heading level={ 3 }>
								{ __(
									'Plugins to deactivate',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Heading>
							<VStack spacing={ 2 }>
								{ plan.plugins.map( ( item ) => (
									<CheckboxControl
										id={ `byebyebuilder-plugin-${ item.id }` }
										key={ item.id }
										__nextHasNoMarginBottom
										label={
											item.reason === 'dependent'
												? `${ item.label } (${ __(
														'needs the builder',
														'byebyebuilder-builder-to-blocks-migrator'
													) })`
												: item.label
										}
										checked={ plugins.includes( item.id ) }
										onChange={ ( checked ) =>
											togglePlugin( item.id, checked )
										}
									/>
								) ) }
							</VStack>
						</>
					) }
					<Notice status="warning" isDismissible={ false }>
						<ul>
							{ plan.warnings.map( ( line ) => (
								<li key={ line }>{ line }</li>
							) ) }
						</ul>
					</Notice>
				</VStack>
			) }
		</StepCard>
	);
}
