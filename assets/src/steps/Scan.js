/**
 * Select content + Preview: filters on top, the scan report below.
 * Posts to convert are picked here, and the backup is confirmed (point of no return).
 *
 * Extensions (e.g. Pro's AI conversion) can add panels below the posts
 * (`byebyebuilder.previewPanels`), relabel element results
 * (`byebyebuilder.elementResult`) and explain extra results
 * (`byebyebuilder.resultHelp`), based on the settings of their wizard steps.
 */
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Modal,
	Notice,
	Spinner,
	__experimentalHeading as Heading,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import { errorMessage, exportUrl, get, post } from '../api.js';
import StepCard from '../components/StepCard.js';
import Table from '../components/Table.js';
import Content, { hasSelection } from './Content.js';

export const STATUS_LABELS = {
	ready: __( 'Ready', 'byebyebuilder-builder-to-blocks-migrator' ),
	partial: __( 'Partial', 'byebyebuilder-builder-to-blocks-migrator' ),
	has_form: __( 'Has form', 'byebyebuilder-builder-to-blocks-migrator' ),
	needs_builder: __(
		'Needs builder',
		'byebyebuilder-builder-to-blocks-migrator'
	),
	error: __( 'Error', 'byebyebuilder-builder-to-blocks-migrator' ),
	stale: __(
		'Edited since the scan',
		'byebyebuilder-builder-to-blocks-migrator'
	),
};

const CONVERTIBLE = [ 'ready', 'partial', 'has_form' ];

export const isConvertible = ( item ) =>
	CONVERTIBLE.includes( item.status ) && ! item.converted;

const option = ( value ) => ( { value, label: value } );
const unique = ( rows, key ) =>
	[ ...new Set( rows.map( ( row ) => row[ key ] ) ) ].map( option );

function postFields( posts ) {
	return [
		{
			id: 'title',
			label: __( 'Title', 'byebyebuilder-builder-to-blocks-migrator' ),
			enableGlobalSearch: true,
			enableHiding: false,
			getValue: ( { item } ) => item.title || `#${ item.id }`,
		},
		{
			id: 'post_type',
			label: __( 'Type', 'byebyebuilder-builder-to-blocks-migrator' ),
			elements: unique( posts, 'post_type' ),
			filterBy: { operators: [ 'isAny' ] },
		},
		{
			id: 'builder',
			label: __( 'Builder', 'byebyebuilder-builder-to-blocks-migrator' ),
			getValue: ( { item } ) =>
				`${ item.builder } ${ item.version }`.trim(),
		},
		{
			id: 'status',
			label: __( 'Status', 'byebyebuilder-builder-to-blocks-migrator' ),
			elements: Object.entries( STATUS_LABELS ).map(
				( [ value, label ] ) => ( {
					value,
					label,
				} )
			),
			filterBy: { operators: [ 'isAny' ] },
			getValue: ( { item } ) => item.status,
			render: ( { item } ) => {
				const label = STATUS_LABELS[ item.status ] || item.status;
				if ( item.converted ) {
					return sprintf(
						/* translators: %s: scan status. */
						__(
							'%s · already converted',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						label
					);
				}
				return label;
			},
		},
		{
			id: 'mapped',
			label: __( 'Mapped', 'byebyebuilder-builder-to-blocks-migrator' ),
			type: 'integer',
		},
		{
			id: 'html',
			label: __(
				'HTML fallback',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			type: 'integer',
		},
		{
			id: 'dropped',
			label: __(
				'Dropped settings',
				'byebyebuilder-builder-to-blocks-migrator'
			),
			type: 'integer',
		},
		{
			id: 'needs_js',
			label: __( 'Needs JS', 'byebyebuilder-builder-to-blocks-migrator' ),
			type: 'integer',
		},
	];
}

/**
 * Element summary fields (selected posts); extensions can relabel the result.
 *
 * @param {Object} extensions Settings of extension steps.
 * @return {Array<Object>} Fields.
 */
const elementFields = ( extensions ) => [
	{
		id: 'element',
		label: __( 'Element', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableGlobalSearch: true,
		enableHiding: false,
	},
	{
		id: 'uses',
		label: __( 'Uses', 'byebyebuilder-builder-to-blocks-migrator' ),
		type: 'integer',
	},
	{
		id: 'posts',
		label: __( 'Posts', 'byebyebuilder-builder-to-blocks-migrator' ),
		type: 'integer',
	},
	{
		id: 'result',
		label: __( 'Result', 'byebyebuilder-builder-to-blocks-migrator' ),
		elements: [ 'mapped', 'degraded', 'html', 'placeholder' ].map( option ),
		filterBy: { operators: [ 'isAny' ] },
		render: ( { item } ) => {
			const label = applyFilters(
				'byebyebuilder.elementResult',
				item.result,
				item,
				extensions
			);
			const isText = typeof label === 'string';
			return isText ? (
				<ResultWord result={ item.result }>{ label }</ResultWord>
			) : (
				label
			);
		},
	},
	{
		id: 'blocks',
		label: __( 'Target block', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'needs_js',
		label: __( 'Needs JS', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'degraded',
		label: __( 'Why degraded', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableSorting: false,
		getValue: ( { item } ) => item.degraded || '',
	},
];

/**
 * Results from the most to the least lossy; an element shows its worst one.
 */
const RESULT_ORDER = [ 'placeholder', 'html', 'degraded' ];

/**
 * Element rows of the selected posts, shaped like the scan's site-wide
 * rows: the per-post usage of the scan added up.
 *
 * @param {Object}        byPost Post ID => element usage list.
 * @param {Array<string>} picked Selected post IDs.
 * @return {Array<Object>} Rows, most used first.
 */
const selectedElements = ( byPost, picked ) => {
	const entries = {};
	picked.forEach( ( id ) => {
		const usages = ( byPost && byPost[ id ] ) || [];
		usages.forEach( ( usage ) => {
			const key = `${ usage.builder }:${ usage.element }`;
			const entry = entries[ key ] || {
				builder: usage.builder,
				element: usage.element,
				uses: 0,
				posts: 0,
				results: {},
				blocks: new Set(),
				needsJs: false,
				degraded: {},
			};
			entry.uses += usage.uses;
			entry.posts += 1;
			Object.entries( usage.results || {} ).forEach(
				( [ result, count ] ) => {
					entry.results[ result ] =
						( entry.results[ result ] || 0 ) + count;
				}
			);
			( usage.blocks || [] ).forEach( ( block ) =>
				entry.blocks.add( block )
			);
			entry.needsJs = entry.needsJs || Boolean( usage.needs_js );
			Object.entries( usage.degraded || {} ).forEach(
				( [ reason, count ] ) => {
					entry.degraded[ reason ] =
						( entry.degraded[ reason ] || 0 ) + count;
				}
			);
			entries[ key ] = entry;
		} );
	} );
	return Object.values( entries )
		.map( ( entry ) => ( {
			builder: entry.builder,
			element: entry.element,
			uses: entry.uses,
			posts: entry.posts,
			result:
				RESULT_ORDER.find( ( result ) => entry.results[ result ] ) ||
				'mapped',
			blocks: [ ...entry.blocks ].join( ' ' ),
			needs_js: entry.needsJs ? 'yes' : '',
			degraded: Object.entries( entry.degraded )
				.sort( ( a, b ) => b[ 1 ] - a[ 1 ] )
				.map( ( [ reason, count ] ) => `${ reason } (${ count })` )
				.join( '; ' ),
		} ) )
		.sort( ( a, b ) => b.uses - a.uses );
};

/**
 * A result word (mapped, degraded, html, placeholder) in its own look:
 * mapped green, degraded orange, html bold, placeholder italic.
 *
 * @param {Object} props
 * @param {string} props.result   Result.
 * @param {Object} props.children Shown text, else the result.
 * @return {Object} Element.
 */
export function ResultWord( { result, children } ) {
	return (
		<span className={ `byebyebuilder-result is-${ result }` }>
			{ children || result }
		</span>
	);
}

const RESULT_HELP = [
	[
		'mapped',
		__(
			'converted to a native block with all its settings.',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	],
	[
		'degraded',
		__(
			'converted to a native block, but something is simplified or lost. “Why degraded” lists what, with the number of uses.',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	],
	[
		'html',
		__(
			'not converted; the builder output is kept as an HTML block.',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	],
	[
		'placeholder',
		__(
			'replaced by a placeholder that you rebuild by hand (forms).',
			'byebyebuilder-builder-to-blocks-migrator'
		),
	],
];

/**
 * What each result means.
 *
 * @param {Object} props
 * @param {Object} props.extensions Settings of extension steps.
 * @return {Object} Element.
 */
function ResultHelp( { extensions } ) {
	const rows = applyFilters(
		'byebyebuilder.resultHelp',
		RESULT_HELP,
		extensions
	);
	return (
		<ul>
			{ rows.map( ( [ result, text ] ) => (
				<li key={ result }>
					<ResultWord result={ result } />: { text }
				</li>
			) ) }
		</ul>
	);
}

/**
 * A list shown one entry per line, so long condition lists stay readable.
 *
 * @param {Object}        props
 * @param {Array<string>} props.items Entries.
 * @return {Object} Element.
 */
function Lines( { items } ) {
	const entries = items || [];
	return (
		<span className="byebyebuilder-lines">
			{ entries.map( ( entry, index ) => (
				<span key={ index }>{ entry }</span>
			) ) }
		</span>
	);
}

const GLOBAL_FIELDS = [
	{
		id: 'title',
		label: __( 'Title', 'byebyebuilder-builder-to-blocks-migrator' ),
		enableGlobalSearch: true,
		enableHiding: false,
	},
	{
		id: 'kind',
		label: __( 'Kind', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'becomes',
		label: __( 'Becomes', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
	{
		id: 'referenced',
		label: __(
			'Used in posts',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		type: 'integer',
	},
	{
		id: 'conditions',
		label: __(
			'Display conditions',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		getValue: ( { item } ) => ( item.conditions || [] ).join( ', ' ),
		render: ( { item } ) => <Lines items={ item.conditions } />,
	},
	{
		id: 'templates',
		label: __( 'Templates', 'byebyebuilder-builder-to-blocks-migrator' ),
		getValue: ( { item } ) => ( item.templates || [] ).join( ', ' ),
		render: ( { item } ) => <Lines items={ item.templates } />,
	},
	{
		id: 'lost',
		label: __(
			'Lost conditions',
			'byebyebuilder-builder-to-blocks-migrator'
		),
		getValue: ( { item } ) => ( item.lost || [] ).join( ', ' ),
		render: ( { item } ) => <Lines items={ item.lost } />,
	},
	{
		id: 'error',
		label: __( 'Error', 'byebyebuilder-builder-to-blocks-migrator' ),
	},
];

/**
 * Column widths of the element summary; the element column gets the rest.
 */
const ELEMENT_COLUMN_WIDTHS = {
	uses: { width: '6%' },
	posts: { width: '6%' },
	result: { width: '10%' },
	blocks: { width: '18%' },
	needs_js: { width: '7%' },
	degraded: { width: '31%' },
};

/**
 * Column widths of the global items table; the title column gets the rest.
 */
const GLOBAL_COLUMN_WIDTHS = {
	kind: { width: '10%' },
	becomes: { width: '14%' },
	referenced: { width: '7%' },
	conditions: { width: '22%' },
	templates: { width: '15%' },
	lost: { width: '10%' },
	error: { width: '8%' },
};

function List( { title, items } ) {
	if ( ! items || items.length === 0 ) {
		return null;
	}
	return (
		<VStack spacing={ 2 }>
			<Heading level={ 3 }>{ title }</Heading>
			<ul>
				{ items.map( ( item, index ) => (
					<li key={ index }>{ item }</li>
				) ) }
			</ul>
		</VStack>
	);
}

function Details( { scanId, item, onClose } ) {
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		get( `/scans/${ scanId }/posts/${ item.id }` )
			.then( setReport )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [ scanId, item.id ] );
	const fallbacks = report
		? ( report.fallbacks || [] ).map( ( row ) => {
				const notes = ( row.notes || [] ).join( '; ' );
				const js = row.needs_js
					? ` – ${ __( 'needs JS – will not work', 'byebyebuilder-builder-to-blocks-migrator' ) }`
					: '';
				return `${ row.element }: ${ row.label }${ notes ? ` (${ notes })` : '' }${ js }`;
			} )
		: [];
	const dropped = report
		? Object.entries( report.dropped || {} ).map(
				( [ label, count ] ) => `${ label } × ${ count }`
			)
		: [];
	const upgrade = report
		? Object.entries( report.upgrade || {} ).map( ( [ version, gain ] ) =>
				sprintf(
					/* translators: 1: WordPress version, 2: element count, 3: settings count. */
					__(
						'WordPress %1$s: %2$d more native blocks, %3$d more settings kept',
						'byebyebuilder-builder-to-blocks-migrator'
					),
					version,
					Object.values( gain.elements || {} ).reduce(
						( sum, count ) => sum + count,
						0
					),
					gain.settings || 0
				)
			)
		: [];
	const lists = [
		fallbacks,
		dropped,
		report ? report.forms : [],
		report ? report.page : [],
		report ? report.warnings : [],
		upgrade,
	];
	const hasLists = lists.some( ( list ) => list && list.length > 0 );
	const isLoaded = Boolean( report ) && ! report.error;
	const isClean = isLoaded && ! hasLists;
	return (
		<Modal
			title={ item.title || `#${ item.id }` }
			onRequestClose={ onClose }
			size="medium"
		>
			<VStack spacing={ 4 }>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ ! report && ! error && <Spinner /> }
				{ report && report.error && (
					<Notice status="error" isDismissible={ false }>
						{ report.error }
					</Notice>
				) }
				{ isClean && (
					<p>
						{ __(
							'Great! Every element can be converted.',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</p>
				) }
				<List
					title={ __(
						'Becomes HTML (builder output)',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					items={ fallbacks }
				/>
				<List
					title={ __(
						'Dropped settings',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					items={ dropped }
				/>
				<List
					title={ __(
						'Forms (replaced by a placeholder)',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					items={ report ? report.forms : [] }
				/>
				<List
					title={ __(
						'Page settings',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					items={ report ? report.page : [] }
				/>
				<List
					title={ __(
						'Warnings',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					items={ report ? report.warnings : [] }
				/>
				<List
					title={ __(
						'Upgrade gain',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
					items={ upgrade }
				/>
				<HStack justify="flex-start">
					{ item.view_url && (
						<ExternalLink href={ item.view_url }>
							{ __(
								'View',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</ExternalLink>
					) }
					{ item.edit_url && (
						<ExternalLink href={ item.edit_url }>
							{ __(
								'Edit',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</ExternalLink>
					) }
				</HStack>
			</VStack>
		</Modal>
	);
}

function SummaryNotices( { scan } ) {
	const summary = scan.summary || {};
	const env = scan.environment || {};
	const gains = Object.entries(
		( summary.upgrade && summary.upgrade.gains ) || {}
	);
	const shortcodes = ( summary.shortcodes || [] ).filter(
		( item ) => ! item.registered
	);
	const multilingual = env.multilingual || [];
	const code = summary.custom_code || [];
	const proUrl = ( window.byebyebuilderSettings || {} ).proUrl;
	const needsPro = summary.needs_pro || {};
	const proItems = ( needsPro.items || 0 ) + ( needsPro.globals || 0 );
	const showProLimit = proItems > 0 && ! needsPro.active;
	return (
		<VStack spacing={ 2 }>
			{ showProLimit && (
				<Notice status="warning" isDismissible={ false }>
					{ needsPro.items > 0 &&
						sprintf(
							/* translators: 1: number of elements, 2: “3 posts”. */
							_n(
								'Limited conversion: %1$d element in %2$s is converted only by ByeByeBuilder Pro. Without it, it stays HTML.',
								'Limited conversion: %1$d elements in %2$s are converted only by ByeByeBuilder Pro. Without it, they stay HTML.',
								needsPro.items,
								'byebyebuilder-builder-to-blocks-migrator'
							),
							needsPro.items,
							sprintf(
								/* translators: %d: number of posts. */
								_n(
									'%d post',
									'%d posts',
									needsPro.posts || 0,
									'byebyebuilder-builder-to-blocks-migrator'
								),
								needsPro.posts || 0
							)
						) }
					{ needsPro.globals > 0 && ' ' }
					{ needsPro.globals > 0 &&
						sprintf(
							/* translators: %d: number of library items. */
							_n(
								'%d library item (theme template, popup, global element or loop item) is converted only by ByeByeBuilder Pro. Without it, it is not converted.',
								'%d library items (theme templates, popups, global elements, loop items) are converted only by ByeByeBuilder Pro. Without it, they are not converted.',
								needsPro.globals,
								'byebyebuilder-builder-to-blocks-migrator'
							),
							needsPro.globals
						) }
					{ proUrl && (
						<>
							{ ' ' }
							<ExternalLink href={ proUrl }>
								{ __(
									'Get ByeByeBuilder Pro',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</ExternalLink>
						</>
					) }
				</Notice>
			) }
			{ gains.map( ( [ version, gain ] ) => {
				const elements = Object.entries( gain.elements || {} );
				const total = elements.reduce(
					( sum, [ , count ] ) => sum + count,
					0
				);
				const list = elements
					.map( ( [ block, count ] ) => `${ count } × ${ block }` )
					.join( ', ' );
				return (
					<Notice
						key={ version }
						status="info"
						isDismissible={ false }
					>
						{ sprintf(
							/* translators: 1: WordPress version, 2: element count, 3: list, 4: settings count, 5: running version. */
							__(
								'WordPress %1$s would convert %2$d more elements to native blocks (%3$s) and keep %4$d more settings. You are running %5$s.',
								'byebyebuilder-builder-to-blocks-migrator'
							),
							version,
							total,
							list || '–',
							gain.settings || 0,
							summary.upgrade.current
						) }{ ' ' }
						<ExternalLink
							href={ window.byebyebuilderSettings.updatesUrl }
						>
							{ __(
								'Updates',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</ExternalLink>
					</Notice>
				);
			} ) }
			{ summary.needs_js > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %d: number of elements. */
						_n(
							'%d element falls back to HTML that needs JavaScript and will not work after conversion. Replace it by hand.',
							'%d elements fall back to HTML that needs JavaScript and will not work after conversion. Replace them by hand.',
							summary.needs_js,
							'byebyebuilder-builder-to-blocks-migrator'
						),
						summary.needs_js
					) }
				</Notice>
			) }
			{ summary.forms > 0 && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %d: number of forms. */
						_n(
							'%d form will be replaced by a placeholder. Rebuild it with a form plugin.',
							'%d forms will be replaced by a placeholder. Rebuild them with a form plugin.',
							summary.forms,
							'byebyebuilder-builder-to-blocks-migrator'
						),
						summary.forms
					) }
				</Notice>
			) }
			{ shortcodes.map( ( item ) => (
				<Notice
					key={ item.tag }
					status="warning"
					isDismissible={ false }
				>
					{ sprintf(
						/* translators: %s: shortcode tag. */
						__(
							'[%s] is not registered by any active plugin and will show as raw text.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						item.tag
					) }
				</Notice>
			) ) }
			{ code.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %d: number of snippets. */
						_n(
							'%d Elementor Pro Custom Code snippet stops loading after cleanup. Copy it from the JSON export first.',
							'%d Elementor Pro Custom Code snippets stop loading after cleanup. Copy them from the JSON export first.',
							code.length,
							'byebyebuilder-builder-to-blocks-migrator'
						),
						code.length
					) }
				</Notice>
			) }
			{ multilingual.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: plugin names. */
						__(
							'%s is active. TranslatePress matches translations by string, so some may need re-translating after conversion. WPML and Polylang translations are separate posts and are converted on their own; use Apply to original to keep copies linked to their translation group.',
							'byebyebuilder-builder-to-blocks-migrator'
						),
						multilingual.join( ', ' )
					) }
				</Notice>
			) }
			{ summary.viewport_note && (
				<Notice status="info" isDismissible={ false }>
					{ summary.viewport_note }
				</Notice>
			) }
		</VStack>
	);
}

const selectionKey = ( selection, theme ) =>
	JSON.stringify( { ...selection, theme } );

export default function Scan( {
	status,
	selection,
	setSelection,
	backup,
	setBackup,
	theme,
	scan,
	setScan,
	picked,
	setPicked,
	reviewed,
	setReviewed,
	extensions = {},
	setExtension = () => {},
	siteParts = true,
	setSiteParts = () => {},
	isRemoval = false,
	onBack,
	onNext,
} ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ details, setDetails ] = useState( null );

	const runScan = async () => {
		setBusy( true );
		setError( '' );
		try {
			const created = await post( '/scans', {
				...selection,
				target_theme: theme,
			} );
			const report = await get( `/scans/${ created.id }`, {
				per_page: 5000,
			} );
			setScan( { ...report, key: selectionKey( selection, theme ) } );
			setPicked(
				report.posts
					.filter( isConvertible )
					.map( ( item ) => String( item.id ) )
			);
			setReviewed( false );
		} catch ( failure ) {
			setError( errorMessage( failure ) );
		}
		setBusy( false );
	};

	const posts = useMemo( () => ( scan ? scan.posts : [] ), [ scan ] );
	const elementFieldList = useMemo(
		() => elementFields( extensions ),
		[ extensions ]
	);
	const panels = applyFilters( 'byebyebuilder.previewPanels', [] );
	const elements = useMemo(
		() => ( scan ? selectedElements( scan.by_post, picked ) : [] ),
		[ scan, picked ]
	);
	const fields = useMemo( () => postFields( posts ), [ posts ] );
	const pickedPosts = posts.filter( ( item ) =>
		picked.includes( String( item.id ) )
	);
	const needsReview = pickedPosts.some( ( item ) => item.status !== 'ready' );
	const isStale =
		Boolean( scan ) && scan.key !== selectionKey( selection, theme );
	const canScan = hasSelection( selection, status ) && ! busy;
	const canContinue =
		Boolean( scan ) &&
		! isStale &&
		backup &&
		pickedPosts.length > 0 &&
		( ! needsReview || reviewed );
	const actions = useMemo(
		() => [
			{
				id: 'details',
				label: __(
					'Details',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				isPrimary: true,
				callback: ( items ) => setDetails( items[ 0 ] ),
			},
			{
				id: 'convert',
				label: __(
					'Convert selected',
					'byebyebuilder-builder-to-blocks-migrator'
				),
				supportsBulk: true,
				isEligible: isConvertible,
				callback: ( items ) => {
					setPicked( items.map( ( item ) => String( item.id ) ) );
				},
			},
		],
		[ setPicked ]
	);

	return (
		<StepCard
			onBack={ onBack }
			onNext={ scan ? onNext : runScan }
			nextDisabled={ scan ? ! canContinue : ! canScan }
			nextBusy={ ! scan && busy }
			nextLabel={
				scan
					? sprintf(
							/* translators: %d: number of posts. */
							_n(
								'Continue with %d post',
								'Continue with %d posts',
								pickedPosts.length,
								'byebyebuilder-builder-to-blocks-migrator'
							),
							pickedPosts.length
						)
					: __(
							'Start scan',
							'byebyebuilder-builder-to-blocks-migrator'
						)
			}
			extraActions={
				scan && (
					<Button
						__next40pxDefaultSize
						variant="secondary"
						onClick={ runScan }
						isBusy={ busy }
						disabled={ ! canScan }
						accessibleWhenDisabled
					>
						{ __(
							'Rescan',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Button>
				)
			}
			footerNote={
				scan ? (
					<Notice status="warning" isDismissible={ false }>
						<VStack spacing={ 2 }>
							<p>
								{ __(
									'This is the point of no return. Make sure you have a current backup before you continue.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</p>
							<CheckboxControl
								id="byebyebuilder-scan-backup"
								__nextHasNoMarginBottom
								label={ __(
									'I have a current backup and I know there can be some data loss or formatting changes.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
								checked={ backup }
								onChange={ setBackup }
							/>
						</VStack>
					</Notice>
				) : (
					<p>
						{ __(
							'The scan converts nothing. It shows what each post becomes and what cannot be converted, so you can decide before anything is written.',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</p>
				)
			}
		>
			<Content
				status={ status }
				selection={ selection }
				setSelection={ setSelection }
			/>
			{ isStale && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The filters changed since the scan. Rescan to see the matching posts.',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				</Notice>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ busy && (
				<HStack justify="flex-start">
					<Spinner />
					<span>
						{ __(
							'Scanning… this can take a few minutes on large sites.',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</span>
				</HStack>
			) }
			{ scan && (
				<>
					<Heading level={ 3 }>
						{ __(
							'Preview',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Heading>
					<HStack justify="flex-start" wrap>
						<span>
							{ sprintf(
								/* translators: 1: scan ID, 2: number of posts, 3: finish time. */
								__(
									'Scan %1$d: %2$d builder posts, finished %3$s UTC.',
									'byebyebuilder-builder-to-blocks-migrator'
								),
								scan.run.id,
								posts.length,
								scan.run.finished_at
							) }
						</span>
						<ExternalLink href={ exportUrl( scan.run.id, 'csv' ) }>
							{ __(
								'Export CSV',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</ExternalLink>
						<ExternalLink href={ exportUrl( scan.run.id, 'json' ) }>
							{ __(
								'Export JSON',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
						</ExternalLink>
					</HStack>
					<SummaryNotices scan={ scan } />
					<Heading level={ 3 }>
						{ __(
							'Posts',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</Heading>
					<p>
						{ __(
							'Select the posts to convert. Posts with errors, posts that need the builder active, posts edited since the scan (rescan to include them) and posts converted earlier cannot be selected.',
							'byebyebuilder-builder-to-blocks-migrator'
						) }
					</p>
					<Table
						data={ posts }
						fields={ fields }
						actions={ actions }
						selection={ picked }
						onChangeSelection={ ( ids ) =>
							setPicked( ids.map( String ) )
						}
						initialView={ {
							titleField: 'title',
							fields: [
								'post_type',
								'builder',
								'status',
								'mapped',
								'html',
								'dropped',
								'needs_js',
							],
						} }
					/>
					{ needsReview && (
						<CheckboxControl
							id="byebyebuilder-scan-reviewed"
							__nextHasNoMarginBottom
							label={ __(
								'I have reviewed the selected posts that are not Ready (open Details for each).',
								'byebyebuilder-builder-to-blocks-migrator'
							) }
							checked={ reviewed }
							onChange={ setReviewed }
						/>
					) }
					{ Array.isArray( panels ) &&
						panels.map( ( panel ) => {
							const Panel = panel.component;
							return (
								<Panel
									key={ panel.id }
									scan={ scan }
									picked={ picked }
									value={ extensions[ panel.id ] }
									setValue={ ( value ) =>
										setExtension( panel.id, value )
									}
								/>
							);
						} ) }
					<details className="byebyebuilder-details">
						<summary>
							<Heading level={ 3 }>
								{ __(
									'Summary of the selected posts',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</Heading>
						</summary>
						{ picked.length === 0 && (
							<p>
								{ __(
									'Select posts above to see what their elements become.',
									'byebyebuilder-builder-to-blocks-migrator'
								) }
							</p>
						) }
						{ picked.length > 0 && (
							<ResultHelp extensions={ extensions } />
						) }
						{ picked.length > 0 && (
							<Table
								data={ elements }
								fields={ elementFieldList }
								getItemId={ ( item ) =>
									`${ item.builder }:${ item.element }`
								}
								initialView={ {
									titleField: 'element',
									fields: [
										'uses',
										'posts',
										'result',
										'blocks',
										'needs_js',
										'degraded',
									],
									sort: { field: 'uses', direction: 'desc' },
									// The element takes what the other columns leave (about 22 %).
									layout: { styles: ELEMENT_COLUMN_WIDTHS },
								} }
							/>
						) }
					</details>
					{ ( scan.summary.globals || [] ).length > 0 && (
						<details className="byebyebuilder-details">
							<summary>
								<Heading level={ 3 }>
									{ __(
										'Global items',
										'byebyebuilder-builder-to-blocks-migrator'
									) }
								</Heading>
							</summary>
							{ isRemoval ? (
								<p>
									{ __(
										'Complete removal always converts the header, footer and global elements, because the builder goes away.',
										'byebyebuilder-builder-to-blocks-migrator'
									) }
								</p>
							) : (
								<CheckboxControl
									id="byebyebuilder-scan-site-parts"
									__nextHasNoMarginBottom
									label={ __(
										'Convert header, footer and global elements',
										'byebyebuilder-builder-to-blocks-migrator'
									) }
									help={
										siteParts
											? __(
													'These items are converted first, whichever posts are selected. Templates that already exist in the target theme are kept.',
													'byebyebuilder-builder-to-blocks-migrator'
												)
											: __(
													'Only the selected posts are converted. Global elements in them use patterns converted earlier; the header and footer stay as they are.',
													'byebyebuilder-builder-to-blocks-migrator'
												)
									}
									checked={ siteParts }
									onChange={ setSiteParts }
								/>
							) }
							<Table
								data={ scan.summary.globals }
								fields={ GLOBAL_FIELDS }
								initialView={ {
									titleField: 'title',
									fields: [
										'kind',
										'becomes',
										'referenced',
										'conditions',
										'templates',
										'lost',
										'error',
									],
									// The title takes what the other columns leave (about 14 %).
									layout: { styles: GLOBAL_COLUMN_WIDTHS },
								} }
							/>
						</details>
					) }
				</>
			) }
			{ details && (
				<Details
					scanId={ scan.run.id }
					item={ details }
					onClose={ () => setDetails( null ) }
				/>
			) }
		</StepCard>
	);
}
