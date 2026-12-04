/**
 * Run (§13): a checklist of the run's stages, counts, and the log on demand.
 */
import {
	Button,
	Icon,
	Modal,
	Notice,
	PanelBody,
	Spinner,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { check } from '@wordpress/icons';
import { errorMessage, get, post } from '../api.js';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';

const POLL_MS = 3000;

const LOG_FIELDS = [
	{
		id: 'created_at',
		label: __( 'Time (UTC)', 'byebyebuilder' ),
		enableHiding: false,
	},
	{
		id: 'level',
		label: __( 'Level', 'byebyebuilder' ),
		elements: [ 'info', 'warning', 'error', 'debug' ].map( ( value ) => ( {
			value,
			label: value,
		} ) ),
		filterBy: { operators: [ 'isAny' ] },
	},
	{
		id: 'action',
		label: __( 'Action', 'byebyebuilder' ),
		enableGlobalSearch: true,
	},
	{
		id: 'object',
		label: __( 'Object', 'byebyebuilder' ),
		getValue: ( { item } ) =>
			item.object_type ? `${ item.object_type } ${ item.object_id }` : '',
	},
	{
		id: 'details',
		label: __( 'Details', 'byebyebuilder' ),
		enableGlobalSearch: true,
	},
];

export const CACHE_NOTICE = __(
	'Clear your page cache and CDN cache so visitors see the converted pages.',
	'byebyebuilder'
);

export const postCounts = ( counts ) => counts.posts || {};

/**
 * Stages in the order JobRunner works through them.
 */
const STAGES = [
	{
		id: 'patterns',
		label: __( 'Convert saved templates to patterns', 'byebyebuilder' ),
	},
	{
		id: 'theme',
		label: __(
			'Build header, footer, templates and navigation',
			'byebyebuilder'
		),
	},
	{ id: 'posts', label: __( 'Convert content', 'byebyebuilder' ) },
];

/**
 * State of a stage: done, running or waiting.
 *
 * @param {Object} run   Run summary.
 * @param {number} index Stage index.
 * @return {string} State.
 */
const stageState = ( run, index ) => {
	if ( run.status !== 'running' ) {
		return 'done';
	}
	const current = Math.max(
		0,
		STAGES.findIndex( ( stage ) => stage.id === run.stage )
	);
	if ( index < current ) {
		return 'done';
	}
	return index === current ? 'running' : 'waiting';
};

function Checklist( { run } ) {
	return (
		<VStack as="ul" spacing={ 3 } className="byebyebuilder-checklist">
			{ STAGES.map( ( stage, index ) => {
				const state = stageState( run, index );
				const isPosts = stage.id === 'posts';
				const count = isPosts
					? sprintf(
							/* translators: 1: posts done, 2: total posts. */
							__( '%1$s of %2$s posts', 'byebyebuilder' ),
							run.done.toLocaleString(),
							run.total.toLocaleString()
						)
					: '';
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
								` – ${ __( 'waiting', 'byebyebuilder' ) }` }
						</span>
					</HStack>
				);
			} ) }
		</VStack>
	);
}

export default function Run( { runId, onDone } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ confirmCancel, setConfirmCancel ] = useState( false );
	const busy = useRef( false );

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
	const problems = ( counts.failed || 0 ) + ( counts.skipped || 0 );
	return (
		<StepCard
			onNext={ isFinished ? onDone : undefined }
			nextLabel={ __( 'To the review', 'byebyebuilder' ) }
			extraActions={
				isRunning && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isDestructive
						onClick={ () => setConfirmCancel( true ) }
					>
						{ __( 'Cancel run', 'byebyebuilder' ) }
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
			{ isRunning && (
				<p>
					{ __(
						'The run continues in the background. You can close this tab and come back later.',
						'byebyebuilder'
					) }
				</p>
			) }
			{ isFinished && (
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
							/* translators: 1: run ID, 2: run status, 3: per-status counts. */
							__( 'Run %1$d %2$s: %3$s.', 'byebyebuilder' ),
							run.id,
							run.status,
							Object.entries( counts )
								.map(
									( [ key, value ] ) =>
										`${ value } ${ key.replace( /_/g, ' ' ) }`
								)
								.join( ', ' ) ||
								__( 'nothing converted', 'byebyebuilder' )
						) }
					</Notice>
					<Notice status="warning" isDismissible={ false }>
						{ CACHE_NOTICE }
					</Notice>
				</VStack>
			) }
			{ data && (
				<PanelBody
					title={ __( 'Log', 'byebyebuilder' ) }
					initialOpen={ false }
				>
					<Table
						data={ data.log }
						fields={ LOG_FIELDS }
						initialView={ {
							perPage: 10,
							fields: [ 'level', 'action', 'object', 'details' ],
							titleField: 'created_at',
						} }
					/>
				</PanelBody>
			) }
			{ confirmCancel && (
				<Modal
					title={ __( 'Cancel this run?', 'byebyebuilder' ) }
					onRequestClose={ () => setConfirmCancel( false ) }
					size="small"
				>
					<VStack spacing={ 4 }>
						<p>
							{ __(
								'Posts converted so far stay converted. You can restore them from the review step.',
								'byebyebuilder'
							) }
						</p>
						<HStack justify="flex-end">
							<Button
								variant="tertiary"
								onClick={ () => setConfirmCancel( false ) }
							>
								{ __( 'Keep running', 'byebyebuilder' ) }
							</Button>
							<Button
								variant="primary"
								isDestructive
								onClick={ cancel }
							>
								{ __( 'Cancel run', 'byebyebuilder' ) }
							</Button>
						</HStack>
					</VStack>
				</Modal>
			) }
		</StepCard>
	);
}
