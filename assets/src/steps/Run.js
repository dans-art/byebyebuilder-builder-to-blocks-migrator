/**
 * Run: a checklist of the run's stages, counts, and the log on demand.
 */
import {
	Button,
	ExternalLink,
	Icon,
	Modal,
	Notice,
	PanelBody,
	Spinner,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { check } from '@wordpress/icons';
import { errorMessage, get, post } from '../api.js';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';
import { CATEGORY_LABELS } from './CleanupPreview.js';

const POLL_MS = 3000;

/**
 * Column widths of the log; the time column gets the rest.
 */
const LOG_COLUMN_WIDTHS = {
	level: { width: '8%' },
	action: { width: '18%' },
	object: { width: '14%' },
	details: { width: '44%' },
};

const LOG_FIELDS = [
	{
		id: 'created_at',
		label: __( 'Time (UTC)', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableHiding: false,
	},
	{
		id: 'level',
		label: __( 'Level', 'byebyebuilder-builder-to-blocks-migrator' ),
		elements: [ 'info', 'warning', 'error', 'debug' ].map( ( value ) => ( {
			value,
			label: value,
		} ) ),
		filterBy: { operators: [ 'isAny' ] },
	},
	{
		id: 'action',
		label: __( 'Action', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableGlobalSearch: true,
	},
	{
		id: 'object',
		label: __( 'Object', 'byebyebuilder-builder-to-blocks-migrator' ),
		getValue: ( { item } ) =>
			item.object_type ? `${ item.object_type } ${ item.object_id }` : '',
	},
	{
		id: 'details',
		label: __( 'Details', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableGlobalSearch: true,
	},
];

export const CACHE_NOTICE = __(
	'Clear your page cache and CDN cache so visitors see the converted pages.',
	'byebyebuilder-builder-to-blocks-migrator'
);

export const postCounts = ( counts ) => counts.posts || {};

/**
 * How a run ended, in words.
 *
 * @param {string} status Run status.
 * @return {string} Text.
 */
const runEnding = ( status ) => {
	const endings = {
		done: __( 'Finished', 'byebyebuilder-builder-to-blocks-migrator' ),
		failed: __(
			'Stopped by an error',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		cancelled: __(
			'Cancelled',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	};
	return endings[ status ] || status;
};

/**
 * One count of the result line, e.g. "8 partly converted".
 *
 * @param {string} key   Count key (post status, or deleted category).
 * @param {number} value Count.
 * @return {string} Text.
 */
const countLabel = ( key, value ) => {
	const labels = {
		converted: __(
			'converted',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		partial: __(
			'partly converted',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		failed: __( 'failed', 'byebyebuilder-builder-to-blocks-migrator' ),
		skipped: __( 'skipped', 'byebyebuilder-builder-to-blocks-migrator' ),
		dry_run: __(
			'checked without saving',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	};
	const label = labels[ key ] || key.replace( /_/g, ' ' );
	return `${ value } ${ label }`;
};

/**
 * Stages in the order JobRunner works through them.
 */
const STAGES = [
	{
		id: 'fonts',
		label: __(
			'Add fonts to the Font Library',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
	{
		id: 'patterns',
		label: __(
			'Convert saved templates to patterns',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
	{
		id: 'theme',
		label: __(
			'Build header, footer, templates and navigation',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
	{
		id: 'posts',
		label: __(
			'Convert content',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
];

/**
 * Cleanup categories in the order CleanupRun deletes them.
 */
const CLEANUP_ORDER = [
	'posttypes',
	'content',
	'revisions',
	'taxonomies',
	'meta',
	'usermeta',
	'options',
	'cron',
	'tables',
	'files',
	'snapshots',
];

/**
 * Stages of the Complete removal runs.
 */
const FREEZE_STAGES = [
	{
		id: 'posts',
		label: __(
			'Freeze content to HTML',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
];
const FINALISE_STAGES = [
	{
		id: 'switch',
		label: __(
			'Activate the theme and deactivate the builder',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
	{
		id: 'check',
		label: __(
			'Check pages for leftover builder shortcodes',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	},
];

const isCleanup = ( run ) => run.type === 'cleanup';
const isFreeze = ( run ) => run.type === 'freeze';
const isFinalise = ( run ) => run.type === 'finalise';

/**
 * Stages of a run: the convert stages, the freeze or finalise stages, or the
 * selected cleanup categories.
 *
 * @param {Object} run Run summary.
 * @return {Array<Object>} Stages.
 */
const stagesOf = ( run ) => {
	if ( isFreeze( run ) ) {
		return FREEZE_STAGES;
	}
	if ( isFinalise( run ) ) {
		return FINALISE_STAGES;
	}
	if ( ! isCleanup( run ) ) {
		return STAGES;
	}
	const selected = run.options.categories || [];
	return CLEANUP_ORDER.filter( ( id ) => selected.includes( id ) ).map(
		( id ) => ( { id, label: CATEGORY_LABELS[ id ] || id } )
	);
};

/**
 * State of a stage: done, running or waiting.
 *
 * @param {Object}        run    Run summary.
 * @param {Array<Object>} stages Stages.
 * @param {number}        index  Stage index.
 * @return {string} State.
 */
const stageState = ( run, stages, index ) => {
	if ( run.status !== 'running' ) {
		return 'done';
	}
	const current = Math.max(
		0,
		stages.findIndex( ( stage ) => stage.id === run.stage )
	);
	if ( index < current ) {
		return 'done';
	}
	return index === current ? 'running' : 'waiting';
};

/**
 * Count shown after a stage.
 *
 * @param {Object} run   Run summary.
 * @param {Object} stage Stage.
 * @return {string} Text.
 */
const stageCount = ( run, stage ) => {
	if ( isCleanup( run ) ) {
		const deleted = ( run.counts.deleted || {} )[ stage.id ];
		return deleted === undefined
			? ''
			: sprintf(
					/* translators: %s: number of deleted rows, posts or files. */
					__(
						'%s deleted',
						'byebyebuilder-builder-to-blocks-migrator'
					),
					deleted.toLocaleString()
				);
	}
	const showsPosts = stage.id === 'posts';
	return showsPosts
		? sprintf(
				/* translators: 1: posts done, 2: total posts. */
				__(
					'%1$s of %2$s posts',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				run.done.toLocaleString(),
				run.total.toLocaleString()
			)
		: '';
};

function Checklist( { run } ) {
	const stages = stagesOf( run );
	return (
		<VStack as="ul" spacing={ 3 } className="byebyebuilder-checklist">
			{ stages.map( ( stage, index ) => {
				const state = stageState( run, stages, index );
				const count = stageCount( run, stage );
				return (
					<HStack
						as="li"
						key={ stage.id }
						justify="flex-start"
						spacing={ 3 }
					>
						{ state === 'done' && <Icon icon={ check } /> }
						{ state === 'running' && <Spinner /> }
						{ state === 'waiting' && (
							<span className="byebyebuilder-checklist__placeholder" />
						) }
						<span>
							{ stage.label }
							{ count && ` · ${ count }` }
							{ state === 'waiting' &&
								` – ${ __( 'waiting', 'byebyebuilder-builder-to-blocks-migrator' ) }` }
						</span>
					</HStack>
				);
			} ) }
		</VStack>
	);
}

/**
 * What a finished finalise run did: theme, plugins, self-check hits, errors.
 *
 * @param {Object} props     Props.
 * @param {Object} props.run Run summary.
 */
function FinaliseSummary( { run } ) {
	const counts = run.counts;
	const deactivated = counts.deactivated || [];
	const hits = counts.raw_shortcodes || [];
	const errors = counts.errors || [];
	return (
		<>
			<Notice
				status={ errors.length > 0 ? 'warning' : 'success' }
				isDismissible={ false }
			>
				<ul>
					{ counts.theme && (
						<li>
							{ sprintf(
								/* translators: %s: theme stylesheet. */
								__(
									'Theme activated: %s',
									'byebyebuilder-builder-to-blocks-migrator'
								),
								counts.theme
							) }
						</li>
					) }
					{ deactivated.length > 0 && (
						<li>
							{ sprintf(
								/* translators: %s: plugin names. */
								__(
									'Deactivated: %s',
									'byebyebuilder-builder-to-blocks-migrator'
								),
								deactivated.join( ', ' )
							) }
						</li>
					) }
					{ errors.map( ( line ) => (
						<li key={ line }>{ line }</li>
					) ) }
				</ul>
			</Notice>
			{ hits.length > 0 ? (
				<Notice status="warning" isDismissible={ false }>
					<p>
						{ __(
							'These pages still show builder shortcodes as plain text. Freeze or edit them before deleting the builder data:',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</p>
					<ul>
						{ hits.map( ( hit ) => (
							<li key={ hit.post_id }>
								{ hit.title || `#${ hit.post_id }` }
							</li>
						) ) }
					</ul>
				</Notice>
			) : (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'Self-check: no page shows builder shortcodes as plain text.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
		</>
	);
}

/**
 * Panels extensions add below the run checklist (`byebyebuilder.runPanels`),
 * e.g. Pro's AI phase that follows a convert run. Each gets `run` and
 * `onHold( id, reason )`: a reason keeps the next step closed while the
 * panel still works (shown above the button), '' opens it again. Holds
 * belong to their panel: two panels may use the same id. A panel that
 * loads its state after a reload holds until it knows it is done.
 *
 * @return {Array<Object>} Panels with id and component.
 */
const runPanels = () => {
	const panels = applyFilters( 'byebyebuilder.runPanels', [] );
	return Array.isArray( panels ) ? panels : [];
};

/**
 * Run screen. A convert run continues to the review step; a cleanup run ends
 * here, so its finished screen leads back to the start. Freeze and finalise
 * runs continue with the next step of Complete removal.
 *
 * @param {Object}   props           Props.
 * @param {number}   props.runId     Run ID.
 * @param {Function} props.onDone    Next step (review, or the next removal step).
 * @param {string}   props.doneLabel Label of the next-step button.
 * @param {Function} props.onRestart Back to the start (cleanup runs).
 */

export default function Run( { runId, onDone, doneLabel, onRestart } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ confirmCancel, setConfirmCancel ] = useState( false );
	const [ holds, setHolds ] = useState( {} );
	const busy = useRef( false );
	const onHold = useCallback( ( id, reason ) => {
		setHolds( ( current ) => {
			const next = { ...current };
			if ( reason ) {
				next[ id ] = reason;
			} else {
				delete next[ id ];
			}
			return next;
		} );
	}, [] );
	// One stable callback per panel, so its holds stay apart from the others'.
	const panelHolds = useRef( {} );
	const holdFor = ( panelId ) => {
		if ( ! panelHolds.current[ panelId ] ) {
			panelHolds.current[ panelId ] = ( id, reason ) =>
				onHold( `${ panelId }/${ id }`, reason );
		}
		return panelHolds.current[ panelId ];
	};

	useEffect( () => {
		let stopped = false;
		const poll = async () => {
			if ( busy.current ) {
				return;
			}
			busy.current = true;
			try {
				const current = await get( `/runs/${ runId }` );
				if ( ! stopped ) {
					setData( current );
				}
				if ( current.run.status === 'running' ) {
					await post( `/runs/${ runId }/tick` );
				}
				setError( '' );
			} catch ( failure ) {
				if ( ! stopped ) {
					setError( errorMessage( failure ) );
				}
			}
			busy.current = false;
		};
		poll();
		const timer = setInterval( poll, POLL_MS );
		return () => {
			stopped = true;
			clearInterval( timer );
		};
	}, [ runId ] );

	const cancel = async () => {
		setConfirmCancel( false );
		try {
			await post( `/runs/${ runId }/cancel` );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
		}
	};

	const run = data ? data.run : null;
	const isRunning = Boolean( run ) && run.status === 'running';
	const isFinished = Boolean( run ) && ! isRunning;
	const counts = run ? postCounts( run.counts ) : {};
	const isCleanupRun = Boolean( run ) && isCleanup( run );
	const isFreezeRun = Boolean( run ) && isFreeze( run );
	const isFinaliseRun = Boolean( run ) && isFinalise( run );
	const listsFailures = isCleanupRun || isFreezeRun;
	const failedRows = listsFailures ? run.counts.failed || [] : [];
	// Failed freeze posts are already counted in counts.failed.
	const failedRowCount = isCleanupRun ? failedRows.length : 0;
	const problems =
		( counts.failed || 0 ) + ( counts.skipped || 0 ) + failedRowCount;
	const isCleanupDone =
		isFinished && isCleanupRun && run.status === 'done' && problems === 0;
	const finishAction = isCleanupRun ? onRestart : onDone;
	const finishLabel = isCleanupRun
		? __( 'Back to the start', 'byebyebuilder-builder-to-blocks-migrator' )
		: doneLabel ||
			__( 'To the review', 'byebyebuilder-builder-to-blocks-migrator' );
	const failedIntro = isFreezeRun
		? __(
				'These posts could not be frozen (see the log):',
				'byebyebuilder-builder-to-blocks-migrator'
			)
		: __(
				'These items could not be deleted (see the log):',
				'byebyebuilder-builder-to-blocks-migrator'
			);
	const settings = window.byebyebuilderSettings || {};
	const holdReasons = Object.values( holds );
	const isHeld = holdReasons.length > 0;
	return (
		<StepCard
			onNext={ isFinished ? finishAction : undefined }
			nextLabel={ finishLabel }
			nextDisabled={ isHeld }
			extraActions={
				isRunning && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						onClick={ () => setConfirmCancel( true ) }
					>
						{ __(
							'Cancel run',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Button>
				)
			}
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! run && <Spinner /> }
			{ run && <Checklist run={ run } /> }
			{ run &&
				runPanels().map( ( panel ) => {
					const Panel = panel.component;
					return (
						<Panel
							key={ panel.id }
							run={ run }
							onHold={ holdFor( panel.id ) }
						/>
					);
				} ) }
			{ isRunning && (
				<p>
					{ __(
						'The run continues in the background. You can close this tab and come back later.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</p>
			) }
			{ isFinished &&
				isHeld &&
				holdReasons.map( ( reason ) => (
					<Notice
						key={ reason }
						status="info"
						isDismissible={ false }
					>
						{ reason }
					</Notice>
				) ) }
			{ isFinished && isFinaliseRun && (
				<VStack spacing={ 2 }>
					<FinaliseSummary run={ run } />
				</VStack>
			) }
			{ isFinished && ! isFinaliseRun && (
				<VStack spacing={ 2 }>
					<Notice
						status={
							run.status === 'done' && problems === 0
								? 'success'
								: 'warning'
						}
						isDismissible={ false }
					>
						{ sprintf(
							/* translators: 1: how the run ended, 2: counts, e.g. "6 converted, 8 partly converted". */
							__(
								'%1$s: %2$s.',
								'byebyebuilder-builder-to-blocks-migrator'
							),
							runEnding( run.status ),
							Object.entries(
								isCleanup( run )
									? run.counts.deleted || {}
									: counts
							)
								.map( ( [ key, value ] ) =>
									countLabel( key, value )
								)
								.join( ', ' ) ||
								__(
									'nothing converted',
									'byebyebuilder-builder-to-blocks-migrator'
								)
						) }
					</Notice>
					{ failedRows.length > 0 && (
						<Notice status="error" isDismissible={ false }>
							<p>{ failedIntro }</p>
							<ul>
								{ failedRows.map( ( line ) => (
									<li key={ line }>{ line }</li>
								) ) }
							</ul>
						</Notice>
					) }
					<Notice status="warning" isDismissible={ false }>
						{ CACHE_NOTICE }
					</Notice>
					{ isCleanupDone && (
						<p>
							{ __(
								'ByeByeBuilder is not needed any more. You can deactivate and delete it; the converted pages keep working.',
								'byebyebuilder-builder-to-blocks-migrator'
							) }{ ' ' }
							{ settings.pluginsUrl && (
								<ExternalLink href={ settings.pluginsUrl }>
									{ __(
										'Plugins',
										'byebyebuilder-builder-to-blocks-migrator'
									) }
								</ExternalLink>
							) }
						</p>
					) }
				</VStack>
			) }
			{ data && (
				<PanelBody
					title={ __(
						'Log',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					initialOpen={ false }
				>
					<Table
						data={ data.log }
						fields={ LOG_FIELDS }
						initialView={ {
							perPage: 10,
							fields: [ 'level', 'action', 'object', 'details' ],
							titleField: 'created_at',
							// The time takes what the other columns leave (about 16 %).
							layout: { styles: LOG_COLUMN_WIDTHS },
						} }
					/>
				</PanelBody>
			) }
			{ confirmCancel && (
				<Modal
					title={ __(
						'Cancel this run?',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					onRequestClose={ () => setConfirmCancel( false ) }
					size="small"
				>
					<VStack spacing={ 4 }>
						<p>
							{ run && isCleanup( run )
								? __(
										'Items deleted so far stay deleted. The remaining items are kept.',
										'byebyebuilder-builder-to-blocks-migrator'
									)
								: __(
										'Posts converted so far stay converted. You can restore them from the review step.',
										'byebyebuilder-builder-to-blocks-migrator'
									) }
						</p>
						<HStack justify="flex-end">
							<Button
								variant="tertiary"
								onClick={ () => setConfirmCancel( false ) }
							>
								{ __(
									'Keep running',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
							<Button
								variant="primary"
								isDestructive
								onClick={ cancel }
							>
								{ __(
									'Cancel run',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Button>
						</HStack>
					</VStack>
				</Modal>
			) }
		</StepCard>
	);
}
