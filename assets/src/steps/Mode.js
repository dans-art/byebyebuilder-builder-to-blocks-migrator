/**
 * Select mode (D59): Cleanup, Convert only, Complete removal, Complete takeover (Pro).
 */
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	RangeControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { errorMessage, post } from '../api.js';
import StepCard from '../components/StepCard.js';

export const MODES = [ 'cleanup', 'convert', 'removal', 'takeover' ];

export const MODE_LABELS = {
	cleanup: __( 'Cleanup', 'byebyebuilder' ),
	convert: __( 'Convert only', 'byebyebuilder' ),
	removal: __( 'Complete removal', 'byebyebuilder' ),
	takeover: __( 'Complete takeover (Pro)', 'byebyebuilder' ),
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
		.join( ' / ' ) || __( 'the page builder', 'byebyebuilder' );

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
			'byebyebuilder'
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
					'byebyebuilder'
				),
				item.label
			);
		}
		return sprintf(
			/* translators: 1: builder theme, 2: theme that replaces it. */
			__( '%1$s → switches to %2$s', 'byebyebuilder' ),
			item.label,
			item.switch_to
		);
	}
	if ( item.reason === 'dependent' ) {
		return sprintf(
			/* translators: %s: plugin name. */
			__( '%s (needs the builder)', 'byebyebuilder' ),
			item.label
		);
	}
	return item.label;
};

const isSelectable = ( item ) => item.type !== 'theme' || item.switch_to;

/**
 * The Cleanup blocker with a checkbox per active plugin / theme and a button
 * that deactivates the ticked ones from here (§11).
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
									'Switching the theme changes how the whole site looks. The old theme’s settings stay saved, so you can switch back under Appearance → Themes.',
									'byebyebuilder'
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
								{ __( 'Deactivate selected', 'byebyebuilder' ) }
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
	const settings = window.byebyebuilderSettings || {};
	switch ( mode ) {
		case 'cleanup':
			return (
				<Notice status="success" isDismissible={ false }>
					<p>
						{ __(
							'This removes the leftovers of the page builder:',
							'byebyebuilder'
						) }
					</p>
					<ul>
						<li>{ __( 'Options', 'byebyebuilder' ) }</li>
						<li>{ __( 'Custom post types', 'byebyebuilder' ) }</li>
						<li>
							{ __(
								'Custom tables made by the plugin',
								'byebyebuilder'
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
							'byebyebuilder'
						),
						builderNames( status )
					) }
				</Notice>
			);
		case 'takeover':
			return (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'This converts the selected pages and posts into native blocks and tries to keep every function working by keeping the JavaScript of the builder elements. It needs ByeByeBuilder Pro.',
						'byebyebuilder'
					) }{ ' ' }
					{ settings.proUrl && (
						<ExternalLink href={ settings.proUrl }>
							{ __(
								'More about ByeByeBuilder Pro',
								'byebyebuilder'
							) }
						</ExternalLink>
					) }
				</Notice>
			);
		default:
			return (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'This converts the selected pages and posts into native blocks. Nothing else changes.',
						'byebyebuilder'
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
	// Cleanup and the removal half of Complete removal arrive with Remove Dependency (M4).
	const isCleanupPending = mode === 'cleanup';
	const isRemovalPartial = mode === 'removal';
	const isPro = mode === 'takeover';
	const canContinue = ! blocker && ! isCleanupPending && ! isPro;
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
				label={ __( 'What should happen?', 'byebyebuilder' ) }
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
			{ isCleanupPending && ! blocker && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Cleanup is not included in this version yet.',
						'byebyebuilder'
					) }
				</Notice>
			) }
			{ isRemovalPartial && (
				<Notice status="info" isDismissible={ false }>
					{ createInterpolateElement(
						__(
							'In this version the run converts the content and creates the theme templates. <strong>Switching the theme and removing the builder follow in a later version.</strong>',
							'byebyebuilder'
						),
						{ strong: <strong /> }
					) }
				</Notice>
			) }
		</StepCard>
	);
}
