/**
 * Cleanup preview: categories, the dry-run list, pre-flight
 * checks, backup checkbox and the typed host name. Starts the cleanup run.
 */
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	Spinner,
	TextControl,
	__experimentalHeading as Heading,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { errorMessage, post } from '../api.js';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';

export const CATEGORY_LABELS = {
	meta: __( 'Post meta', 'byebyebuilder-builder-to-blocks-migrator' ),
	options: __(
		'Options & transients',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	cron: __( 'Scheduled tasks', 'byebyebuilder-builder-to-blocks-migrator' ),
	posttypes: __(
		'Builder post types',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	taxonomies: __( 'Taxonomies', 'byebyebuilder-builder-to-blocks-migrator' ),
	tables: __( 'Database tables', 'byebyebuilder-builder-to-blocks-migrator' ),
	files: __( 'Files in uploads', 'byebyebuilder-builder-to-blocks-migrator' ),
	usermeta: __(
		'User preferences',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	content: __(
		'Portfolio / FAQ content (opt-in)',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	revisions: __(
		'Old revisions (opt-in)',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	snapshots: __(
		'ByeByeBuilder snapshots',
		'byebyebuilder-builder-to-blocks-migrator'
	),
};

const formatSize = ( bytes ) => {
	if ( ! bytes ) {
		return '';
	}
	const units = [ 'B', 'KB', 'MB', 'GB' ];
	const power = Math.min(
		units.length - 1,
		Math.floor( Math.log( bytes ) / Math.log( 1024 ) )
	);
	return `${ ( bytes / Math.pow( 1024, power ) ).toFixed(
		power ? 1 : 0
	) } ${ units[ power ] }`;
};

/**
 * Column widths of the items to delete; the item column gets the rest.
 */
const ROW_COLUMN_WIDTHS = {
	category: { width: '24%' },
	builder: { width: '14%' },
	count: { width: '10%' },
	size: { width: '12%' },
};

const ROW_FIELDS = [
	{
		id: 'name',
		label: __( 'Item', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableGlobalSearch: true,
		enableHiding: false,
	},
	{
		id: 'category',
		label: __( 'Category', 'byebyebuilder-builder-to-blocks-migrator' ),
		elements: Object.entries( CATEGORY_LABELS ).map(
			( [ value, label ] ) => ( { value, label } )
		),
		filterBy: { operators: [ 'isAny' ] },
		render: ( { item } ) =>
			CATEGORY_LABELS[ item.category ] || item.category,
	},
	{
		id: 'builder',
		label: __( 'Builder', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'count',
		label: __( 'Count', 'byebyebuilder-builder-to-blocks-migrator' ),
		type: 'integer',
	},
	{
		id: 'size',
		label: __( 'Size', 'byebyebuilder-builder-to-blocks-migrator' ),
		type: 'integer',
		render: ( { item } ) => formatSize( item.size ),
	},
];

/**
 * Line of a category checkbox: "Post meta – 24 items, 1,234 rows, 1.2 MB".
 *
 * @param {Object} line Summary line.
 * @return {string} Label.
 */
const categoryLabel = ( line ) => {
	const parts = [
		sprintf(
			/* translators: %s: number of items. */
			__( '%s items', 'byebyebuilder-builder-to-blocks-migrator' ),
			line.items.toLocaleString()
		),
	];
	if ( line.count !== line.items ) {
		parts.push(
			sprintf(
				/* translators: %s: number of rows, posts or files. */
				__( '%s rows', 'byebyebuilder-builder-to-blocks-migrator' ),
				line.count.toLocaleString()
			)
		);
	}
	if ( line.size ) {
		parts.push( formatSize( line.size ) );
	}
	return `${
		CATEGORY_LABELS[ line.category ] || line.category
	} – ${ parts.join( ', ' ) }`;
};

/**
 * Downloads the dry-run list as CSV.
 *
 * @param {Array} rows Dry-run rows.
 */
const downloadCsv = ( rows ) => {
	// Titles come from authors: a leading =, +, -, @, tab or CR would start a
	// formula in a spreadsheet, so such a cell gets a ' in front (as ReportExporter does).
	const literal = ( value ) => {
		const text = String( value ?? '' );
		const isFormula =
			typeof value === 'string' && /^[=+\-@\t\r]/.test( text );
		return isFormula ? `'${ text }` : text;
	};
	const quote = ( value ) => `"${ literal( value ).replace( /"/g, '""' ) }"`;
	const lines = [ [ 'category', 'builder', 'name', 'count', 'size' ] ];
	rows.forEach( ( row ) =>
		lines.push( [
			row.category,
			row.builder,
			row.name,
			row.count,
			row.size,
		] )
	);
	const csv = lines
		.map( ( line ) => line.map( quote ).join( ',' ) )
		.join( '\n' );
	const link = document.createElement( 'a' );
	link.href = URL.createObjectURL(
		new window.Blob( [ csv ], { type: 'text/csv' } )
	);
	link.download = 'byebyebuilder-cleanup-dry-run.csv';
	link.click();
	URL.revokeObjectURL( link.href );
};

/**
 * Shortest time the first pre-flight loading screen stays visible, so it
 * reads as a check that ran instead of a flicker.
 */
const MIN_LOADING_MS = 2000;

const wait = ( ms ) =>
	new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );

/**
 * Shown when the dry run finds nothing left in any category.
 *
 * @param {Object} props         Props.
 * @param {Array}  props.summary Summary lines of the dry run.
 */
function NothingLeft( { summary } ) {
	const settings = window.byebyebuilderSettings || {};
	return (
		<VStack spacing={ 4 }>
			<Notice status="success" isDismissible={ false }>
				{ __(
					'Congrats, everything is removed.',
					'byebyebuilder-builder-to-blocks-migrator'
				) }
			</Notice>
			<Heading level={ 3 }>
				{ __( 'Checked', 'byebyebuilder-builder-to-blocks-migrator' ) }
			</Heading>
			<ul className="byebyebuilder-checklist">
				{ summary.map( ( line ) => (
					<li key={ line.category }>
						{ sprintf(
							/* translators: %s: cleanup category. */
							__(
								'%s – nothing left',
								'byebyebuilder-builder-to-blocks-migrator'
							),
							CATEGORY_LABELS[ line.category ] || line.category
						) }
					</li>
				) ) }
			</ul>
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
		</VStack>
	);
}

export default function CleanupPreview( { status, onBack, onStarted } ) {
	const [ categories, setCategories ] = useState( null );
	const [ customCodeMoved, setCustomCodeMoved ] = useState( false );
	const [ plan, setPlan ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ backup, setBackup ] = useState( false );
	const [ confirm, setConfirm ] = useState( '' );
	const [ starting, setStarting ] = useState( false );

	useEffect( () => {
		let stopped = false;
		setLoading( true );
		// Only the first load shows the loading screen; later reloads
		// (toggling a category) keep the list on screen.
		const isFirstLoad = categories === null;
		const minimumWait = isFirstLoad ? wait( MIN_LOADING_MS ) : null;
		const request = post( '/cleanup/dry-run', {
			categories: categories || [],
			custom_code_moved: customCodeMoved,
		} );
		Promise.all( [ request, minimumWait ] )
			.then( ( [ response ] ) => {
				if ( stopped ) {
					return;
				}
				setPlan( response );
				setError( '' );
				// The server's default selection becomes the starting state.
				if ( categories === null ) {
					setCategories( response.categories );
				}
			} )
			.catch(
				( failure ) => ! stopped && setError( errorMessage( failure ) )
			)
			.finally( () => ! stopped && setLoading( false ) );
		return () => {
			stopped = true;
		};
	}, [ categories, customCodeMoved ] );

	const toggle = ( key, checked ) =>
		setCategories( ( current ) =>
			checked
				? [ ...( current || [] ), key ]
				: ( current || [] ).filter( ( value ) => value !== key )
		);

	const start = async () => {
		setStarting( true );
		setError( '' );
		try {
			const created = await post( '/cleanup', {
				categories,
				custom_code_moved: customCodeMoved,
				confirm,
				backup,
			} );
			onStarted( created.run.id );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
			setStarting( false );
		}
	};

	const host = status.site_host || '';
	const checks = plan ? plan.checks : [];
	const blocked = checks.filter( ( check ) => ! check.ok );
	const rows = plan ? plan.rows : [];
	const summary = plan ? plan.summary : [];
	const forms = summary
		.filter( ( line ) => line.selected && line.forms.length > 0 )
		.flatMap( ( line ) => line.forms );
	const needsCustomCode = checks.some(
		( check ) =>
			check.id === 'custom_code' && ( ! check.ok || customCodeMoved )
	);
	const isConfirmed =
		host !== '' && confirm.trim().toLowerCase() === host.toLowerCase();
	const hasRows = rows.length > 0;
	// Nothing left in any category, selected or not: the cleanup is done.
	const hasPlan = Boolean( plan );
	const nothingLeft =
		hasPlan && summary.every( ( line ) => line.items === 0 );
	const showPlan = hasPlan && ! nothingLeft;
	const isFirstLoad = ! hasPlan && ! error;
	const checksPassed = blocked.length === 0;
	const canStart =
		Boolean( plan ) &&
		! loading &&
		hasRows &&
		checksPassed &&
		backup &&
		isConfirmed &&
		! starting;

	return (
		<StepCard
			onBack={ onBack }
			onNext={ nothingLeft ? undefined : start }
			nextLabel={ __(
				'Delete permanently',
				'byebyebuilder-builder-to-blocks-migrator'
			) }
			nextDisabled={ ! canStart }
			nextBusy={ starting }
			footerNote={
				showPlan && (
					<Notice status="warning" isDismissible={ false }>
						<VStack spacing={ 3 }>
							<p>
								{ __(
									'This cannot be undone. Only the items listed above are deleted. Afterwards the builder pages and the builder theme’s settings can no longer be restored.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</p>
							<CheckboxControl
								id="byebyebuilder-cleanup-backup"
								__nextHasNoMarginBottom
								label={ __(
									'I have a current backup of the database and the uploads folder.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
								checked={ backup }
								onChange={ setBackup }
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ sprintf(
									/* translators: %s: site host name. */
									__(
										'Type %s to confirm',
										'byebyebuilder-builder-to-blocks-migrator'
									),
									host
								) }
								value={ confirm }
								onChange={ setConfirm }
								autoComplete="off"
							/>
						</VStack>
					</Notice>
				)
			}
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ isFirstLoad && (
				<HStack justify="flex-start">
					<Spinner />
					<span>
						{ __(
							'Running pre-flight checks…',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</span>
				</HStack>
			) }
			{ nothingLeft && <NothingLeft summary={ summary } /> }
			{ showPlan && (
				<>
					{ blocked.map( ( check ) => (
						<Notice
							key={ check.id }
							status="error"
							isDismissible={ false }
						>
							{ check.message }
						</Notice>
					) ) }
					{ blocked.length === 0 && (
						<Notice status="success" isDismissible={ false }>
							{ __(
								'All pre-flight checks passed.',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</Notice>
					) }
					{ needsCustomCode && (
						<CheckboxControl
							id="byebyebuilder-cleanup-custom-code"
							__nextHasNoMarginBottom
							label={ __(
								'I have moved my custom code.',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
							checked={ customCodeMoved }
							onChange={ setCustomCodeMoved }
						/>
					) }
					<Heading level={ 3 }>
						{ __(
							'What should be deleted?',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Heading>
					<VStack spacing={ 2 }>
						{ summary
							.filter( ( line ) => line.items > 0 )
							.map( ( line ) => (
								<CheckboxControl
									id={ `byebyebuilder-cleanup-${ line.category }` }
									key={ line.category }
									__nextHasNoMarginBottom
									label={ categoryLabel( line ) }
									checked={ ( categories || [] ).includes(
										line.category
									) }
									disabled={ loading || starting }
									onChange={ ( checked ) =>
										toggle( line.category, checked )
									}
								/>
							) ) }
					</VStack>
					{ forms.length > 0 && (
						<Notice status="error" isDismissible={ false }>
							{ sprintf(
								/* translators: %s: table names. */
								__(
									'These tables hold form submissions and are deleted with them: %s. Export the submissions first if you need them.',
									'byebyebuilder-builder-to-blocks-migrator'
								),
								forms.join( ', ' )
							) }
						</Notice>
					) }
					<HStack justify="space-between">
						<Heading level={ 3 }>
							{ sprintf(
								/* translators: %d: number of items. */
								_n(
									'%d item will be deleted',
									'%d items will be deleted',
									rows.length,
									'byebyebuilder-builder-to-blocks-migrator'
								),
								rows.length
							) }
						</Heading>
						<Button
							variant="link"
							onClick={ () => downloadCsv( rows ) }
							disabled={ ! hasRows }
							accessibleWhenDisabled
						>
							{ __(
								'Download CSV',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</Button>
					</HStack>
					<Table
						data={ rows }
						fields={ ROW_FIELDS }
						isLoading={ loading }
						getItemId={ ( item ) =>
							`${ item.category }:${ item.builder }:${ item.name }`
						}
						initialView={ {
							titleField: 'name',
							fields: [ 'category', 'builder', 'count', 'size' ],
							// The item takes what the other columns leave (about 40 %).
							layout: { styles: ROW_COLUMN_WIDTHS },
						} }
					/>
				</>
			) }
		</StepCard>
	);
}
