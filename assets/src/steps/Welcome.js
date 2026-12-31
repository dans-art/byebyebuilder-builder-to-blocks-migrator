/**
 * Welcome screen. Page::welcome() renders the same markup on the server,
 * so the screen shows before this script loads.
 *
 * “Just do it!” runs the whole Complete removal from here with the options
 * ticked in its dialog; the screen stays and shows its progress. When the
 * pages are converted, the run waits: the user turns off each builder plugin
 * and switches the theme with a button per row, or stops there (“Not now”),
 * where a dialog asks whether to remove the builder's data anyway.
 */
import {
	Button,
	CheckboxControl,
	Icon,
	Modal,
	Notice,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check, seen, unseen } from '@wordpress/icons';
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

/**
 * Requests in a row that may get no answer (a dropped connection, a short
 * network outage) before the screen shows the error. The run goes on in
 * the background meanwhile.
 */
const NETWORK_RETRIES = 10;

/**
 * Whether a failed request got no answer from the server at all.
 *
 * @param {Object} failure apiFetch error.
 * @return {boolean} Whether to try again.
 */
const isNetworkError = ( failure ) => {
	const code = failure && failure.code;
	return code === 'fetch_error' || code === 'offline_error';
};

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
 * One row of the screen after the conversion: a plugin or the theme, with
 * the button that turns it off, or a check mark once it is off.
 *
 * @param {Object}   props
 * @param {Object}   props.row       Row: id, type (plugin or theme), label, to, done.
 * @param {Function} props.onTurnOff Turns this row off.
 * @param {boolean}  props.isBusy    Whether this row's request is running.
 * @param {boolean}  props.isLocked  Whether another request is running.
 * @return {Object} Element.
 */
function TurnOffRow( { row, onTurnOff, isBusy, isLocked } ) {
	const isTheme = row.type === 'theme';
	const label = isTheme
		? sprintf(
				/* translators: 1: current theme, 2: new theme. */
				__(
					'Theme: %1$s → %2$s',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				row.label,
				row.to
			)
		: row.label;
	const buttonLabel = isTheme
		? sprintf(
				/* translators: %s: theme name. */
				__(
					'Switch to %s',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				row.to
			)
		: __( 'Turn off', 'byebyebuilder-builder-to-blocks-migrator' );
	const doneLabel = isTheme
		? __( 'Switched', 'byebyebuilder-builder-to-blocks-migrator' )
		: __( 'Turned off', 'byebyebuilder-builder-to-blocks-migrator' );
	return (
		<li className="byebyebuilder-turn-off__row">
			<span>{ label }</span>
			{ row.done ? (
				<span className="byebyebuilder-turn-off__done">
					<Icon icon={ check } size={ 20 } />
					{ doneLabel }
				</span>
			) : (
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ onTurnOff }
					disabled={ isLocked }
					isBusy={ isBusy }
					accessibleWhenDisabled
				>
					{ buttonLabel }
				</Button>
			) }
		</li>
	);
}

/**
 * The screen after the conversion: each builder plugin and the theme with
 * its own button. Nothing changes until the user clicks; when everything is
 * off, the run removes the builder's data.
 *
 * @param {Object}   props
 * @param {Array}    props.rows      Rows from the server.
 * @param {Function} props.onTurnOff Called with a row ID.
 * @param {Function} props.onStop    Ends here.
 * @param {string}   props.pending   Row ID or 'stop' while a request runs, else ''.
 * @return {Object} Element.
 */
function DeactivatePanel( { rows, onTurnOff, onStop, pending } ) {
	const isLocked = pending !== '';
	return (
		<div className="byebyebuilder-welcome__deactivate">
			<h3 className="byebyebuilder-welcome__subtitle">
				{ __(
					'Your pages are ready',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
			</h3>
			<p>
				{ __(
					'Now turn off the builder, one by one. When everything is off, the builder’s leftover data is removed.',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
			</p>
			<ul className="byebyebuilder-turn-off">
				{ ( rows || [] ).map( ( row ) => (
					<TurnOffRow
						key={ row.id }
						row={ row }
						onTurnOff={ () => onTurnOff( row.id ) }
						isBusy={ pending === row.id }
						isLocked={ isLocked }
					/>
				) ) }
			</ul>
			<Button
				__next40pxDefaultSize
				variant="tertiary"
				onClick={ onStop }
				disabled={ isLocked }
				isBusy={ pending === 'stop' }
				accessibleWhenDisabled
			>
				{ __( 'Not now', 'byebyebuilder-builder-to-blocks-migrator' ) }
			</Button>
		</div>
	);
}

/**
 * “Not now” on the screen after the conversion: remove the builder's data
 * anyway, or keep it. Removing needs the builder and its theme to be off.
 *
 * @param {Object}   props
 * @param {Array}    props.stillOn  Builder plugins and theme still active.
 * @param {Function} props.onKeep   Ends here and keeps the data.
 * @param {Function} props.onRemove Removes the data.
 * @param {Function} props.onClose  Back to the screen.
 * @return {Object} Element.
 */
function ConfirmStop( { stillOn, onKeep, onRemove, onClose } ) {
	const canRemove = stillOn.length === 0;
	const title = canRemove
		? __(
				'Remove the builder’s data?',
				'byebyebuilder-builder-to-blocks-migrator'
			)
		: __( 'Stop here?', 'byebyebuilder-builder-to-blocks-migrator' );
	const text = canRemove
		? __(
				'The builder is off, so its leftover data can be removed now. What you did not turn off stays as it is. The original builder pages are deleted too; only your backup can bring them back. If you keep the data, you can remove it later in the wizard.',
				'byebyebuilder-builder-to-blocks-migrator'
			)
		: sprintf(
				/* translators: %s: plugin and theme names. */
				__(
					'Turn off %s first: an active builder creates its leftover data again. You can stop here and finish later in the wizard.',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				stillOn.join( ', ' )
			);
	return (
		<Modal title={ title } onRequestClose={ onClose } size="medium">
			<VStack spacing={ 4 }>
				<p>{ text }</p>
				<HStack justify="flex-end">
					{ canRemove ? (
						<>
							<Button
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ onKeep }
							>
								{ __(
									'Keep the data',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
							<Button
								__next40pxDefaultSize
								variant="primary"
								isDestructive
								onClick={ onRemove }
							>
								{ __(
									'Remove the data',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
						</>
					) : (
						<>
							<Button
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ onClose }
							>
								{ __(
									'Back',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
							<Button
								__next40pxDefaultSize
								variant="primary"
								onClick={ onKeep }
							>
								{ __(
									'Stop here',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
						</>
					) }
				</HStack>
			</VStack>
		</Modal>
	);
}

/**
 * A checkbox on one line, with its explanation behind an eye button.
 *
 * @param {Object}   props
 * @param {string}   props.id       Checkbox id.
 * @param {string}   props.label    Checkbox label.
 * @param {string}   props.details  Explanation shown on request.
 * @param {boolean}  props.checked  Whether it is ticked.
 * @param {Function} props.onChange Called with the new value.
 * @return {Object} Element.
 */
function ExpressOption( { id, label, details, checked, onChange } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const detailsId = `${ id }-details`;
	const toggleLabel = isOpen
		? __( 'Hide details', 'byebyebuilder-builder-to-blocks-migrator' )
		: __( 'Show details', 'byebyebuilder-builder-to-blocks-migrator' );
	return (
		<div className="byebyebuilder-express-option">
			<HStack justify="flex-start" spacing={ 1 }>
				<CheckboxControl
					id={ id }
					__nextHasNoMarginBottom
					label={ label }
					checked={ checked }
					onChange={ onChange }
				/>
				<Button
					size="small"
					icon={ isOpen ? unseen : seen }
					label={ toggleLabel }
					aria-expanded={ isOpen }
					aria-controls={ detailsId }
					onClick={ () => setIsOpen( ! isOpen ) }
				/>
			</HStack>
			{ isOpen && (
				<p
					id={ detailsId }
					className="byebyebuilder-express-option__details"
				>
					{ details }
				</p>
			) }
		</div>
	);
}

/**
 * Confirmation of “Just do it!”: one sentence and the options.
 *
 * @param {Object}   props
 * @param {Function} props.onStart Starts the run with the ticked options.
 * @param {Function} props.onClose Closes the dialog.
 * @param {boolean}  props.busy    Whether the start request is running.
 * @return {Object} Element.
 */
function ConfirmExpress( { onStart, onClose, busy } ) {
	const express = ( window.byebyebuilderSettings || {} ).express || {};
	const canCarryCss = Boolean( express.canCarryCss );
	const [ backup, setBackup ] = useState( false );
	const [ themeCss, setThemeCss ] = useState( canCarryCss );
	const [ downloadFonts, setDownloadFonts ] = useState( false );
	const start = () =>
		onStart( {
			theme_css: canCarryCss && themeCss,
			download_fonts: downloadFonts,
		} );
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
						'This converts all your builder pages to blocks.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</p>
				<VStack spacing={ 2 }>
					{ canCarryCss && (
						<ExpressOption
							id="byebyebuilder-express-css"
							label={ __(
								'Keep my custom styling',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
							details={ __(
								'Extra styling code (CSS) that you or your designer added in the builder or the old theme is moved over, so your pages keep their look. You can change it later in the Site Editor under Styles. If unticked, it is left out.',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
							checked={ themeCss }
							onChange={ setThemeCss }
						/>
					) }
					<ExpressOption
						id="byebyebuilder-express-fonts"
						label={ __(
							'Download fonts from Google',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
						details={ __(
							'If your pages use Google Fonts that are not on your site yet, they are copied from Google to your site once, so your text looks the same. Google sees your server’s address (IP) while this happens. If unticked, the new theme’s fonts are used instead. If your pages use no Google Fonts, nothing is downloaded, so if you are unsure, tick it.',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
						checked={ downloadFonts }
						onChange={ setDownloadFonts }
					/>
					<ExpressOption
						id="byebyebuilder-express-backup"
						label={ __(
							'I have a backup of my site',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
						details={ __(
							'Make a copy of your database and your uploads folder first. When you turn off the builder at the end, its data is deleted, including the original pages. Only a backup can bring them back.',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
						checked={ backup }
						onChange={ setBackup }
					/>
				</VStack>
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
						onClick={ start }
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
	const [ pending, setPending ] = useState( '' );
	const [ askingStop, setAskingStop ] = useState( false );
	// Restarts the loops after the run waited for the user's click.
	const [ round, setRound ] = useState( 0 );

	// Two loops until the run ends: one request after another does the work
	// (a step can take a while), and a quick read every second shows where it is.
	useEffect( () => {
		if ( ! runId ) {
			return undefined;
		}
		let stopped = false;
		let workTimer = 0;
		let lookTimer = 0;
		// Lost requests in a row, per loop: answers to the quick reads must
		// not hide work requests that keep failing.
		const misses = { work: 0, look: 0 };
		const show = ( current ) => {
			if ( stopped ) {
				return false;
			}
			setState( current );
			// A run that waits for the click needs no more requests.
			const isWorking = current.status === 'running' && ! current.waiting;
			stopped = ! isWorking;
			return isWorking;
		};
		// Returns whether the loop tries again: a request that got no answer
		// is repeated a few times before the error shows.
		const fail = ( failure, loop ) => {
			if ( stopped ) {
				return false;
			}
			misses[ loop ] += 1;
			const isMissing = isNetworkError( failure );
			const canRetry = misses[ loop ] <= NETWORK_RETRIES;
			if ( isMissing && canRetry ) {
				return true;
			}
			stopped = true;
			setError( errorMessage( failure ) );
			return false;
		};
		const work = () =>
			post( `/express/${ runId }` )
				.then( ( current ) => {
					misses.work = 0;
					if ( show( current ) ) {
						workTimer = window.setTimeout( work, WORK_DELAY );
					}
				} )
				.catch( ( failure ) => {
					if ( fail( failure, 'work' ) ) {
						workTimer = window.setTimeout( work, POLL_DELAY );
					}
				} );
		const look = () =>
			get( `/express/${ runId }` )
				.then( ( current ) => {
					misses.look = 0;
					if ( show( current ) ) {
						lookTimer = window.setTimeout( look, POLL_DELAY );
					}
				} )
				.catch( ( failure ) => {
					if ( fail( failure, 'look' ) ) {
						lookTimer = window.setTimeout( look, POLL_DELAY );
					}
				} );
		work();
		lookTimer = window.setTimeout( look, POLL_DELAY );
		return () => {
			stopped = true;
			window.clearTimeout( workTimer );
			window.clearTimeout( lookTimer );
		};
	}, [ runId, round ] );

	const start = async ( options ) => {
		setStarting( true );
		setError( '' );
		try {
			const created = await post( '/express', {
				backup: true,
				...options,
			} );
			setState( created );
			setRunId( created.id );
			setConfirming( false );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setConfirming( false );
		}
		setStarting( false );
	};

	// A click on the screen after the conversion: one row, or “Not now”.
	const finish = async ( action, data = {} ) => {
		setAskingStop( false );
		setPending( data.item || action );
		setError( '' );
		try {
			const current = await post(
				`/express/${ runId }/${ action }`,
				data
			);
			setState( current );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			// The server may have done it even if the answer got lost: show
			// what the run looks like now.
			try {
				setState( await get( `/express/${ runId }` ) );
			} catch {}
		}
		setRound( ( value ) => value + 1 );
		setPending( '' );
	};

	const status = state ? state.status : '';
	const isWaiting = status === 'running' && Boolean( state.waiting );
	const isRunning =
		Boolean( runId ) && ( ! state || status === 'running' ) && ! isWaiting;
	const isDone = status === 'done';
	const isFailed = status === 'failed';
	const isStopped = status === 'cancelled' && Boolean( state.stopped );
	const showsActions = ! isRunning && ! isDone && ! isWaiting && ! isStopped;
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
			{ isWaiting && (
				<DeactivatePanel
					rows={ state.turn_off }
					onTurnOff={ ( row ) =>
						finish( 'deactivate', { item: row } )
					}
					onStop={ () => setAskingStop( true ) }
					pending={ pending }
				/>
			) }
			{ isWaiting && askingStop && (
				<ConfirmStop
					stillOn={ state.still_on || [] }
					onKeep={ () => finish( 'stop' ) }
					onRemove={ () => finish( 'stop', { remove_data: true } ) }
					onClose={ () => setAskingStop( false ) }
				/>
			) }
			{ isStopped && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Your pages are converted. You can finish turning off the builder later in the wizard.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ isStopped && (
				<div className="byebyebuilder-welcome__actions">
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
			{ isDone && (
				<Notice status="success" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: theme name. */
						__(
							'Done! Your site now uses %s and the builder is gone. Clear your page cache and CDN cache so visitors see the new pages.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						state.active || state.theme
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
