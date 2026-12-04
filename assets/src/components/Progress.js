/**
 * Progress: core ProgressBar where the running WordPress has it, else <progress> (D25).
 */
import * as components from '@wordpress/components';

export default function Progress( { value, max, className } ) {
	const percent = max > 0 ? Math.round( ( value / max ) * 100 ) : 0;
	const ProgressBar = components.ProgressBar;
	if ( ProgressBar ) {
		return <ProgressBar value={ percent } className={ className } />;
	}
	return <progress value={ percent } max={ 100 } className={ className } />;
}
