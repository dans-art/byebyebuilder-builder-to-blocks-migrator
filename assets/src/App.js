/**
 * The wizard. State lives here; the steps shown depend on the mode.
 */
import { Notice, Spinner } from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { addQueryArgs, getQueryArg, removeQueryArgs } from '@wordpress/url';
import { errorMessage, get } from './api.js';
import ColorSchemeToggle from './components/ColorScheme.js';
import {
	forgetWizard,
	isResumable,
	loadWizard,
	saveWizard,
} from './components/memory.js';
import StepCard from './components/StepCard.js';
import { WizardContext } from './components/wizard.js';
import CleanupPreview from './steps/CleanupPreview.js';
import { defaultBuilder } from './steps/Content.js';
import Environment from './steps/Environment.js';
import Finalise from './steps/Finalise.js';
import Freeze from './steps/Freeze.js';
import Mode from './steps/Mode.js';
import Review from './steps/Review.js';
import Run from './steps/Run.js';
import Scan from './steps/Scan.js';
import Theme from './steps/Theme.js';
import Welcome from './steps/Welcome.js';
import WriteMode, { startRun } from './steps/WriteMode.js';

/**
 * Whether the scan found fonts only a download can bring. Scans from
 * before this check have no list and keep the switch.
 *
 * @param {Object|null} scan Scan report.
 * @return {boolean} Needs the download switch.
 */
const needsFontDownload = ( scan ) => {
	const list = scan ? scan.summary.font_downloads : undefined;
	return ! Array.isArray( list ) || list.length > 0;
};

const EMPTY_SELECTION = {
	post_type: [],
	status: [ 'publish', 'draft', 'pending', 'private', 'future' ],
	builder: '',
	date_after: '',
	date_before: '',
};

/**
 * Steps of a mode, before extensions add theirs.
 *
 * @param {string} mode Wizard mode.
 * @return {Array<Object>} Steps.
 */
const coreSteps = ( mode ) => {
	const status = {
		id: 'status',
		label: __( 'Status check', 'byebyebuilder-builder-to-blocks-migrator' ),
	};
	const choose = {
		id: 'mode',
		label: __( 'Select mode', 'byebyebuilder-builder-to-blocks-migrator' ),
	};
	const run = {
		id: 'run',
		label: __( 'Run', 'byebyebuilder-builder-to-blocks-migrator' ),
	};
	const review = {
		id: 'review',
		label: __( 'Review', 'byebyebuilder-builder-to-blocks-migrator' ),
	};
	if ( mode === 'cleanup' ) {
		const preview = {
			id: 'preview',
			label: __( 'Preview', 'byebyebuilder-builder-to-blocks-migrator' ),
		};
		// The cleanup ends on the run screen; a review would repeat it.
		return [ status, choose, preview, run ];
	}
	const theme = {
		id: 'theme',
		label:
			mode === 'removal'
				? __( 'New theme', 'byebyebuilder-builder-to-blocks-migrator' )
				: __(
						'Target theme',
						'byebyebuilder-builder-to-blocks-migrator'
					),
	};
	const convertSteps = [
		status,
		choose,
		theme,
		{
			id: 'preview',
			label: __(
				'Content & preview',
				'byebyebuilder-builder-to-blocks-migrator'
			),
		},
		{
			id: 'write',
			label: __(
				'Write mode',
				'byebyebuilder-builder-to-blocks-migrator'
			),
		},
		run,
		review,
	];
	if ( mode !== 'removal' ) {
		return convertSteps;
	}
	// Complete removal goes on with Remove Dependency (phases A, B, C).
	return [
		...convertSteps,
		{
			id: 'freeze',
			label: __( 'Freeze', 'byebyebuilder-builder-to-blocks-migrator' ),
		},
		{
			id: 'finalise',
			label: __(
				'Switch theme',
				'byebyebuilder-builder-to-blocks-migrator'
			),
		},
		{
			id: 'cleanup',
			label: __(
				'Delete builder data',
				'byebyebuilder-builder-to-blocks-migrator'
			),
		},
	];
};

/**
 * Steps of a mode. The welcome screen is not part of the indicator.
 *
 * Extensions (e.g. ByeByeBuilder Pro) add steps with the JS filter
 * `byebyebuilder.wizardSteps`. A step they add is an object with `id`,
 * `label`, `component` (rendered with the wizard props, see App) and an
 * optional `intro` ({ lead, notes }) for the step explanation.
 *
 * @param {string} mode Wizard mode.
 * @return {Array<Object>} Steps.
 */
const stepsFor = ( mode ) => {
	const steps = applyFilters(
		'byebyebuilder.wizardSteps',
		coreSteps( mode ),
		mode
	);
	return Array.isArray( steps ) ? steps : coreSteps( mode );
};

/**
 * Step that shows a run of a Complete removal phase.
 */
const PHASE_STEPS = {
	freeze: 'freeze',
	finalise: 'finalise',
};

/**
 * Keeps the run in the address bar so a reload or a later visit reopens it.
 *
 * @param {number|null} runId Run ID.
 */
const rememberRun = ( runId ) => {
	const url = runId
		? addQueryArgs( window.location.href, { run: runId } )
		: removeQueryArgs( window.location.href, 'run' );
	window.history.replaceState( null, '', url );
};

/**
 * First screen as decided by the server (Page::shows_welcome()).
 *
 * @return {string} Step ID.
 */
const startStep = () => {
	const root = document.getElementById( 'byebyebuilder-app' );
	return root && root.dataset.start === 'welcome' ? 'welcome' : 'status';
};

/**
 * Whether a step comes after the scan and so needs its report.
 *
 * @param {string} step       Step ID.
 * @param {string} wizardMode Wizard mode.
 * @return {boolean} Needs the scan.
 */
const needsScan = ( step, wizardMode ) => {
	if ( wizardMode === 'cleanup' ) {
		return false;
	}
	const ids = stepsFor( wizardMode ).map( ( item ) => item.id );
	return ids.indexOf( step ) > ids.indexOf( 'preview' );
};

/**
 * Step to come back to after a reload, '' for none.
 *
 * @param {Object|null} saved Saved wizard state.
 * @return {string} Step ID.
 */
const resumeStep = ( saved ) => {
	const step = saved ? String( saved.step || '' ) : '';
	if ( ! step || ! isResumable( step ) ) {
		return '';
	}
	const wizardMode = saved.wizardMode || 'convert';
	const isKnown = stepsFor( wizardMode ).some( ( item ) => item.id === step );
	if ( ! isKnown ) {
		return '';
	}
	const hasScan = Boolean( saved.scanRun );
	return needsScan( step, wizardMode ) && ! hasScan ? 'preview' : step;
};

export default function App() {
	// Choices from before a reload (sessionStorage, nothing on the site).
	const [ saved ] = useState( loadWizard );
	const restore = ( key, fallback ) =>
		saved && saved[ key ] !== undefined ? saved[ key ] : fallback;
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ step, setStep ] = useState(
		() => resumeStep( saved ) || startStep()
	);
	// The large logo replaces the small one above the app on the welcome
	// screen. Set here, from the step shown: the server sets it for the
	// welcome screen, and a reload can come back to a later step instead.
	const isWelcome = step === 'welcome';
	useEffect( () => {
		const wrap = document.querySelector( '.byebyebuilder-wrap' );
		if ( wrap ) {
			wrap.classList.toggle( 'byebyebuilder-welcome-active', isWelcome );
		}
	}, [ isWelcome ] );
	const [ wizardMode, setWizardMode ] = useState( () =>
		restore( 'wizardMode', 'convert' )
	);
	const [ backup, setBackup ] = useState( () => restore( 'backup', false ) );
	const [ theme, setTheme ] = useState( () => restore( 'theme', '' ) );
	const [ selection, setSelection ] = useState( () =>
		restore( 'selection', EMPTY_SELECTION )
	);
	const [ scan, setScan ] = useState( null );
	const [ picked, setPicked ] = useState( () => restore( 'picked', [] ) );
	const [ reviewed, setReviewed ] = useState( () =>
		restore( 'reviewed', false )
	);
	const [ mode, setMode ] = useState( () => restore( 'mode', 'overwrite' ) );
	const [ customCss, setCustomCss ] = useState( () =>
		restore( 'customCss', 'migrate' )
	);
	// Header, footer and global elements are converted with the posts.
	const [ siteParts, setSiteParts ] = useState( () =>
		restore( 'siteParts', true )
	);
	// Missing Google Fonts are only fetched when the user turns it on.
	const [ downloadFonts, setDownloadFonts ] = useState( () =>
		restore( 'downloadFonts', false )
	);
	// The old theme's CSS for the converted content goes to the new theme.
	const [ themeCss, setThemeCss ] = useState( () =>
		restore( 'themeCss', true )
	);
	const [ runId, setRunId ] = useState( null );
	// Run of the current Complete removal phase (freeze, finalise, cleanup).
	const [ phaseRunId, setPhaseRunId ] = useState( null );
	// Settings of extension steps, sent with the convert run.
	const [ extensions, setExtensions ] = useState( () =>
		restore( 'extensions', {} )
	);
	// The saved scan report is fetched again before the wizard shows.
	const [ restoring, setRestoring ] = useState( () =>
		Boolean( saved && saved.scanRun && resumeStep( saved ) )
	);

	useEffect( () => {
		if ( ! restoring ) {
			return;
		}
		get( `/scans/${ saved.scanRun }`, { per_page: 5000 } )
			.then( ( report ) => setScan( { ...report, key: saved.scanKey } ) )
			.catch( () => {
				// Scan gone (e.g. purged): scan again from the preview step.
				setPicked( [] );
				setStep( ( current ) =>
					needsScan( current, saved.wizardMode || 'convert' )
						? 'preview'
						: current
				);
			} )
			.finally( () => setRestoring( false ) );
		// Runs once, on load.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	// A reopened run brings back the choices it was started with: the wizard
	// mode (so Complete removal keeps its later steps) and the target theme.
	const restoreFromRun = ( id ) =>
		get( `/runs/${ id }` )
			.then( ( data ) => {
				const run = data.run || {};
				const options = run.options || {};
				const isRemoval = options.wizard_mode === 'removal';
				const isCleanupRun = run.type === 'cleanup';
				if ( isRemoval ) {
					setWizardMode( 'removal' );
				} else if ( isCleanupRun ) {
					setWizardMode( 'cleanup' );
				}
				if ( options.target_theme ) {
					setTheme( options.target_theme );
				}
			} )
			.catch( () => {
				// The Run step reports a missing run itself.
			} );

	useEffect( () => {
		get( '/status' )
			.then( ( response ) => {
				setStatus( response );
				const hasSavedSelection = Boolean( saved && saved.selection );
				if ( ! hasSavedSelection ) {
					setSelection( ( current ) => ( {
						...current,
						post_type: response.post_types.map(
							( type ) => type.value
						),
						builder: defaultBuilder( response ),
					} ) );
				}
				const fromUrl = parseInt(
					getQueryArg( window.location.href, 'run' ),
					10
				);
				const active = response.active_run;
				const isActiveConvert =
					Boolean( active ) && active.type === 'convert';
				const isActiveCleanup =
					Boolean( active ) && active.type === 'cleanup';
				const activePhase = active ? PHASE_STEPS[ active.type ] : '';
				// “Just do it!” keeps the welcome screen while its runs work.
				const express =
					( window.byebyebuilderSettings || {} ).express || {};
				const isExpress = Boolean( express.running );
				// A run in progress (or one opened by link) skips the welcome screen.
				if ( isExpress ) {
					setStep( 'welcome' );
				} else if ( activePhase ) {
					setWizardMode( 'removal' );
					setPhaseRunId( active.id );
					setStep( activePhase );
				} else if ( fromUrl > 0 ) {
					setRunId( fromUrl );
					setStep( 'run' );
					restoreFromRun( fromUrl );
				} else if ( isActiveConvert || isActiveCleanup ) {
					if ( isActiveCleanup ) {
						setWizardMode( 'cleanup' );
					}
					setRunId( active.id );
					rememberRun( active.id );
					setStep( 'run' );
					restoreFromRun( active.id );
				}
			} )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
		// Runs once, on load (`saved` never changes).
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	// Remembers the choices while the wizard is before its run; a started run
	// is reopened from the server instead, so the memory ends there.
	useEffect( () => {
		const isLoading = ! status || restoring;
		if ( isLoading || step === 'welcome' ) {
			return;
		}
		if ( ! isResumable( step ) ) {
			forgetWizard();
			return;
		}
		saveWizard( {
			step,
			wizardMode,
			backup,
			theme,
			selection,
			scanRun: scan ? scan.run.id : null,
			scanKey: scan ? scan.key : '',
			picked,
			reviewed,
			mode,
			customCss,
			siteParts,
			downloadFonts,
			themeCss,
			extensions,
		} );
	}, [
		status,
		restoring,
		step,
		wizardMode,
		backup,
		theme,
		selection,
		scan,
		picked,
		reviewed,
		mode,
		customCss,
		siteParts,
		downloadFonts,
		themeCss,
		extensions,
	] );

	// After deactivating the builder (Cleanup), the new state shows on the next request.
	const reloadStatus = () =>
		get( '/status' )
			.then( setStatus )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );

	const steps = useMemo( () => stepsFor( wizardMode ), [ wizardMode ] );
	const context = useMemo(
		() => ( { steps, current: step, mode: wizardMode } ),
		[ steps, step, wizardMode ]
	);

	// The welcome screen needs no data, so it never waits for /status.
	if ( step === 'welcome' ) {
		return (
			<>
				<ColorSchemeToggle />
				<Welcome onNext={ () => setStep( 'status' ) } />
			</>
		);
	}
	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! status || restoring ) {
		return <Spinner />;
	}

	const position = steps.findIndex( ( item ) => item.id === step );
	const next = () => setStep( steps[ position + 1 ].id );
	const back = () =>
		setStep( position > 0 ? steps[ position - 1 ].id : 'welcome' );
	const typeNames = Object.fromEntries(
		status.post_types.map( ( type ) => [ type.value, type.label ] )
	);
	const start = async ( cssMode ) => {
		const created = await startRun( {
			mode,
			custom_css: cssMode,
			target_theme: theme,
			scan_run: scan.run.id,
			post__in: picked.map( Number ),
			wizard_mode: wizardMode,
			site_parts: wizardMode === 'removal' || siteParts,
			download_fonts: downloadFonts && needsFontDownload( scan ),
			theme_css: Boolean( status.edit_css ) && themeCss,
			extensions,
		} );
		setRunId( created.id );
		rememberRun( created.id );
		setStep( 'run' );
		return created;
	};
	// The next Complete removal phase starts with its own preview.
	const nextPhase = () => {
		setPhaseRunId( null );
		next();
	};
	const restart = () => {
		forgetWizard();
		rememberRun( null );
		setRunId( null );
		setPhaseRunId( null );
		setScan( null );
		setPicked( [] );
		setBackup( false );
		setSiteParts( true );
		setDownloadFonts( false );
		setExtensions( {} );
		setStep( 'welcome' );
	};

	const setExtension = ( key, value ) =>
		setExtensions( ( current ) => ( { ...current, [ key ]: value } ) );
	const extensionStep = steps.find(
		( item ) => item.id === step && typeof item.component === 'function'
	);

	let screen;
	switch ( extensionStep ? 'extension' : step ) {
		case 'extension': {
			const ExtensionStep = extensionStep.component;
			screen = (
				<ExtensionStep
					StepCard={ StepCard }
					status={ status }
					mode={ wizardMode }
					theme={ theme }
					scan={ scan }
					picked={ picked }
					value={ extensions[ extensionStep.id ] }
					setValue={ ( value ) =>
						setExtension( extensionStep.id, value )
					}
					onBack={ back }
					onNext={ next }
				/>
			);
			break;
		}
		case 'mode':
			screen = (
				<Mode
					status={ status }
					mode={ wizardMode }
					setMode={ setWizardMode }
					onStatusChange={ reloadStatus }
					onBack={ back }
					onNext={ next }
				/>
			);
			break;
		case 'theme':
			screen = (
				<Theme
					mode={ wizardMode }
					theme={ theme }
					setTheme={ setTheme }
					onBack={ back }
					onNext={ next }
				/>
			);
			break;
		case 'preview':
			if ( wizardMode === 'cleanup' ) {
				screen = (
					<CleanupPreview
						status={ status }
						onBack={ back }
						onStarted={ ( id ) => {
							setRunId( id );
							rememberRun( id );
							setStep( 'run' );
						} }
					/>
				);
				break;
			}
			screen = (
				<Scan
					status={ status }
					selection={ selection }
					setSelection={ setSelection }
					backup={ backup }
					setBackup={ setBackup }
					theme={ theme }
					scan={ scan }
					setScan={ setScan }
					picked={ picked }
					setPicked={ setPicked }
					reviewed={ reviewed }
					setReviewed={ setReviewed }
					extensions={ extensions }
					setExtension={ setExtension }
					siteParts={ siteParts }
					setSiteParts={ setSiteParts }
					isRemoval={ wizardMode === 'removal' }
					onBack={ back }
					onNext={ next }
				/>
			);
			break;
		case 'write':
			screen = (
				<WriteMode
					status={ status }
					count={ picked.length }
					mode={ mode }
					setMode={ setMode }
					customCss={ customCss }
					setCustomCss={ setCustomCss }
					downloadFonts={ downloadFonts }
					setDownloadFonts={ setDownloadFonts }
					themeCss={ themeCss }
					setThemeCss={ setThemeCss }
					fontDownloads={
						scan ? scan.summary.font_downloads : undefined
					}
					onStart={ start }
					onBack={ back }
				/>
			);
			break;
		case 'run':
			screen = (
				<Run
					runId={ runId }
					onDone={ () => setStep( 'review' ) }
					onRestart={ restart }
				/>
			);
			break;
		case 'review':
			screen = (
				<Review
					runId={ runId }
					onRestart={ restart }
					onNext={ wizardMode === 'removal' ? nextPhase : undefined }
					typeNames={ typeNames }
				/>
			);
			break;
		case 'freeze':
			screen = phaseRunId ? (
				<Run
					runId={ phaseRunId }
					onDone={ nextPhase }
					doneLabel={ __(
						'Continue',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				/>
			) : (
				<Freeze
					onBack={ back }
					onStarted={ setPhaseRunId }
					onSkip={ nextPhase }
				/>
			);
			break;
		case 'finalise':
			screen = phaseRunId ? (
				<Run
					runId={ phaseRunId }
					onDone={ () => {
						reloadStatus();
						nextPhase();
					} }
					doneLabel={ __(
						'Continue',
						'byebyebuilder-builder-to-blocks-migrator'
					) }
				/>
			) : (
				<Finalise
					theme={ theme }
					onBack={ back }
					onStarted={ setPhaseRunId }
					onSkip={ nextPhase }
				/>
			);
			break;
		case 'cleanup':
			screen = phaseRunId ? (
				<Run runId={ phaseRunId } onRestart={ restart } />
			) : (
				<CleanupPreview
					status={ status }
					onBack={ back }
					onStarted={ setPhaseRunId }
				/>
			);
			break;
		default:
			// The first step after the welcome screen has no Back.
			screen = (
				<Environment
					status={ status }
					onBack={ back }
					onNext={ next }
				/>
			);
	}
	return (
		<WizardContext.Provider value={ context }>
			<ColorSchemeToggle />
			{ screen }
		</WizardContext.Provider>
	);
}
