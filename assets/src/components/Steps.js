/**
 * Step indicator built from core parts (D25): the steps of the chosen mode in
 * equal columns, a marker icon over the current one, and a progress bar under
 * the row that runs from the center of the first label to the center of the last.
 */
import { Icon } from '@wordpress/components';
import { useContext } from '@wordpress/element';
import { mapMarker } from '@wordpress/icons';
import Progress from './Progress.js';
import { WizardContext } from './wizard.js';

export default function Steps() {
	const { steps, current } = useContext( WizardContext );
	const position = steps.findIndex( ( step ) => step.id === current );
	if ( steps.length === 0 || position < 0 ) {
		return null;
	}
	return (
		<nav
			className="byebyebuilder-steps"
			style={ { '--byebyebuilder-steps': steps.length } }
		>
			<ol>
				{ steps.map( ( step, index ) => {
					const isCurrent = index === position;
					return (
						<li
							key={ step.id }
							className="byebyebuilder-steps__item"
							aria-current={ isCurrent ? 'step' : undefined }
						>
							<span className="byebyebuilder-steps__marker">
								{ isCurrent && <Icon icon={ mapMarker } /> }
							</span>
							<span className="byebyebuilder-steps__label">
								{ step.label }
							</span>
						</li>
					);
				} ) }
			</ol>
			<Progress
				value={ position }
				max={ steps.length - 1 }
				className="byebyebuilder-steps__progress"
			/>
		</nav>
	);
}
