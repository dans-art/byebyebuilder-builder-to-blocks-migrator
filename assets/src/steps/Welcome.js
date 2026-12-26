/**
 * Welcome screen. Page::welcome() renders the same markup on the server,
 * so the screen shows before this script loads.
 *
 * “Just do it!” runs the whole Complete removal from here with every
 * option on; the screen stays and shows its progress, then a short message.
 */
import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { errorMessage, get, post } from '../api.js';
import Progress from '../components/Progress.js';
import { CATEGORY_LABELS } from './CleanupPreview.js';

/**
 * Milliseconds between two looks at the run.
 */
const POLL_DELAY = 1000;

/**
 * Milliseconds between two work requests.
 */
const WORK_DELAY = 300;

const PHASE_LABELS = {
	scan: __(
		'Checking your content…',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	convert: __(
		'Converting your pages…',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	freeze: __(
		'Keeping pages that could not be converted…',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	finalise: __(
		'Switching to the new theme…',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	cleanup: __(
		'Removing the builder’s data…',
		'byebyebuilder-builder-to-blocks-migrator'
	),
};

/**
 * What the run is working on, e.g. “Converting page 3 of 14: Home”.
 *
 * @param {Object} state Run state from the server.
 * @return {string} Label.
 */
function workLabel( state ) {
	const phase = state ? state.phase : 'scan';
	const fallback = PHASE_LABELS[ phase ] || PHASE_LABELS.scan;
	const total = state ? state.total : 0;
	if ( ! total ) {
		return fallback;
	}
	const number = Math.min( state.done + 1, total );
	const current = state.current || '';
	if ( phase === 'scan' ) {
		return sprintf(
			/* translators: 1: page number, 2: number of pages. */
			__(
				'Checking page %1$d of %2$d…',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			number,
			total
		);
	}
	if ( phase === 'convert' ) {
		return sprintf(
			/* translators: 1: page number, 2: number of pages, 3: page title. */
			__(
				'Converting page %1$d of %2$d: %3$s',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			number,
			total,
			current
		);
	}
	if ( phase === 'freeze' ) {
		return sprintf(
			/* translators: 1: page number, 2: number of pages, 3: page title. */
			__(
				'Keeping page %1$d of %2$d that could not be converted: %3$s',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			number,
			total,
			current
		);
	}
	if ( phase === 'finalise' ) {
		return current === 'check'
			? __(
					'Checking the site with the new theme…',
					'byebyebuilder-builder-to-blocks-migrator'
				)
			: sprintf(
					/* translators: %s: theme name. */
					__(
						'Switching to %s…',
						'byebyebuilder-builder-to-blocks-migrator'
					),
					state.theme
				);
	}
	return sprintf(
		/* translators: 1: kind of data, 2: item number, 3: number of items. */
		__(
			'Removing the builder’s data: %1$s (%2$d of %3$d)',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		CATEGORY_LABELS[ current ] || current,
		number,
		total
	);
}

/**
 * Confirmation of “Just do it!”: what happens, and the backup checkbox.
 *
 * @param {Object}   props
 * @param {Function} props.onStart Starts the run.
 * @param {Function} props.onClose Closes the dialog.
 * @param {boolean}  props.busy    Whether the start request is running.
 * @return {Object} Element.
 */
function ConfirmExpress( { onStart, onClose, busy } ) {
	const [ backup, setBackup ] = useState( false );
	return (
		<Modal
			title={ __(
				'Just do it!',
				'byebyebuilder-builder-to-blocks-migrator'
			) }
			onRequestClose={ onClose }
			size="medium"
		>
			<VStack spacing={ 4 }>
				<p>
					{ __(
						'This converts all your builder pages to blocks, switches to the recommended theme, turns the builder off and deletes all of its data, including the original builder content. Only your backup can bring it back.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</p>
				<CheckboxControl
					id="byebyebuilder-express-backup"
					__nextHasNoMarginBottom
					label={ __(
						'I have a current backup of the database and the uploads folder.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					checked={ backup }
					onChange={ setBackup }
				/>
				<HStack justify="flex-end">
					<Button
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ onClose }
					>
						{ __(
							'Cancel',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Button>
					<Button
						__next40pxDefaultSize
						variant="primary"
						isDestructive
						onClick={ onStart }
						disabled={ ! backup || busy }
						isBusy={ busy }
						accessibleWhenDisabled
					>
						{ __(
							'Start',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Button>
				</HStack>
			</VStack>
		</Modal>
	);
}

export default function Welcome( { onNext } ) {
	const settings = window.byebyebuilderSettings || {};
	const express = settings.express || {};
	const [ runId, setRunId ] = useState( express.running || 0 );
	const [ state, setState ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ confirming, setConfirming ] = useState( false );
	const [ starting, setStarting ] = useState( false );

	// Two loops until the run ends: one request after another does the work
	// (a step can take a while), and a quick read every second shows where it is.
	useEffect( () => {
		if ( ! runId ) {
			return undefined;
		}
		let stopped = false;
		let workTimer = 0;
		let lookTimer = 0;
		const show = ( current ) => {
			if ( stopped ) {
				return false;
			}
			setState( current );
			const isRunning = current.status === 'running';
			stopped = ! isRunning;
			return isRunning;
		};
		const fail = ( failure ) => {
			if ( ! stopped ) {
				stopped = true;
				setError( errorMessage( failure ) );
			}
		};
		const work = () =>
			post( `/express/${ runId }` )
				.then( ( current ) => {
					if ( show( current ) ) {
						workTimer = window.setTimeout( work, WORK_DELAY );
					}
				} )
				.catch( fail );
		const look = () =>
			get( `/express/${ runId }` )
				.then( ( current ) => {
					if ( show( current ) ) {
						lookTimer = window.setTimeout( look, POLL_DELAY );
					}
				} )
				.catch( fail );
		work();
		lookTimer = window.setTimeout( look, POLL_DELAY );
		return () => {
			stopped = true;
			window.clearTimeout( workTimer );
			window.clearTimeout( lookTimer );
		};
	}, [ runId ] );

	const start = async () => {
		setStarting( true );
		setError( '' );
		try {
			const created = await post( '/express', { backup: true } );
			setState( created );
			setRunId( created.id );
			setConfirming( false );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setConfirming( false );
		}
		setStarting( false );
	};

	const status = state ? state.status : '';
	const isRunning = Boolean( runId ) && ( ! state || status === 'running' );
	const isDone = status === 'done';
	const isFailed = status === 'failed';
	const showsActions = ! isRunning && ! isDone;
	const canExpress = Boolean( express.available ) && ! isFailed;

	return (
		<div className="byebyebuilder-welcome">
			{ settings.logoUrls && (
				<>
					<img
						className="byebyebuilder-logo-light"
						src={ settings.logoUrls.light }
						alt={ __(
							'ByeByeBuilder',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
						width="1462"
						height="266"
					/>
					<img
						className="byebyebuilder-logo-dark"
						src={ settings.logoUrls.dark }
						alt={ __(
							'ByeByeBuilder',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
						width="1487"
						height="266"
					/>
				</>
			) }
			<h2 className="byebyebuilder-welcome__title">
				{ __(
					'Let’s make a change',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
			</h2>
			{ isRunning && (
				<div className="byebyebuilder-welcome__progress">
					<Progress
						value={ state ? state.progress : 0 }
						max={ 100 }
					/>
					<p>{ workLabel( state ) }</p>
				</div>
			) }
			{ isDone && (
				<Notice status="success" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: theme name. */
						__(
							'Done! Your site now uses %s and the builder is gone. Clear your page cache and CDN cache so visitors see the new pages.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						state.theme
					) }
				</Notice>
			) }
			{ isFailed && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: reason. */
						__(
							'Stopped: %s Continue in the wizard to finish the removal step by step.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						state.message
					) }
				</Notice>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ showsActions && (
				<div className="byebyebuilder-welcome__actions">
					{ canExpress && (
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							title={ __(
								'This converts everything and removes the builder completely.',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
							onClick={ () => setConfirming( true ) }
						>
							{ __(
								'Just do it!',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</Button>
					) }
					<Button
						__next40pxDefaultSize
						variant="primary"
						onClick={ onNext }
					>
						{ __(
							'Continue',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Button>
				</div>
			) }
			{ confirming && (
				<ConfirmExpress
					onStart={ start }
					onClose={ () => setConfirming( false ) }
					busy={ starting }
				/>
			) }
		</div>
	);
}
