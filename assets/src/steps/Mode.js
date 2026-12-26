/**
 * Select mode: Cleanup, Convert only, Complete removal. Pro adds AI
 * conversion as a step of the two converting modes, not as a mode.
 */
import {
	Button,
	CheckboxControl,
	Notice,
	RangeControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { errorMessage, post } from '../api.js';
import StepCard from '../components/StepCard.js';

export const MODES = [ 'cleanup', 'convert', 'removal' ];

export const MODE_LABELS = {
	cleanup: __( 'Cleanup', 'byebyebuilder-builder-to-blocks-migrator' ),
	convert: __( 'Convert only', 'byebyebuilder-builder-to-blocks-migrator' ),
	removal: __(
		'Complete removal',
		'byebyebuilder-builder-to-blocks-migrator'
	),
};

/**
 * Names of the installed builders ("Elementor and Avada").
 *
 * @param {Object} status Status payload.
 * @return {string} Names.
 */
const builderNames = ( status ) =>
	Object.values( status.builders || {} )
		.filter( ( builder ) => builder.installed )
		.map( ( builder ) => builder.label )
		.join( ' / ' ) ||
	__( 'the page builder', 'byebyebuilder-builder-to-blocks-migrator' );

/**
 * Why Cleanup cannot run yet ('' when it can).
 *
 * @param {Object} status Status payload.
 * @return {string} Reason.
 */
const cleanupBlocker = ( status ) => {
	const active = Object.values( status.builders || {} )
		.filter( ( builder ) => builder.active )
		.map( ( builder ) => builder.label );
	if ( status.builder_theme ) {
		active.push( status.builder_theme );
	}
	if ( active.length === 0 ) {
		return '';
	}
	return sprintf(
		/* translators: %s: plugin and theme names. */
		__(
			'This option is not available while the builder and its theme are active. Deactivate %s first.',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		active.join( ', ' )
	);
};

/**
 * Label of one row: "Elementor", "Royal Elementor Addons (needs Elementor)",
 * "Avada → switches to Twenty Twenty-Five".
 *
 * @param {Object} item Row from status.deactivatable.
 * @return {string} Label.
 */
const itemLabel = ( item ) => {
	if ( item.type === 'theme' ) {
		if ( ! item.switch_to ) {
			return sprintf(
				/* translators: %s: theme name. */
				__(
					'%s (no other theme installed to switch to)',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				item.label
			);
		}
		return sprintf(
			/* translators: 1: builder theme, 2: theme that replaces it. */
			__(
				'%1$s → switches to %2$s',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			item.label,
			item.switch_to
		);
	}
	if ( item.reason === 'dependent' ) {
		return sprintf(
			/* translators: %s: plugin name. */
			__(
				'%s (needs the builder)',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			item.label
		);
	}
	return item.label;
};

const isSelectable = ( item ) => item.type !== 'theme' || item.switch_to;

/**
 * The Cleanup blocker with a checkbox per active plugin / theme and a button
 * that deactivates the ticked ones from here.
 *
 * @param {Object}   props                Props.
 * @param {string}   props.blocker        Blocker message.
 * @param {Object}   props.status         Status payload.
 * @param {Function} props.onStatusChange Reloads the status.
 */
function Deactivate( { blocker, status, onStatusChange } ) {
	const items = status.deactivatable || [];
	const [ ticked, setTicked ] = useState( () =>
		items.filter( isSelectable ).map( ( item ) => item.id )
	);
	const [ busy, setBusy ] = useState( false );
	const [ errors, setErrors ] = useState( [] );

	const toggle = ( id, checked ) =>
		setTicked( ( current ) =>
			checked
				? [ ...current, id ]
				: current.filter( ( value ) => value !== id )
		);

	const run = async () => {
		setBusy( true );
		setErrors( [] );
		try {
			const result = await post( '/deactivate', { items: ticked } );
			setErrors( result.errors || [] );
			await onStatusChange();
		} catch ( failure ) {
			setErrors( [ errorMessage( failure ) ] );
		}
		setBusy( false );
	};

	const hasTheme = items.some(
		( item ) => item.type === 'theme' && ticked.includes( item.id )
	);
	const canRun = ticked.length > 0 && ! busy;

	return (
		<Notice status="error" isDismissible={ false }>
			<VStack spacing={ 3 }>
				<p>{ blocker }</p>
				{ items.length > 0 && (
					<>
						{ items.map( ( item ) => (
							<CheckboxControl
								id={ `byebyebuilder-mode-${ item.id }` }
								key={ item.id }
								__nextHasNoMarginBottom
								label={ itemLabel( item ) }
								checked={ ticked.includes( item.id ) }
								disabled={ ! isSelectable( item ) || busy }
								onChange={ ( checked ) =>
									toggle( item.id, checked )
								}
							/>
						) ) }
						{ hasTheme && (
							<p>
								{ __(
									'Switching the theme changes how the whole site looks. Until you run the cleanup, the old theme’s settings stay saved and you can switch back under Appearance → Themes. The cleanup deletes them.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</p>
						) }
						<div>
							<Button
								__next40pxDefaultSize
								variant="primary"
								onClick={ run }
								isBusy={ busy }
								disabled={ ! canRun }
								accessibleWhenDisabled
							>
								{ __(
									'Deactivate selected',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
						</div>
					</>
				) }
				{ errors.map( ( message ) => (
					<p key={ message }>
						<strong>{ message }</strong>
					</p>
				) ) }
			</VStack>
		</Notice>
	);
}

function Description( { mode, status } ) {
	switch ( mode ) {
		case 'cleanup':
			return (
				<Notice status="success" isDismissible={ false }>
					<p>
						{ __(
							'This removes the leftovers of the page builder:',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</p>
					<ul>
						<li>
							{ __(
								'Options',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</li>
						<li>
							{ __(
								'Custom post types',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</li>
						<li>
							{ __(
								'Custom tables made by the plugin',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</li>
					</ul>
				</Notice>
			);
		case 'removal':
			return (
				<Notice status="success" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: builder names. */
						__(
							'This converts the selected pages and posts into native blocks, changes the theme, and removes %s completely.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						builderNames( status )
					) }
				</Notice>
			);
		default:
			return (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'This converts the selected pages and posts into native blocks. Nothing else changes.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			);
	}
}

export default function Mode( {
	status,
	mode,
	setMode,
	onStatusChange,
	onBack,
	onNext,
} ) {
	const blocker = mode === 'cleanup' ? cleanupBlocker( status ) : '';
	const canContinue = ! blocker;
	return (
		<StepCard
			onBack={ onBack }
			onNext={ onNext }
			nextDisabled={ ! canContinue }
		>
			<RangeControl
				className="byebyebuilder-mode-range"
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __(
					'What should happen?',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
				min={ 0 }
				max={ MODES.length - 1 }
				step={ 1 }
				value={ MODES.indexOf( mode ) }
				onChange={ ( value ) =>
					setMode( MODES[ value ] || MODES[ 1 ] )
				}
				marks={ MODES.map( ( value, index ) => ( {
					value: index,
					label: MODE_LABELS[ value ],
				} ) ) }
				withInputField={ false }
				showTooltip={ false }
				renderTooltipContent={ ( value ) =>
					MODE_LABELS[ MODES[ value ] ]
				}
			/>
			<Description mode={ mode } status={ status } />
			{ blocker && (
				<Deactivate
					key={ blocker }
					blocker={ blocker }
					status={ status }
					onStatusChange={ onStatusChange }
				/>
			) }
		</StepCard>
	);
}
