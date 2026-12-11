/**
 * The wizard (§9, D59–D62). State lives here; the steps shown depend on the mode.
 */
import { Notice, Spinner } from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { addQueryArgs, getQueryArg, removeQueryArgs } from '@wordpress/url';
import { errorMessage, get } from './api.js';
import ColorSchemeToggle from './components/ColorScheme.js';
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

const EMPTY_SELECTION = {
	post_type: [],
	status: [ 'publish', 'draft', 'pending', 'private', 'future' ],
	builder: '',
	date_after: '',
	date_before: '',
};

/**
 * Steps of a mode (D60). The welcome screen is not part of the indicator.
 *
 * @param {string} mode Wizard mode.
 * @return {Array<Object>} Steps.
 */
const stepsFor = ( mode ) => {
	const status = {
		id: 'status',
		label: __( 'Status check', 'byebyebuilder' ),
	};
	const choose = { id: 'mode', label: __( 'Select mode', 'byebyebuilder' ) };
	const run = { id: 'run', label: __( 'Run', 'byebyebuilder' ) };
	const review = { id: 'review', label: __( 'Review', 'byebyebuilder' ) };
	if ( mode === 'cleanup' ) {
		const preview = {
			id: 'preview',
			label: __( 'Preview', 'byebyebuilder' ),
		};
		// The cleanup ends on the run screen; a review would repeat it.
		return [ status, choose, preview, run ];
	}
	const theme = {
		id: 'theme',
		label:
			mode === 'removal'
				? __( 'New theme', 'byebyebuilder' )
				: __( 'Target theme', 'byebyebuilder' ),
	};
	const convertSteps = [
		status,
		choose,
		theme,
		{ id: 'preview', label: __( 'Content & preview', 'byebyebuilder' ) },
		{ id: 'write', label: __( 'Write mode', 'byebyebuilder' ) },
		run,
		review,
	];
	if ( mode !== 'removal' ) {
		return convertSteps;
	}
	// Complete removal goes on with Remove Dependency (§10: phases A, B, C).
	return [
		...convertSteps,
		{ id: 'freeze', label: __( 'Freeze', 'byebyebuilder' ) },
		{ id: 'finalise', label: __( 'Switch theme', 'byebyebuilder' ) },
		{ id: 'cleanup', label: __( 'Delete builder data', 'byebyebuilder' ) },
	];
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

export default function App() {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ step, setStep ] = useState( startStep );
	const [ wizardMode, setWizardMode ] = useState( 'convert' );
	const [ backup, setBackup ] = useState( false );
	const [ theme, setTheme ] = useState( '' );
	const [ selection, setSelection ] = useState( EMPTY_SELECTION );
	const [ scan, setScan ] = useState( null );
	const [ picked, setPicked ] = useState( [] );
	const [ reviewed, setReviewed ] = useState( false );
	const [ mode, setMode ] = useState( 'overwrite' );
	const [ customCss, setCustomCss ] = useState( 'migrate' );
	const [ runId, setRunId ] = useState( null );
	// Run of the current Complete removal phase (freeze, finalise, cleanup).
	const [ phaseRunId, setPhaseRunId ] = useState( null );

	useEffect( () => {
		get( '/status' )
			.then( ( response ) => {
				setStatus( response );
				setSelection( ( current ) => ( {
					...current,
					post_type: response.post_types.map(
						( type ) => type.value
					),
					builder: defaultBuilder( response ),
				} ) );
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
				// A run in progress (or one opened by link) skips the welcome screen (D62).
				if ( activePhase ) {
					setWizardMode( 'removal' );
					setPhaseRunId( active.id );
					setStep( activePhase );
				} else if ( fromUrl > 0 ) {
					setRunId( fromUrl );
					setStep( 'run' );
				} else if ( isActiveConvert || isActiveCleanup ) {
					if ( isActiveCleanup ) {
						setWizardMode( 'cleanup' );
					}
					setRunId( active.id );
					rememberRun( active.id );
					setStep( 'run' );
				}
			} )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [] );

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
	if ( ! status ) {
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
		rememberRun( null );
		setRunId( null );
		setPhaseRunId( null );
		setScan( null );
		setPicked( [] );
		setBackup( false );
		setStep( 'welcome' );
	};

	let screen;
	switch ( step ) {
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
					doneLabel={ __( 'Continue', 'byebyebuilder' ) }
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
					doneLabel={ __( 'Continue', 'byebyebuilder' ) }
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
