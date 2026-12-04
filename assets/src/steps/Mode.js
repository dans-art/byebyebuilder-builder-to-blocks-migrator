/**
 * Select mode (D59): Cleanup, Convert only, Complete removal, Complete takeover (Pro).
 */
import { ExternalLink, Notice, RangeControl } from '@wordpress/components';
import { createInterpolateElement } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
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

export default function Mode( { status, mode, setMode, onBack, onNext } ) {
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
				<Notice status="error" isDismissible={ false }>
					{ blocker }
				</Notice>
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
