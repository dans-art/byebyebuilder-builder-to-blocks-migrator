/**
 * Review (D61): success summary, then converted posts with View / Edit /
 * Original, Restore and Apply (§9).
 *
 * Extensions (e.g. Pro's AI fixes, D81) add panels below the summary with
 * the JS filter `byebyebuilder.reviewPanels`: a list of { id, component };
 * each component gets `runId`, `run` (the run data) and `reload`.
 */
import {
	Button,
	Modal,
	Notice,
	Spinner,
	TextareaControl,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import { errorMessage, get, post } from '../api.js';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';
import { MODE_LABELS } from './Mode.js';
import { CACHE_NOTICE } from './Run.js';

const DONE = [ 'converted', 'copied', 'applied' ];

/**
 * Parts of the site styles carried over (D85), as sent by the server.
 */
const SITE_STYLE_PARTS = {
	page: __( 'page background and text', 'byebyebuilder' ),
	links: __( 'links', 'byebyebuilder' ),
	buttons: __( 'buttons', 'byebyebuilder' ),
	headings: __( 'headings', 'byebyebuilder' ),
};

/**
 * Summary lines: converted posts per type and the objects the run created.
 *
 * @param {Array}  items     Run items.
 * @param {Array}  created   Created objects ({ type, title }).
 * @param {Object} typeNames Post type → plural label.
 * @return {Array<string>} Lines.
 */
const summaryLines = ( items, created, typeNames ) => {
	const perType = {};
	items
		.filter( ( item ) => DONE.includes( item.status ) )
		.forEach( ( item ) => {
			perType[ item.post_type ] = ( perType[ item.post_type ] || 0 ) + 1;
		} );
	const lines = Object.entries( perType ).map( ( [ type, count ] ) =>
		sprintf(
			/* translators: 1: post type name, 2: number of posts. */
			__( '%1$s: %2$d converted', 'byebyebuilder' ),
			typeNames[ type ] || type,
			count
		)
	);
	const createdLine = ( item ) => {
		switch ( item.type ) {
			case 'navigation':
				return sprintf(
					/* translators: %s: menu name. */
					__( 'Menu “%s” rebuilt', 'byebyebuilder' ),
					item.title
				);
			case 'template_part':
				return sprintf(
					/* translators: %s: template part name, e.g. Header. */
					__( '“%s” converted', 'byebyebuilder' ),
					item.title
				);
			case 'global_styles':
				return sprintf(
					/* translators: %s: breakpoints, e.g. 640px / 1024px. */
					__(
						'Breakpoints (mobile / tablet) set to %s',
						'byebyebuilder'
					),
					item.title
				);
			case 'site_styles':
				return sprintf(
					/* translators: %s: list of style parts, e.g. "page, links, buttons". */
					__(
						'Site styles of the builder added to the theme: %s',
						'byebyebuilder'
					),
					item.title
						.split( ', ' )
						.map( ( part ) => SITE_STYLE_PARTS[ part ] || part )
						.join( ', ' )
				);
			case 'builder_type':
				return sprintf(
					/* translators: %s: category, e.g. Portfolio. */
					__(
						'“%s” items are now posts in a category of that name',
						'byebyebuilder'
					),
					item.title
				);
			case 'font':
				return sprintf(
					/* translators: %s: font name. */
					__( 'Font “%s” added to the theme', 'byebyebuilder' ),
					item.title
				);
			case 'theme_css':
				return sprintf(
					/* translators: %s: name of the previous theme. */
					__(
						'CSS of %s for the converted content added to the theme',
						'byebyebuilder'
					),
					item.title
				);
			case 'template':
				return sprintf(
					/* translators: %s: template name. */
					__( 'Template “%s” created', 'byebyebuilder' ),
					item.title
				);
		}
		return '';
	};
	let patterns = 0;
	created.forEach( ( item ) => {
		if ( item.type === 'source_template' ) {
			patterns++;
			return;
		}
		const line = createdLine( item );
		if ( line ) {
			lines.push( line );
		}
	} );
	if ( patterns > 0 ) {
		lines.push(
			sprintf(
				/* translators: %d: number of patterns. */
				_n(
					'%d pattern created',
					'%d patterns created',
					patterns,
					'byebyebuilder'
				),
				patterns
			)
		);
	}
	return lines;
};

function Summary( { data, items, typeNames } ) {
	const settings = window.byebyebuilderSettings || {};
	const run = data.run;
	const counts = run.counts.posts || {};
	const problems = ( counts.failed || 0 ) + ( counts.skipped || 0 );
	const isClean = run.status === 'done' && problems === 0;
	const modeLabel =
		MODE_LABELS[ run.options.wizard_mode || 'convert' ] ||
		MODE_LABELS.convert;
	const lines = summaryLines( items, data.created_items || [], typeNames );
	return (
		<VStack spacing={ 4 }>
			<Notice
				status={ isClean ? 'success' : 'warning' }
				isDismissible={ false }
			>
				<p>
					{ isClean
						? sprintf(
								/* translators: %s: mode name. */
								__( '%s was successful', 'byebyebuilder' ),
								modeLabel
							)
						: sprintf(
								/* translators: 1: mode name, 2: number of posts with problems. */
								__(
									'%1$s finished; %2$d posts were skipped or failed (see the list below).',
									'byebyebuilder'
								),
								modeLabel,
								problems
							) }
				</p>
				{ lines.length > 0 && (
					<ul>
						{ lines.map( ( line, index ) => (
							<li key={ index }>{ line }</li>
						) ) }
					</ul>
				) }
			</Notice>
			{ data.preview_theme && (
				<p>
					{ sprintf(
						/* translators: %s: theme name. */
						__(
							'The posts were converted for %s, which is not active yet. The links below show them with that theme (only you see this preview).',
							'byebyebuilder'
						),
						data.preview_name || data.preview_theme
					) }
				</p>
			) }
			{ settings.homeUrl && (
				<HStack justify="flex-end">
					<Button
						__next40pxDefaultSize
						variant="primary"
						href={ data.home_url || settings.homeUrl }
						target="_blank"
					>
						{ __( 'Check out your website', 'byebyebuilder' ) }
					</Button>
				</HStack>
			) }
		</VStack>
	);
}

const STATUS_LABELS = {
	converted: __( 'Converted', 'byebyebuilder' ),
	copied: __( 'Copy created', 'byebyebuilder' ),
	applied: __( 'Applied to original', 'byebyebuilder' ),
	restored: __( 'Restored', 'byebyebuilder' ),
	failed: __( 'Failed', 'byebyebuilder' ),
	skipped: __( 'Skipped', 'byebyebuilder' ),
	converting: __( 'Converting', 'byebyebuilder' ),
};

const isRestorable = ( item ) =>
	item.current &&
	[ 'converted', 'copied', 'applied' ].includes( item.status );
const isApplicable = ( item ) => item.current && item.status === 'copied';
const countsLine = ( counts ) =>
	Object.entries( counts || {} )
		.map( ( [ key, value ] ) => `${ value } ${ key.replace( /_/g, ' ' ) }` )
		.join( ', ' );

const FIELDS = [
	{
		id: 'title',
		label: __( 'Title', 'byebyebuilder' ),
		enableGlobalSearch: true,
		enableHiding: false,
	},
	{ id: 'post_type', label: __( 'Type', 'byebyebuilder' ) },
	{
		id: 'status',
		label: __( 'Status', 'byebyebuilder' ),
		elements: Object.entries( STATUS_LABELS ).map(
			( [ value, label ] ) => ( {
				value,
				label,
			} )
		),
		filterBy: { operators: [ 'isAny' ] },
	},
	{
		id: 'elements',
		label: __( 'Elements', 'byebyebuilder' ),
		getValue: ( { item } ) => countsLine( item.counts ),
	},
	{
		id: 'notes',
		label: __( 'Notes', 'byebyebuilder' ),
		enableGlobalSearch: true,
		getValue: ( { item } ) =>
			[ item.error, ...( item.notes || [] ) ]
				.filter( Boolean )
				.join( '; ' ),
	},
];

function Original( { item, onClose } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		get( `/items/${ item.id }/original` )
			.then( setData )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [ item.id ] );
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: post title. */ __(
					'Original of “%s”',
					'byebyebuilder'
				),
				item.title
			) }
			onRequestClose={ onClose }
			size="large"
		>
			<VStack spacing={ 4 }>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ ! data && ! error && <Spinner /> }
				{ data && data.content === null && (
					<Notice status="info" isDismissible={ false }>
						{ __( 'This snapshot was purged.', 'byebyebuilder' ) }
					</Notice>
				) }
				{ data && data.content !== null && (
					<TextareaControl
						__nextHasNoMarginBottom
						label={ sprintf(
							/* translators: %s: date. */ __(
								'Builder content as saved on %s UTC',
								'byebyebuilder'
							),
							data.modified
						) }
						value={ data.content }
						rows={ 20 }
						readOnly
						onChange={ () => {} }
					/>
				) }
			</VStack>
		</Modal>
	);
}

function Confirm( { title, children, label, onConfirm, onClose } ) {
	return (
		<Modal title={ title } onRequestClose={ onClose } size="medium">
			<VStack spacing={ 4 }>
				{ children }
				<HStack justify="flex-end">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'byebyebuilder' ) }
					</Button>
					<Button
						variant="primary"
						isDestructive
						onClick={ onConfirm }
					>
						{ label }
					</Button>
				</HStack>
			</VStack>
		</Modal>
	);
}

/**
 * Panels extensions add to the review (`byebyebuilder.reviewPanels`).
 *
 * @return {Array<Object>} Panels with id and component.
 */
const reviewPanels = () => {
	const panels = applyFilters( 'byebyebuilder.reviewPanels', [] );
	return Array.isArray( panels ) ? panels : [];
};

export default function Review( { runId, onRestart, onNext, typeNames = {} } ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ message, setMessage ] = useState( null );
	const [ original, setOriginal ] = useState( null );
	const [ confirm, setConfirm ] = useState( null );
	const [ conflicts, setConflicts ] = useState( [] );

	const load = useCallback( () => {
		get( `/runs/${ runId }` )
			.then( setData )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [ runId ] );
	useEffect( load, [ load ] );

	const perform = async ( path, payload ) => {
		setBusy( true );
		setError( '' );
		setConfirm( null );
		try {
			const result = await post( path, payload );
			const clashing = result.rows.filter(
				( row ) => row.status === 'conflict'
			);
			const failed = result.rows.filter(
				( row ) => row.status === 'failed'
			);
			setConflicts( clashing );
			setMessage( {
				status: failed.length > 0 ? 'warning' : 'success',
				text: [
					countsLine( result.counts ),
					...failed.map(
						( row ) => `${ row.title }: ${ row.message }`
					),
				].join( ' · ' ),
			} );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
		}
		setBusy( false );
		load();
	};

	const restore = ( items, force = false ) =>
		perform( '/restore', {
			post_ids: items.map( ( item ) => item.post_id ),
			force,
		} );
	const apply = ( items ) =>
		perform( '/apply', {
			post_ids: items.map( ( item ) => item.post_id ),
		} );

	const actions = useMemo(
		() => [
			{
				id: 'view',
				label: __( 'View', 'byebyebuilder' ),
				isPrimary: true,
				isEligible: ( item ) =>
					Boolean( item.view_url ) && item.status !== 'restored',
				callback: ( items ) =>
					window.open( items[ 0 ].view_url, '_blank', 'noopener' ),
			},
			{
				id: 'edit',
				label: __( 'Edit', 'byebyebuilder' ),
				isEligible: ( item ) =>
					Boolean( item.edit_url ) && item.status !== 'restored',
				callback: ( items ) =>
					window.open( items[ 0 ].edit_url, '_blank', 'noopener' ),
			},
			{
				id: 'original',
				label: __( 'Original', 'byebyebuilder' ),
				isEligible: ( item ) =>
					Boolean( item.original_url ) || item.has_snapshot,
				callback: ( items ) => {
					const item = items[ 0 ];
					if ( item.original_url ) {
						window.open( item.original_url, '_blank', 'noopener' );
						return;
					}
					setOriginal( item );
				},
			},
			{
				id: 'apply',
				label: __( 'Apply to original', 'byebyebuilder' ),
				supportsBulk: true,
				isEligible: isApplicable,
				callback: ( items ) =>
					setConfirm( {
						title: __( 'Apply to original?', 'byebyebuilder' ),
						text: sprintf(
							/* translators: %d: number of posts. */
							_n(
								'The reviewed copy replaces the content of %d original post, and the copy is moved to the trash. A snapshot of the original is kept.',
								'The reviewed copies replace the content of %d original posts, and the copies are moved to the trash. Snapshots of the originals are kept.',
								items.length,
								'byebyebuilder'
							),
							items.length
						),
						label: __( 'Apply', 'byebyebuilder' ),
						run: () => apply( items ),
					} ),
			},
			{
				id: 'restore',
				label: __( 'Restore', 'byebyebuilder' ),
				isDestructive: true,
				supportsBulk: true,
				isEligible: isRestorable,
				callback: ( items ) =>
					setConfirm( {
						title: __( 'Restore?', 'byebyebuilder' ),
						text: sprintf(
							/* translators: %d: number of posts. */
							_n(
								'%d post gets its builder content back from the snapshot (block copies are deleted).',
								'%d posts get their builder content back from the snapshots (block copies are deleted).',
								items.length,
								'byebyebuilder'
							),
							items.length
						),
						label: __( 'Restore', 'byebyebuilder' ),
						run: () => restore( items ),
					} ),
			},
		],
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[]
	);

	const items = data ? data.items : [];
	const restorable = items.filter( isRestorable );
	const created = ( data && data.created ) || { patterns: 0, templates: 0 };
	const hasCreated = created.patterns + created.templates > 0;
	const theme = data ? data.run.counts.theme : null;
	const fonts = data ? data.run.counts.fonts : null;
	const restoreRun = () =>
		setConfirm( {
			title: __( 'Restore the whole run?', 'byebyebuilder' ),
			text: sprintf(
				/* translators: 1: number of posts, 2: number of templates, template parts and navigation menus, 3: number of patterns. */
				__(
					'%1$d posts get their builder content back. Up to %2$d templates, template parts and navigation menus and %3$d patterns this run created are deleted (edited ones, and ones still in use, are kept).',
					'byebyebuilder'
				),
				restorable.length,
				created.templates,
				created.patterns
			),
			label: __( 'Restore run', 'byebyebuilder' ),
			run: () => perform( '/restore', { run: runId } ),
		} );

	return (
		<StepCard
			onNext={ onNext }
			nextLabel={ __( 'Continue: remove the builder', 'byebyebuilder' ) }
			nextDisabled={ busy }
			extraActions={
				<>
					{ ( restorable.length > 0 || hasCreated ) && (
						<Button
							__next40pxDefaultSize
							variant="secondary"
							isDestructive
							onClick={ restoreRun }
							disabled={ busy }
							accessibleWhenDisabled
						>
							{ __( 'Restore whole run', 'byebyebuilder' ) }
						</Button>
					) }
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ onRestart }
					>
						{ __( 'Start a new conversion', 'byebyebuilder' ) }
					</Button>
				</>
			}
		>
			{ data && (
				<Summary
					data={ data }
					items={ items }
					typeNames={ typeNames }
				/>
			) }
			{ data &&
				reviewPanels().map( ( panel ) => {
					const Panel = panel.component;
					return (
						<Panel
							key={ panel.id }
							runId={ runId }
							run={ data.run }
							reload={ load }
						/>
					);
				} ) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ message && (
				<VStack spacing={ 2 }>
					<Notice
						status={ message.status }
						onRemove={ () => setMessage( null ) }
					>
						{ message.text }
					</Notice>
					<Notice status="warning" isDismissible={ false }>
						{ CACHE_NOTICE }
					</Notice>
				</VStack>
			) }
			{ busy && <Spinner /> }
			{ data && (
				<p>
					{ sprintf(
						/* translators: 1: run ID, 2: write mode. */
						__( 'Run %1$d · mode: %2$s', 'byebyebuilder' ),
						data.run.id,
						data.run.options.mode === 'copy'
							? __( 'second page', 'byebyebuilder' )
							: __( 'overwrite', 'byebyebuilder' )
					) }
				</p>
			) }
			{ theme && theme.created + theme.skipped + theme.failed > 0 && (
				<p>
					{ sprintf(
						/* translators: 1: created, 2: kept, 3: failed templates and template parts. */
						__(
							'Theme templates and parts: %1$d created, %2$d kept, %3$d failed. Edit them in Appearance → Editor after you switch the theme.',
							'byebyebuilder'
						),
						theme.created,
						theme.skipped,
						theme.failed
					) }
				</p>
			) }
			{ fonts && fonts.notes && fonts.notes.length > 0 && (
				<details>
					<summary>{ __( 'Font notes', 'byebyebuilder' ) }</summary>
					<ul>
						{ fonts.notes.map( ( note, index ) => (
							<li key={ index }>{ note }</li>
						) ) }
					</ul>
				</details>
			) }
			{ theme && theme.notes && theme.notes.length > 0 && (
				<details>
					<summary>
						{ __( 'Theme template notes', 'byebyebuilder' ) }
					</summary>
					<ul>
						{ theme.notes.map( ( note, index ) => (
							<li key={ index }>{ note }</li>
						) ) }
					</ul>
				</details>
			) }
			<Table
				data={ items }
				fields={ FIELDS }
				actions={ actions }
				isLoading={ ! data }
				initialView={ {
					titleField: 'title',
					fields: [ 'post_type', 'status', 'elements', 'notes' ],
				} }
			/>
			{ original && (
				<Original
					item={ original }
					onClose={ () => setOriginal( null ) }
				/>
			) }
			{ confirm && (
				<Confirm
					title={ confirm.title }
					label={ confirm.label }
					onConfirm={ confirm.run }
					onClose={ () => setConfirm( null ) }
				>
					<p>{ confirm.text }</p>
				</Confirm>
			) }
			{ conflicts.length > 0 && (
				<Confirm
					title={ __( 'Edited after conversion', 'byebyebuilder' ) }
					label={ __( 'Restore anyway', 'byebyebuilder' ) }
					onClose={ () => setConflicts( [] ) }
					onConfirm={ () => restore( conflicts, true ) }
				>
					<p>
						{ __(
							'These posts were edited after they were converted. Restoring them loses those edits.',
							'byebyebuilder'
						) }
					</p>
					<ul>
						{ conflicts.map( ( row ) => (
							<li key={ row.post_id }>{ row.title }</li>
						) ) }
					</ul>
				</Confirm>
			) }
		</StepCard>
	);
}
