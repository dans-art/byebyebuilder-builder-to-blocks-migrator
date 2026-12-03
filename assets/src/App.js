/**
 * The seven wizard steps (§9). State lives here; each step is one Card.
 */
import { Notice, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { addQueryArgs, getQueryArg, removeQueryArgs } from '@wordpress/url';
import { errorMessage, get } from './api.js';
import Content from './steps/Content.js';
import Environment from './steps/Environment.js';
import Review from './steps/Review.js';
import Run from './steps/Run.js';
import Scan from './steps/Scan.js';
import Theme from './steps/Theme.js';
import WriteMode, { startRun } from './steps/WriteMode.js';

const EMPTY_SELECTION = {
	post_type: [],
	status: [ 'publish', 'draft', 'pending', 'private', 'future' ],
	builder: '',
	date_after: '',
	date_before: '',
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

export default function App() {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ step, setStep ] = useState( 1 );
	const [ backup, setBackup ] = useState( false );
	const [ theme, setTheme ] = useState( '' );
	const [ selection, setSelection ] = useState( EMPTY_SELECTION );
	const [ scan, setScan ] = useState( null );
	const [ picked, setPicked ] = useState( [] );
	const [ reviewed, setReviewed ] = useState( false );
	const [ mode, setMode ] = useState( 'overwrite' );
	const [ customCss, setCustomCss ] = useState( 'migrate' );
	const [ runId, setRunId ] = useState( null );

	useEffect( () => {
		get( '/status' )
			.then( ( response ) => {
				setStatus( response );
				setSelection( ( current ) => ( {
					...current,
					post_type: response.post_types.map(
						( type ) => type.value
					),
				} ) );
				const fromUrl = parseInt(
					getQueryArg( window.location.href, 'run' ),
					10
				);
				const active = response.active_run;
				const isActiveConvert =
					Boolean( active ) && active.type === 'convert';
				if ( fromUrl > 0 ) {
					setRunId( fromUrl );
					setStep( 6 );
				} else if ( isActiveConvert ) {
					setRunId( active.id );
					rememberRun( active.id );
					setStep( 6 );
				}
			} )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [] );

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

	const go = ( number ) => () => setStep( number );
	const start = async ( cssMode ) => {
		const created = await startRun( {
			mode,
			custom_css: cssMode,
			target_theme: theme,
			scan_run: scan.run.id,
			post__in: picked.map( Number ),
		} );
		setRunId( created.id );
		rememberRun( created.id );
		setStep( 6 );
		return created;
	};
	const restart = () => {
		rememberRun( null );
		setRunId( null );
		setScan( null );
		setPicked( [] );
		setStep( 1 );
	};

	switch ( step ) {
		case 2:
			return (
				<Theme
					theme={ theme }
					setTheme={ setTheme }
					onBack={ go( 1 ) }
					onNext={ go( 3 ) }
				/>
			);
		case 3:
			return (
				<Content
					status={ status }
					selection={ selection }
					setSelection={ setSelection }
					onBack={ go( 2 ) }
					onNext={ go( 4 ) }
				/>
			);
		case 4:
			return (
				<Scan
					selection={ selection }
					theme={ theme }
					scan={ scan }
					setScan={ setScan }
					picked={ picked }
					setPicked={ setPicked }
					reviewed={ reviewed }
					setReviewed={ setReviewed }
					onBack={ go( 3 ) }
					onNext={ go( 5 ) }
				/>
			);
		case 5:
			return (
				<WriteMode
					status={ status }
					count={ picked.length }
					mode={ mode }
					setMode={ setMode }
					customCss={ customCss }
					setCustomCss={ setCustomCss }
					onStart={ start }
					onBack={ go( 4 ) }
				/>
			);
		case 6:
			return <Run runId={ runId } onDone={ go( 7 ) } />;
		case 7:
			return <Review runId={ runId } onRestart={ restart } />;
		default:
			return (
				<Environment
					status={ status }
					backup={ backup }
					setBackup={ setBackup }
					onNext={ go( 2 ) }
				/>
			);
	}
}
